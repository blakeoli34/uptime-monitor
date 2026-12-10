const axios = require('axios');
const nodemailer = require('nodemailer');
const config = require('./utils/config');
const { logger } = require('./utils/logger');

/**
 * Sends alerts for a monitor to every channel it is subscribed to.
 *
 * Event shape:
 *   { type: 'down' | 'up' | 'still_down' | 'ssl' | 'test',
 *     error?, durationSeconds?, sslDays?, sslExpiresAt? (Date) }
 *
 * Webhook bodies are templates with {{placeholders}}; see templateVars().
 */
class Notifier {
    constructor(pool, settings) {
        this.pool = pool;
        this.settings = settings;
        this.transport = null;
        this.transportKey = '';
    }

    async notifyMonitor(monitor, event) {
        const [channels] = await this.pool.execute(
            `SELECT c.* FROM alert_channels c
             JOIN monitor_alert_channels mac ON mac.channel_id = c.id
             WHERE mac.monitor_id = ?`,
            [monitor.id]
        );
        await Promise.all(channels.map((channel) => this.deliver(channel, monitor, event)));
    }

    /** Send a test alert through one channel. Returns { ok, error }. */
    async testChannel(channelId) {
        const [[channel]] = await this.pool.execute('SELECT * FROM alert_channels WHERE id = ?', [channelId]);
        if (!channel) return { ok: false, error: 'Channel not found' };
        const monitor = { id: 0, name: 'Example monitor', url: 'https://example.com', type: 'http' };
        return this.deliver(channel, monitor, { type: 'test' });
    }

    /** Send a test email to one address using the saved SMTP settings. */
    async testEmail(to) {
        try {
            await this.sendEmail({ recipients: to }, { id: 0, name: 'Example monitor', url: 'https://example.com', type: 'http' }, { type: 'test' });
            return { ok: true, error: null };
        } catch (error) {
            return { ok: false, error: error.message || String(error) };
        }
    }

    async deliver(channel, monitor, event) {
        let result;
        try {
            if (channel.type === 'email') {
                await this.sendEmail(channel, monitor, event);
            } else {
                await this.sendWebhook(channel, monitor, event);
            }
            result = { ok: true, error: null };
        } catch (error) {
            const detail = error.response ? `HTTP ${error.response.status}` : (error.message || String(error));
            logger.error(`Alert via channel ${channel.id} (${channel.name}) failed for monitor ${monitor.id}: ${detail}`);
            result = { ok: false, error: detail };
        }
        await this.pool.execute(
            result.ok
                ? 'UPDATE alert_channels SET last_sent_at = NOW(), last_error = NULL WHERE id = ?'
                : 'UPDATE alert_channels SET last_error = ? WHERE id = ?',
            result.ok ? [channel.id] : [result.error.slice(0, 1000), channel.id]
        ).catch(() => {});
        return result;
    }

    async sendWebhook(channel, monitor, event) {
        const vars = templateVars(monitor, event);
        const contentType = channel.content_type || 'application/json';
        const isJson = /json/i.test(contentType);
        const body = render(channel.body_template || '{"text": "{{text}}"}', vars, isJson ? jsonEscape : (v) => v);

        if (isJson) {
            try {
                JSON.parse(body);
            } catch (e) {
                throw new Error(`Template is not valid JSON after filling placeholders: ${e.message}`);
            }
        }

        const headers = { 'Content-Type': contentType, 'User-Agent': 'UptimeMonitor/1.0' };
        for (const line of String(channel.headers || '').split(/\r?\n/)) {
            const i = line.indexOf(':');
            if (i > 0) headers[line.slice(0, i).trim()] = render(line.slice(i + 1).trim(), vars, (v) => v);
        }

        await axios.request({
            method: channel.method || 'POST',
            url: channel.url,
            data: body,
            headers,
            timeout: config.monitor.timeouts.webhook,
            maxRedirects: 3,
            transformRequest: [(data) => data]
        });
    }

