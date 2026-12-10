const net = require('net');
const tls = require('tls');
const axios = require('axios');
const config = require('./utils/config');
const { createPool } = require('./db');
const { localDate } = require('./utils/time');
const { rolloverRow } = require('./rollover');
const { logger } = require('./utils/logger');
const { Settings } = require('./settings');
const { Notifier } = require('./notify');

/**
 * State model (monitor_status.current_status is the *confirmed* state):
 *  - A failed check opens a row in monitor_potential_outages. The monitor still shows
 *    as up, so a blip never flips the status page or resets "up since".
 *  - Once failures have lasted OUTAGE_THRESHOLD_SECONDS, the outage is confirmed:
 *    current_status = 0, status_since = first failure, an open incident is created
 *    and the DOWN alert goes out.
 *  - The next successful check closes the incident, sets status_since to now and fires
 *    the UP alert. A short blip just clears the potential outage.
 *  - While a maintenance window is active, nothing counts toward uptime and no
 *    outage is tracked.
 * Every check still counts toward the day's uptime percentage.
 */
class UptimeMonitor {
    constructor() {
        this.db = null;
        this.monitors = new Map();   // id -> monitor row
        this.timers = new Map();     // id -> timeout handle
        this.inFlight = new Set();   // ids with a check currently running
        this.certProbedAt = new Map(); // id -> ms of the last certificate look-up
        this.stopped = false;
    }

    async initialize() {
        this.db = createPool();
        await this.db.query('SELECT 1');
        this.settings = new Settings(this.db);
        this.notifier = new Notifier(this.db, this.settings);
        logger.info('UptimeMonitor initialized successfully');
    }

    async close() {
        this.stopped = true;
        for (const id of [...this.timers.keys()]) {
            this.stopMonitor(id);
        }
        if (this.db) {
            await this.db.end();
        }
    }

    /** Load every active monitor and spread their first checks out over a few seconds. */
    async startAll() {
        const [rows] = await this.db.query('SELECT * FROM monitors WHERE active = 1 ORDER BY id');
        const spreadMs = Math.min(30000, rows.length * 1000);
        rows.forEach((monitor, i) => {
            const delay = rows.length > 1 ? Math.floor((i / rows.length) * spreadMs) : 0;
            this.schedule(monitor, delay);
        });
        logger.info(`Started ${rows.length} monitors`);
        return rows.length;
    }

    /** (Re)load a monitor from the database and (re)start its schedule. */
    async startMonitor(monitorId) {
        const id = Number(monitorId);
        const [rows] = await this.db.execute('SELECT * FROM monitors WHERE id = ?', [id]);
        if (rows.length === 0) {
            throw new Error('Monitor not found');
        }
        const monitor = rows[0];
        this.stopMonitor(id);
        if (!monitor.active) {
            return false;
        }
        this.schedule(monitor, 0);
        return true;
    }

    stopMonitor(monitorId) {
        const id = Number(monitorId);
        clearTimeout(this.timers.get(id));
        this.timers.delete(id);
        this.monitors.delete(id);
    }

    get size() {
        return this.monitors.size;
    }

    /**
     * Run checks on a self-rescheduling timer so a slow check can never overlap
     * the next one for the same monitor.
     */
    schedule(monitor, delayMs) {
        const id = Number(monitor.id);
        this.monitors.set(id, monitor);
        const intervalMs = Math.max(10, monitor.interval_seconds || 60) * 1000;

        const tick = async () => {
            const started = Date.now();
            await this.runCheck(id);
            // Monitor may have been stopped or restarted while the check ran.
            if (this.stopped || this.monitors.get(id) !== monitor) {
                return;
            }
            const wait = Math.max(1000, intervalMs - (Date.now() - started));
            this.timers.set(id, setTimeout(tick, wait));
        };

        this.timers.set(id, setTimeout(tick, delayMs));
    }

