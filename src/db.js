const mysql = require('mysql2/promise');
const config = require('./utils/config');

/**
 * Connection pool. Every session runs in UTC and TIMESTAMPs are exchanged as UTC,
 * so values are identical no matter what timezone the server or Node process uses.
 * DATE columns come back as plain 'YYYY-MM-DD' strings (calendar days, no timezone).
 */
function createPool() {
    const pool = mysql.createPool({
        host: config.db.host,
        user: config.db.user,
        password: config.db.password,
        database: config.db.name,
        connectionLimit: config.db.connectionLimit,
        waitForConnections: true,
        enableKeepAlive: true,
        timezone: 'Z',
        dateStrings: ['DATE']
    });

    pool.on('connection', (conn) => {
        conn.query("SET time_zone = '+00:00'");
    });

    return pool;
}

module.exports = { createPool };
