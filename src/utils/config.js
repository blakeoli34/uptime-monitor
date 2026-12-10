const path = require('path');
const dotenv = require('dotenv');

// Load .env file from project root. No secrets live in this file.
dotenv.config({ path: path.join(__dirname, '../../.env') });

module.exports = {
    app: {
        name: process.env.APP_NAME || 'Uptime Monitor',
        env: process.env.APP_ENV || 'production',
        url: process.env.APP_URL || 'http://localhost',
        debug: process.env.APP_DEBUG === 'true',
        // Calendar days ("today", daily uptime rows) are computed in this timezone.
        timezone: process.env.TIMEZONE || 'America/Detroit'
    },
    db: {
        host: process.env.DB_HOST || 'localhost',
        name: process.env.DB_NAME || 'uptimemonitor',
        user: process.env.DB_USER || 'uptimemonitor',
        password: process.env.DB_PASS || '',
        connectionLimit: parseInt(process.env.DB_POOL_SIZE || '5', 10)
    },
    monitor: {
        // Bind to loopback: only the PHP app on this host should reach the control API.
        host: process.env.NODE_HOST || '127.0.0.1',
        port: parseInt(process.env.NODE_PORT || '3000', 10),
        // A failure must persist this long before it becomes an incident / alert.
        outageThresholdSeconds: parseInt(process.env.OUTAGE_THRESHOLD_SECONDS || '120', 10),
        timeouts: {
            http: parseInt(process.env.HTTP_TIMEOUT || '10000', 10),
            ssl: parseInt(process.env.SSL_TIMEOUT || '5000', 10),
            tcp: parseInt(process.env.TCP_TIMEOUT || '5000', 10),
            webhook: parseInt(process.env.WEBHOOK_TIMEOUT || '10000', 10)
        },
        dailyRetentionDays: parseInt(process.env.DAILY_RETENTION_DAYS || '90', 10)
    },
    logging: {
        path: process.env.LOG_PATH || '/var/www/uptimemonitor/logs',
        level: process.env.LOG_LEVEL || 'error'
    }
};