    async runCheck(id) {
        const monitor = this.monitors.get(id);
        if (!monitor || this.inFlight.has(id)) {
            return null;
        }
        this.inFlight.add(id);
        try {
            const result = await this.performCheck(monitor);
            logger.debug(`Check ${monitor.id} (${monitor.name}): ${result.up ? 'UP' : 'DOWN'} ${result.responseTime}ms ${result.error || ''}`);
            await this.recordResult(monitor, result);
            return result;
        } catch (error) {
            logger.error(`Error checking monitor ${id}: ${error.message}`);
            return null;
        } finally {
            this.inFlight.delete(id);
        }
    }

    /**
     * Run a check right away (the "Check now" button). Active monitors record the
     * result as usual; paused ones are checked without recording anything.
     */
    async checkNow(monitorId) {
        const id = Number(monitorId);
        const [rows] = await this.db.execute('SELECT * FROM monitors WHERE id = ?', [id]);
        if (rows.length === 0) {
            throw new Error('Monitor not found');
        }
        const fresh = rows[0];
        if (!fresh.active) {
            return { ...(await this.performCheck(fresh, true)), recorded: false };
        }
        // Let a scheduled check that's already running finish first.
        for (let waited = 0; this.inFlight.has(id); waited += 200) {
            if (waited >= 20000) throw new Error('A check is already running');
            await new Promise((resolve) => setTimeout(resolve, 200));
        }
        // Use the latest settings so an edit is reflected immediately.
        this.stopMonitor(id);
        this.monitors.set(id, fresh);
        this.inFlight.add(id);
        let result;
        try {
            result = await this.performCheck(fresh, true);
            await this.recordResult(fresh, result);
        } finally {
            this.inFlight.delete(id);
            if (!this.stopped) this.schedule(fresh, fresh.interval_seconds * 1000);
        }
        return { ...result, recorded: true };
    }

    async performCheck(monitor, forceCertProbe = false) {
        const started = Date.now();
        let outcome;
        try {
            switch (monitor.type) {
                case 'http':
                    outcome = await this.checkHttp(monitor);
                    break;
                case 'tcp':
                    outcome = await this.checkTcp(monitor.url, monitor.port);
                    break;
                case 'ssl':
                    outcome = await this.checkSsl(monitor.url);
                    break;
                default:
                    outcome = { up: false, error: `Unknown monitor type "${monitor.type}"` };
            }
        } catch (error) {
            outcome = { up: false, error: error.message };
        }
        const responseTime = Date.now() - started;

        // HTTPS websites also get their certificate looked at every few hours,
        // so expiry warnings work without a separate SSL monitor.
        if (monitor.type === 'http' && !outcome.cert) {
            const id = Number(monitor.id);
            const due = Date.now() - (this.certProbedAt.get(id) || 0) >= CERT_PROBE_MS;
            let target = null;
            try {
                const u = new URL(monitor.url);
                if (u.protocol === 'https:') target = { host: u.hostname, port: Number(u.port) || 443 };
            } catch (e) { /* invalid URL: the HTTP check already failed */ }
            if (target && (due || forceCertProbe)) {
                this.certProbedAt.set(id, Date.now());
                const cert = await fetchCertificate(target.host, target.port);
                if (cert.validTo) outcome.cert = cert;
            }
        }

        return { ...outcome, responseTime };
    }

    async checkHttp(monitor) {
        const keyword = monitor.keyword ? String(monitor.keyword) : '';
        try {
            const response = await axios.get(monitor.url, {
                timeout: config.monitor.timeouts.http,
                validateStatus: null,
                maxRedirects: 5,
                responseType: 'stream'
            });

            const code = response.status;
            const statusOk = monitor.expected_status_code
                ? code === Number(monitor.expected_status_code)
                : code >= 200 && code < 400;

            if (!statusOk || !keyword) {
                // Only the status line matters; don't download the page body.
                response.data.destroy();
                return { up: statusOk, error: statusOk ? null : `HTTP ${code}` };
            }

            const body = await readBody(response.data, MAX_BODY_BYTES, config.monitor.timeouts.http);
            const caseSensitive = Boolean(Number(monitor.keyword_case_sensitive));
            const haystack = caseSensitive ? body : body.toLowerCase();
            const needle = caseSensitive ? keyword : keyword.toLowerCase();
            const found = haystack.includes(needle);
            const label = keyword.length > 60 ? keyword.slice(0, 57) + '…' : keyword;

            if (monitor.keyword_mode === 'absent') {
                return found
                    ? { up: false, error: `Keyword "${label}" was found on the page` }
                    : { up: true, error: null };
            }
            return found
                ? { up: true, error: null }
                : { up: false, error: `Keyword "${label}" not found on the page` };
        } catch (error) {
            return { up: false, error: describeNetworkError(error) };
        }
    }