    async sendEmail(channel, monitor, event) {
        const recipients = String(channel.recipients || '')
            .split(/[\s,;]+/)
            .map((r) => r.trim())
            .filter(Boolean);
        if (recipients.length === 0) throw new Error('No recipients');

        const s = await this.settings.all();
        if (!s.smtp_host || !s.mail_from) throw new Error('Email is not set up (SMTP host and From address are required)');

        const transport = this.getTransport(s);
        const vars = templateVars(monitor, event);
        await transport.sendMail({
            from: s.mail_from_name ? { name: s.mail_from_name, address: s.mail_from } : s.mail_from,
            to: recipients,
            subject: vars.subject,
            text: emailText(vars),
            html: emailHtml(vars)
        });
    }

    getTransport(s) {
        const key = [s.smtp_host, s.smtp_port, s.smtp_secure, s.smtp_user, s.smtp_pass].join('|');
        if (!this.transport || key !== this.transportKey) {
            const port = parseInt(s.smtp_port, 10) || 587;
            this.transport = nodemailer.createTransport({
                host: s.smtp_host,
                port,
                secure: s.smtp_secure === 'ssl',
                requireTLS: s.smtp_secure === 'tls',
                ignoreTLS: s.smtp_secure === 'none',
                auth: s.smtp_user ? { user: s.smtp_user, pass: s.smtp_pass } : undefined,
                connectionTimeout: 10000,
                greetingTimeout: 10000,
                socketTimeout: 15000
            });
            this.transportKey = key;
        }
        return this.transport;
    }
}

const EVENT_META = {
    down: { status: 'DOWN', emoji: '🔴', color: '#d6404f' },
    up: { status: 'UP', emoji: '🟢', color: '#21823f' },
    still_down: { status: 'STILL DOWN', emoji: '🟠', color: '#d6404f' },
    ssl: { status: 'SSL EXPIRING', emoji: '🔒', color: '#c98a12' },
    test: { status: 'TEST', emoji: '✅', color: '#21823f' }
};

function templateVars(monitor, event) {
    const meta = EVENT_META[event.type] || EVENT_META.test;
    const now = new Date();
    const duration = event.durationSeconds != null ? humanDuration(event.durationSeconds) : '';
    const error = event.error || '';
    const name = monitor.name;
    let text;
    let status = meta.status;

    switch (event.type) {
        case 'down':
            text = `${meta.emoji} ${name} is DOWN${error ? ` (${error})` : ''}`;
            break;
        case 'up':
            text = `${meta.emoji} ${name} is back UP${duration ? ` after ${duration}` : ''}`;
            break;
        case 'still_down':
            text = `${meta.emoji} ${name} is still DOWN after ${duration}${error ? ` (${error})` : ''}`;
            break;
        case 'ssl':
            if (event.sslDays <= 0) {
                status = 'SSL EXPIRED';
                text = `${meta.emoji} ${name}: the SSL certificate has EXPIRED`;
            } else {
                const when = event.sslDays === 1 ? 'within 1 day' : `in ${event.sslDays} days`;
                text = `${meta.emoji} ${name}: the SSL certificate expires ${when}`;
            }
            if (event.sslExpiresAt) text += ` (${formatTime(event.sslExpiresAt)})`;
            break;
        default:
            text = `${meta.emoji} Test alert from ${config.app.name}. If you can read this, the channel works.`;
    }

    return {
        event: event.type,
        status,
        emoji: meta.emoji,
        color: meta.color,
        text,
        subject: event.type === 'test'
            ? `[${config.app.name}] Test alert`
            : `[${config.app.name}] ${status}: ${name}`,
        error,
        duration,
        'duration.seconds': event.durationSeconds != null ? String(event.durationSeconds) : '',
        time: formatTime(now),
        timestamp: now.toISOString(),
        'monitor.id': String(monitor.id),
        'monitor.name': name,
        'monitor.url': monitor.type === 'tcp' && monitor.port ? `${monitor.url}:${monitor.port}` : monitor.url,
        'monitor.type': monitor.type,
        'monitor.link': monitor.id ? `${config.app.url}/monitors/${monitor.id}` : config.app.url,
        'ssl.days': event.sslDays != null ? String(event.sslDays) : '',
        'ssl.expires': event.sslExpiresAt ? formatTime(event.sslExpiresAt) : '',
        'app.name': config.app.name,
        'app.url': config.app.url
    };
}

