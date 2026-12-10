/**
 * Global settings from the `settings` table, cached briefly so every check
 * doesn't hit the database. Changes made in the admin UI apply within TTL_MS,
 * or immediately when the PHP app calls POST /api/settings/reload.
 */
const TTL_MS = 30 * 1000;

const DEFAULTS = {
    still_down_enabled: '0',
    still_down_minutes: '60',
    still_down_repeat: '1',
    ssl_alerts_enabled: '1',
    smtp_host: '',
    smtp_port: '587',
    smtp_secure: 'tls',
    smtp_user: '',
    smtp_pass: '',
    mail_from: '',
    mail_from_name: 'Uptime'
};

class Settings {
    constructor(pool) {
        this.pool = pool;
        this.values = { ...DEFAULTS };
        this.loadedAt = 0;
        this.loading = null;
    }

    invalidate() {
        this.loadedAt = 0;
    }

    async all() {
        if (Date.now() - this.loadedAt < TTL_MS) {
            return this.values;
        }
        if (!this.loading) {
            this.loading = this.pool.query('SELECT name, value FROM settings')
                .then(([rows]) => {
                    const values = { ...DEFAULTS };
                    for (const row of rows) values[row.name] = row.value ?? '';
                    this.values = values;
                    this.loadedAt = Date.now();
                })
                .catch(() => { /* keep the last known values */ })
                .finally(() => { this.loading = null; });
        }
        await this.loading;
        return this.values;
    }

    async get(name) {
        return (await this.all())[name];
    }

    async bool(name) {
        return (await this.get(name)) === '1';
    }

    async int(name, fallback = 0) {
        const n = parseInt(await this.get(name), 10);
        return Number.isFinite(n) ? n : fallback;
    }
}

module.exports = { Settings };