    checkTcp(host, port) {
        return new Promise((resolve) => {
            const socket = new net.Socket();
            const finish = (result) => {
                socket.destroy();
                resolve(result);
            };
            socket.setTimeout(config.monitor.timeouts.tcp);
            socket.once('connect', () => finish({ up: true, error: null }));
            socket.once('error', (err) => finish({ up: false, error: describeNetworkError(err) }));
            socket.once('timeout', () => finish({ up: false, error: 'Connection timed out' }));
            socket.connect(port, host);
        });
    }

    async checkSsl(host) {
        const cert = await fetchCertificate(host, 443);
        if (cert.error && !cert.validTo) {
            return { up: false, error: cert.error };
        }
        if (!cert.authorized) {
            return { up: false, error: cert.error || 'Invalid certificate', cert };
        }
        const days = Math.floor((cert.validTo - Date.now()) / 86400000);
        return { up: true, error: null, note: `SSL certificate expires in ${days} days`, cert };
    }

    /**
     * Persist one check result. Uses its own pooled connection and a short transaction
     * with the monitor_status row locked, so concurrent checks never interleave.
     * Alerts are collected and sent after the commit.
     */
    async recordResult(monitor, { up, responseTime, error, note, cert }) {
        const id = Number(monitor.id);
        const threshold = config.monitor.outageThresholdSeconds;
        const message = up ? (note || null) : (error || 'Check failed');
        const today = localDate();
        const events = [];

        const conn = await this.db.getConnection();
        try {
            await conn.beginTransaction();

            const [[maintenance]] = await conn.execute(
                'SELECT id FROM maintenance_windows WHERE monitor_id = ? AND starts_at <= NOW() AND ends_at > NOW() LIMIT 1',
                [id]
            );

            let [[status]] = await conn.execute(
                'SELECT * FROM monitor_status WHERE monitor_id = ? FOR UPDATE',
                [id]
            );

            if (!status) {
                await conn.execute(
                    `INSERT INTO monitor_status (monitor_id, current_status, status_since, last_check_time,
                        last_response_time, last_error_message, todays_checks, todays_successful_checks,
                        daily_uptime_percentage, stats_date)
                     VALUES (?, 1, NOW(), NOW(), ?, ?, 0, 0, 100, ?)`,
                    [id, responseTime, message, today]
                );
                [[status]] = await conn.execute('SELECT * FROM monitor_status WHERE monitor_id = ? FOR UPDATE', [id]);
            }

            if (!status.stats_date) {
                status.stats_date = today;
            } else {
                await rolloverRow(conn, status, today);
            }

            if (cert && cert.validTo) {
                const ev = await this.recordCertificate(conn, status, cert);
                if (ev) events.push(ev);
            }

            if (maintenance) {
                // Planned work: keep the latest reading, but nothing counts toward
                // uptime, no outage is tracked and no DOWN alert goes out.
                await conn.execute('DELETE FROM monitor_potential_outages WHERE monitor_id = ?', [id]);
                const sets = ['last_check_time = NOW()', 'last_response_time = ?', 'last_error_message = ?', 'stats_date = ?'];
                const params = [responseTime, message, status.stats_date];
                if (up) {
                    // A recovery during maintenance still closes the incident.
                    const closed = await this.closeOpenIncident(conn, id);
                    if (closed) {
                        events.push({ type: 'up', durationSeconds: closed.duration });
                        sets.push('current_status = 1', 'status_since = NOW()');
                    }
                }
                params.push(id);
                await conn.execute(`UPDATE monitor_status SET ${sets.join(', ')} WHERE monitor_id = ?`, params);
                await conn.commit();
                this.dispatch(monitor, events);
                return;
            }

            const [[potential]] = await conn.execute(
                'SELECT started_at, TIMESTAMPDIFF(SECOND, started_at, NOW()) AS duration FROM monitor_potential_outages WHERE monitor_id = ?',
                [id]
            );

            let currentStatus = Number(status.current_status);
            let setStatusSinceNow = false;
            let setStatusSinceTo = null;

            if (up) {
                if (potential || currentStatus === 0) {
                    const closed = await this.closeOpenIncident(conn, id);
                    if (closed) {
                        setStatusSinceNow = true;
                        events.push({ type: 'up', durationSeconds: closed.duration });
                        logger.info(`Monitor ${id} (${monitor.name}) recovered; incident closed`);
                    } else if (potential && potential.duration >= threshold) {
                        // Crossed the threshold between two checks: record it after the fact.
                        await conn.execute(
                            `INSERT INTO monitor_incidents (monitor_id, started_at, ended_at, error_message, duration_seconds)
                             VALUES (?, ?, NOW(), ?, ?)`,
                            [id, potential.started_at, status.last_error_message, potential.duration]
                        );
                        setStatusSinceNow = true;
                        events.push({ type: 'up', durationSeconds: Number(potential.duration) });
                        logger.info(`Monitor ${id} (${monitor.name}) recovered after ${potential.duration}s outage`);
                    }

                    if (potential) {
                        await conn.execute('DELETE FROM monitor_potential_outages WHERE monitor_id = ?', [id]);
                    }
                }
                currentStatus = 1;
            } else {
                let duration = 0;
                let startedAt = null;
                if (potential) {
                    duration = Number(potential.duration);
                    startedAt = potential.started_at;
                    await conn.execute(
                        'UPDATE monitor_potential_outages SET error_message = ? WHERE monitor_id = ?',
                        [message, id]
                    );
                } else {
                    await conn.execute(
                        'INSERT INTO monitor_potential_outages (monitor_id, started_at, error_message) VALUES (?, NOW(), ?)',
                        [id, message]
                    );
                    logger.warning(`Monitor ${id} (${monitor.name}) failed a check: ${message}`);
                }

                if (startedAt && duration >= threshold) {
                    const [[open]] = await conn.execute(
                        `SELECT id, TIMESTAMPDIFF(SECOND, started_at, NOW()) AS duration,
                                TIMESTAMPDIFF(SECOND, COALESCE(last_reminder_at, started_at), NOW()) AS since_last,
                                reminders_sent
                         FROM monitor_incidents WHERE monitor_id = ? AND ended_at IS NULL
                         ORDER BY id DESC LIMIT 1`,
                        [id]
                    );
                    if (!open) {
                        await conn.execute(
                            'INSERT INTO monitor_incidents (monitor_id, started_at, error_message) VALUES (?, ?, ?)',
                            [id, startedAt, message]
                        );
                        events.push({ type: 'down', error: message });
                        logger.error(`Monitor ${id} (${monitor.name}) DOWN for ${duration}s - incident opened: ${message}`);
                    } else if (await this.reminderDue(open)) {
                        await conn.execute(
                            'UPDATE monitor_incidents SET last_reminder_at = NOW(), reminders_sent = reminders_sent + 1 WHERE id = ?',
                            [open.id]
                        );
                        events.push({ type: 'still_down', error: message, durationSeconds: Number(open.duration) });
                    }
                    if (currentStatus !== 0 || !open) {
                        setStatusSinceTo = startedAt;
                    }
                    currentStatus = 0;
                }
            }

            const checks = status.todays_checks + 1;
            const successes = status.todays_successful_checks + (up ? 1 : 0);
            const pct = Math.round((successes * 10000) / checks) / 100;

            const sets = [
                'current_status = ?', 'last_check_time = NOW()', 'last_response_time = ?',
                'last_error_message = ?', 'todays_checks = ?', 'todays_successful_checks = ?',
                'daily_uptime_percentage = ?', 'stats_date = ?'
            ];
            const params = [currentStatus, responseTime, message, checks, successes, pct, status.stats_date];
            if (setStatusSinceNow) {
                sets.push('status_since = NOW()');
            } else if (setStatusSinceTo) {
                sets.push('status_since = ?');
                params.push(setStatusSinceTo);
            }
            params.push(id);

            await conn.execute(`UPDATE monitor_status SET ${sets.join(', ')} WHERE monitor_id = ?`, params);

            await conn.execute(
                `INSERT INTO monitor_hourly (monitor_id, hour, checks, failures, response_total, response_min, response_max)
                 VALUES (?, DATE_FORMAT(UTC_TIMESTAMP(), '%Y-%m-%d %H:00:00'), 1, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                    checks = checks + 1,
                    failures = failures + VALUES(failures),
                    response_total = response_total + VALUES(response_total),
                    response_min = LEAST(COALESCE(response_min, VALUES(response_min)), VALUES(response_min)),
                    response_max = GREATEST(COALESCE(response_max, VALUES(response_max)), VALUES(response_max))`,
                [id, up ? 0 : 1, responseTime, responseTime, responseTime]
            );

            await conn.commit();
        } catch (err) {
            await conn.rollback().catch(() => {});
            logger.error(`Error recording result for monitor ${id}: ${err.message}`);
            return;
        } finally {
            conn.release();
        }

        this.dispatch(monitor, events);
    }