function render(template, vars, escape) {
    return String(template).replace(/\{\{\s*([a-z0-9_.]+)\s*\}\}/gi, (match, key) =>
        Object.prototype.hasOwnProperty.call(vars, key) ? escape(vars[key]) : match
    );
}

/** Escape a value for use inside a JSON string literal (without the quotes). */
function jsonEscape(value) {
    return JSON.stringify(String(value)).slice(1, -1);
}

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}

const timeFormat = new Intl.DateTimeFormat('en-US', {
    timeZone: config.app.timezone,
    month: 'short',
    day: 'numeric',
    year: 'numeric',
    hour: 'numeric',
    minute: '2-digit',
    timeZoneName: 'short'
});

function formatTime(date) {
    return timeFormat.format(date);
}

function humanDuration(seconds) {
    seconds = Math.max(0, Math.round(seconds));
    if (seconds < 60) return `${seconds} second${seconds === 1 ? '' : 's'}`;
    const d = Math.floor(seconds / 86400);
    const h = Math.floor((seconds % 86400) / 3600);
    const m = Math.floor((seconds % 3600) / 60);
    const parts = [];
    if (d) parts.push(`${d} day${d === 1 ? '' : 's'}`);
    if (h) parts.push(`${h} hour${h === 1 ? '' : 's'}`);
    if (m && !d) parts.push(`${m} minute${m === 1 ? '' : 's'}`);
    return parts.slice(0, 2).join(' ');
}

function emailText(v) {
    const lines = [v.text, ''];
    if (v.event !== 'test') {
        lines.push(`Monitor: ${v['monitor.name']}`, `Address: ${v['monitor.url']}`);
        if (v.error) lines.push(`Error: ${v.error}`);
        if (v.duration) lines.push(`Duration: ${v.duration}`);
    }
    lines.push(`Time: ${v.time}`, '', v['monitor.link']);
    return lines.join('\n');
}

function emailHtml(v) {
    const row = (label, value) => value
        ? `<tr><td style="padding:6px 16px 6px 0;color:#6b7280;font-size:13px;white-space:nowrap">${label}</td><td style="padding:6px 0;font-size:14px;color:#111827">${escapeHtml(value)}</td></tr>`
        : '';
    const details = v.event === 'test' ? '' : [
        row('Monitor', v['monitor.name']),
        row('Address', v['monitor.url']),
        row('Error', v.error),
        row('Duration', v.duration),
        row('Certificate', v['ssl.expires'] ? `Expires ${v['ssl.expires']}` : '')
    ].join('');
    return `<!DOCTYPE html><html><body style="margin:0;background:#f3f5f4;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Inter,Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5f4;padding:32px 12px"><tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e5e7eb">
<tr><td style="background:${v.color};padding:20px 24px;color:#ffffff;font-size:13px;letter-spacing:.08em;font-weight:700">${escapeHtml(v.status)}</td></tr>
<tr><td style="padding:24px">
<p style="margin:0 0 18px;font-size:18px;line-height:1.4;color:#111827;font-weight:600">${escapeHtml(v.text)}</p>
<table role="presentation" cellpadding="0" cellspacing="0">${details}${row('Time', v.time)}</table>
<p style="margin:24px 0 0"><a href="${escapeHtml(v['monitor.link'])}" style="display:inline-block;background:#21823f;color:#ffffff;text-decoration:none;padding:10px 18px;border-radius:10px;font-size:14px;font-weight:600">${v.event === 'test' ? 'Open dashboard' : 'View monitor'}</a></p>
</td></tr></table>
<p style="color:#9ca3af;font-size:12px;margin:16px 0 0">Sent by ${escapeHtml(v['app.name'])}</p>
</td></tr></table></body></html>`;
}

module.exports = { Notifier, templateVars, render, jsonEscape, humanDuration };
