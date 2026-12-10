const net = require('net');
const tls = require('tls');
const axios = require('axios');
const config = require('./utils/config');
const { createPool } = require('./db');
const { localDate } = require('./utils/time');
const { rolloverRow } = require('./rollover');
const { logger } = require('./utils/logger');

/**
 * State model (monitor_status.current_status is the *confirmed* state):
 *  - A failed check opens a row in monitor_potential_outages. The monitor still shows
 *    as up, so a blip never flips the status page or resets "up since".
 *  - Once failures have lasted OUTAGE_THRESHOLD_SECONDS, the outage is confirmed:
 *    current_status = 0, status_since = first failure, an open incident is created
 *    and the DOWN webhook fires.
 *  - The next successful check closes the incident, sets status_since to now and fires
 *    the UP webhook. A short blip just clears the potential outage.
 * Every check still counts toward the day's uptime percentage.
 */
class UptimeMonitor {
    constructor() {
        this.db = null;
        this.monitors = new Map();   // id -> monitor row
        this.timers = new Map();     // id -> timeout handle
        this.inFlight = new Set();   // ids with a check currently running
        this.stopped = false;
    }

    async initialize() {
        this.db = createPool();
        await this.db.query('SELECT 1');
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
            return;
        }
        this.inFlight.add(id);
        try {
            const result = await this.performCheck(monitor);
            logger.debug(`Check ${monitor.id} (${monitor.name}): ${result.up ? 'UP' : 'DOWN'} ${result.responseTime}ms ${result.error || ''}`);
            await this.recordResult(monitor, result);
        } catch (error) {
            logger.error(`Error checking monitor ${id}: ${error.message}`);
        } finally {
            this.inFlight.delete(id);
        }
    }

    async performCheck(monitor) {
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
        return { ...outcome, responseTime: Date.now() - started };
    }

    async checkHttp(monitor) {
        try {
            const response = await axios.get(monitor.url, {
                timeout: config.monitor.timeouts.http,
                validateStatus: null,
                maxRedirects: 5,
                // Only the status line matters; don't download the page body.
                responseType: 'stream'
            });
            response.data.destroy();

            const code = response.status;
            const up = monitor.expected_status_code
                ? code === Number(monitor.expected_status_code)
                : code >= 200 && code < 400;
            return { up, error: up ? null : `HTTP ${code}` };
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

    checkSsl(host) {
        return new Promise((resolve) => {
            const socket = tls.connect({ host, port: 443, servername: host, timeout: config.monitor.timeouts.ssl }, () => {
                const cert = socket.getPeerCertificate();
                if (socket.authorized && cert && cert.valid_to) {
                    const daysRemaining = Math.floor((new Date(cert.valid_to) - Date.now()) / 86400000);
                    socket.destroy();
                    resolve({ up: true, error: null, note: `SSL certificate expires in ${daysRemaining} days` });
                } else {
                    const reason = socket.authorizationError || 'Invalid certificate';
                    socket.destroy();
                    resolve({ up: false, error: String(reason) });
                }
            });
            socket.once('error', (error) => {
                socket.destroy();
                resolve({ up: false, error: describeNetworkError(error) });
            });
            socket.once('timeout', () => {
                socket.destroy();
                resolve({ up: false, error: 'Connection timed out' });
            });
        });
    }

    /**
     * Persist one check result. Uses its own pooled connection and a short transaction
     * with the monitor_status row locked, so concurrent checks never interleave.
     */
    async recordResult(monitor, { up, responseTime, error, note }) {
        const id = Number(monitor.id);
        const threshold = config.monitor.outageThresholdSeconds;
        const message = up ? (note || null) : (error || 'Check failed');
        const today = localDate();
        const webhooks = [];

        const conn = await this.db.getConnection();
        try {
            await conn.beginTransaction();

            const [[status]] = await conn.execute(
                'SELECT * FROM monitor_status WHERE monitor_id = ? FOR UPDATE',
                [id]
            );

            if (!status) {
                await conn.execute(
                    `INSERT INTO monitor_status (monitor_id, current_status, status_since, last_check_time,
                        last_response_time, last_error_message, todays_checks, todays_successful_checks,
                        daily_uptime_percentage, stats_date)
                     VALUES (?, 1, NOW(), NOW(), ?, ?, 1, ?, ?, ?)`,
                    [id, responseTime, message, up ? 1 : 0, up ? 100 : 0, today]
                );
                if (!up) {
                    await conn.execute(
                        'INSERT INTO monitor_potential_outages (monitor_id, started_at, error_message) VALUES (?, NOW(), ?) ON DUPLICATE KEY UPDATE error_message = VALUES(error_message)',
                        [id, message]
                    );
                }
                await conn.commit();
                return;
            }

            if (!status.stats_date) {
                status.stats_date = today;
            } else {
                await rolloverRow(conn, status, today);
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
                    const [openIncidents] = await conn.execute(
                        'SELECT id FROM monitor_incidents WHERE monitor_id = ? AND ended_at IS NULL',
                        [id]
                    );

                    if (openIncidents.length > 0) {
                        await conn.execute(
                            `UPDATE monitor_incidents
                             SET ended_at = NOW(), duration_seconds = TIMESTAMPDIFF(SECOND, started_at, NOW())
                             WHERE monitor_id = ? AND ended_at IS NULL`,
                            [id]
                        );
                        setStatusSinceNow = true;
                        webhooks.push({ up: true });
                        logger.info(`Monitor ${id} (${monitor.name}) recovered; incident closed`);
                    } else if (potential && potential.duration >= threshold) {
                        // Crossed the threshold between two checks: record it after the fact.
                        await conn.execute(
                            `INSERT INTO monitor_incidents (monitor_id, started_at, ended_at, error_message, duration_seconds)
                             VALUES (?, ?, NOW(), ?, ?)`,
                            [id, potential.started_at, status.last_error_message, potential.duration]
                        );
                        setStatusSinceNow = true;
                        webhooks.push({ up: true });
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
                    const [openIncidents] = await conn.execute(
                        'SELECT id FROM monitor_incidents WHERE monitor_id = ? AND ended_at IS NULL',
                        [id]
                    );
                    if (openIncidents.length === 0) {
                        await conn.execute(
                            'INSERT INTO monitor_incidents (monitor_id, started_at, error_message) VALUES (?, ?, ?)',
                            [id, startedAt, message]
                        );
                        webhooks.push({ up: false, error: message });
                        logger.error(`Monitor ${id} (${monitor.name}) DOWN for ${duration}s - incident opened: ${message}`);
                    }
                    if (currentStatus !== 0 || openIncidents.length === 0) {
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
            await conn.commit();
        } catch (err) {
            await conn.rollback().catch(() => {});
            logger.error(`Error recording result for monitor ${id}: ${err.message}`);
            return;
        } finally {
            conn.release();
        }

        // Network calls happen after commit so they never hold row locks.
        for (const hook of webhooks) {
            await this.sendWebhook(monitor, hook.up, hook.error);
        }
    }

    async sendWebhook(monitor, up, errorMessage) {
        if (!monitor.webhook_url) {
            return;
        }
        const text = up
            ? `🟢 ${monitor.name} is UP`
            : `🔴 ${monitor.name} is DOWN${errorMessage ? ` (${errorMessage})` : ''}`;
        try {
            await axios.post(monitor.webhook_url, {
                username: 'Uptime Bot',
                icon_url: `${config.app.url}/images/uptime-logo.png`,
                text
            }, { timeout: config.monitor.timeouts.webhook });
        } catch (error) {
            logger.error(`Error sending webhook for monitor ${monitor.id}: ${error.message}`);
        }
    }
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
        ERR_TLS_CERT_ALTNAME_INVALID: 'SSL certificate does not match host'
    };
    return codes[error.code] || error.message || String(error);
}

module.exports = UptimeMonitor;