    /** Close the open incident, if any. Returns { duration } or null. */
    async closeOpenIncident(conn, id) {
        const [[open]] = await conn.execute(
            'SELECT TIMESTAMPDIFF(SECOND, MIN(started_at), NOW()) AS duration, COUNT(*) AS n FROM monitor_incidents WHERE monitor_id = ? AND ended_at IS NULL',
            [id]
        );
        if (!open || Number(open.n) === 0) return null;
        await conn.execute(
            `UPDATE monitor_incidents
             SET ended_at = NOW(), duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW())
             WHERE monitor_id = ? AND ended_at IS NULL`,
            [id]
        );
        return { duration: Number(open.duration) };
    }

    async reminderDue(open) {
        if (!(await this.settings.bool('still_down_enabled'))) return false;
        const minutes = Math.max(1, await this.settings.int('still_down_minutes', 60));
        if (Number(open.reminders_sent) > 0 && !(await this.settings.bool('still_down_repeat'))) return false;
        return Number(open.since_last) >= minutes * 60;
    }

    /**
     * Store certificate details and decide whether an expiry alert is due.
     * Alerts go out once per level: 7 days, 2 days, 1 day, expired.
     */
    async recordCertificate(conn, status, cert) {
        const msLeft = cert.validTo.getTime() - Date.now();
        const level = sslLevel(msLeft);
        const previous = status.ssl_alert_level === null || status.ssl_alert_level === undefined
            ? null : Number(status.ssl_alert_level);

        let newLevel = previous;
        let event = null;
        if (level === null) {
            newLevel = null; // renewed (or never close to expiry)
        } else if (previous === null || level < previous) {
            newLevel = level;
            if (await this.settings.bool('ssl_alerts_enabled')) {
                event = {
                    type: 'ssl',
                    sslDays: level === 0 ? 0 : Math.max(1, Math.ceil(msLeft / 86400000)),
                    sslExpiresAt: cert.validTo
                };
            }
        }

        await conn.execute(
            'UPDATE monitor_status SET ssl_expires_at = ?, ssl_issuer = ?, ssl_checked_at = NOW(), ssl_alert_level = ? WHERE monitor_id = ?',
            [cert.validTo, cert.issuer ? String(cert.issuer).slice(0, 255) : null, newLevel, status.monitor_id]
        );
        status.ssl_alert_level = newLevel;
        return event;
    }

    /** Fire alerts without blocking the next check. */
    dispatch(monitor, events) {
        for (const event of events) {
            this.notifier.notifyMonitor(monitor, event).catch((error) => {
                logger.error(`Error sending ${event.type} alert for monitor ${monitor.id}: ${error.message}`);
            });
        }
    }
}

const CERT_PROBE_MS = 6 * 60 * 60 * 1000;
const MAX_BODY_BYTES = 2 * 1024 * 1024;

/** 7, 2, 1 or 0 (expired) days; null when more than 7 days are left. */
function sslLevel(msLeft) {
    const days = msLeft / 86400000;
    if (days <= 0) return 0;
    if (days <= 1) return 1;
    if (days <= 2) return 2;
    if (days <= 7) return 7;
    return null;
}

/** Read up to `limit` bytes of a response stream as UTF-8 text. */
function readBody(stream, limit, timeoutMs) {
    return new Promise((resolve, reject) => {
        const chunks = [];
        let size = 0;
        let done = false;
        const finish = (err) => {
            if (done) return;
            done = true;
            clearTimeout(timer);
            stream.destroy();
            if (err) reject(err);
            else resolve(Buffer.concat(chunks).toString('utf8'));
        };
        const timer = setTimeout(() => finish(Object.assign(new Error('Timed out reading the page'), { code: 'ETIMEDOUT' })), timeoutMs);
        stream.on('data', (chunk) => {
            chunks.push(chunk);
            size += chunk.length;
            if (size >= limit) finish();
        });
        stream.once('end', () => finish());
        stream.once('error', (err) => finish(err));
    });
}

/**
 * Connect with TLS and read the peer certificate without rejecting bad ones,
 * so expired certificates can still be reported.
 */
function fetchCertificate(host, port) {
    return new Promise((resolve) => {
        let settled = false;
        const done = (value) => {
            if (settled) return;
            settled = true;
            socket.destroy();
            resolve(value);
        };
        const socket = tls.connect({
            host,
            port,
            servername: net.isIP(host) ? undefined : host,
            rejectUnauthorized: false,
            timeout: config.monitor.timeouts.ssl
        }, () => {
            const cert = socket.getPeerCertificate();
            if (!cert || !cert.valid_to) {
                return done({ authorized: false, error: 'No certificate presented' });
            }
            const issuer = cert.issuer ? (cert.issuer.O || cert.issuer.CN || null) : null;
            const reason = socket.authorized ? null : describeNetworkError({ code: String(socket.authorizationError), message: String(socket.authorizationError) });
            done({ authorized: socket.authorized, error: reason, validTo: new Date(cert.valid_to), issuer });
        });
        socket.once('error', (error) => done({ authorized: false, error: describeNetworkError(error) }));
        socket.once('timeout', () => done({ authorized: false, error: 'Connection timed out' }));
    });
}

function describeNetworkError(error) {
    if (!error) return 'Unknown error';
    if (error.code === 'ECONNABORTED' || error.code === 'ETIMEDOUT' || /timeout/i.test(error.message || '')) {
        return 'Connection timed out';
    }
    const codes = {
        ENOTFOUND: 'DNS lookup failed',
        EAI_AGAIN: 'DNS lookup failed',
        ECONNREFUSED: 'Connection refused',
        ECONNRESET: 'Connection reset',
        EHOSTUNREACH: 'Host unreachable',
        CERT_HAS_EXPIRED: 'SSL certificate expired',
        DEPTH_ZERO_SELF_SIGNED_CERT: 'Self-signed SSL certificate',
        ERR_TLS_CERT_ALTNAME_INVALID: 'SSL certificate does not match host',
        UNABLE_TO_VERIFY_LEAF_SIGNATURE: 'SSL certificate chain is incomplete',
        SELF_SIGNED_CERT_IN_CHAIN: 'Self-signed SSL certificate',
        'Hostname/IP does not match certificate\'s altnames': 'SSL certificate does not match host'
    };
    return codes[error.code] || error.message || String(error);
}

module.exports = UptimeMonitor;
