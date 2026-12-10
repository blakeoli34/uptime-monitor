const config = require('./utils/config');
const { localDate } = require('./utils/time');

/**
 * Daily counters in monitor_status belong to the local day in `stats_date`.
 * When that day is over, archive them to daily_uptime under *that* date and reset.
 *
 * Must be called inside a transaction with the monitor_status row locked
 * (SELECT ... FOR UPDATE). Safe to run repeatedly: the unique key on
 * daily_uptime(monitor_id, date) makes the archive an upsert.
 *
 * Returns true if the row was rolled over.
 */
async function rolloverRow(conn, status, today = localDate()) {
    if (!status.stats_date || status.stats_date >= today) {
        return false;
    }

    if (status.todays_checks > 0) {
        await conn.execute(
            `INSERT INTO daily_uptime (monitor_id, date, uptime_percentage, total_checks, successful_checks)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                uptime_percentage = VALUES(uptime_percentage),
                total_checks = VALUES(total_checks),
                successful_checks = VALUES(successful_checks)`,
            [
                status.monitor_id,
                status.stats_date,
                status.daily_uptime_percentage,
                status.todays_checks,
                status.todays_successful_checks
            ]
        );
    }

    await conn.execute(
        `UPDATE monitor_status
         SET todays_checks = 0, todays_successful_checks = 0,
             daily_uptime_percentage = 100.00, stats_date = ?
         WHERE monitor_id = ?`,
        [today, status.monitor_id]
    );

    status.todays_checks = 0;
    status.todays_successful_checks = 0;
    status.daily_uptime_percentage = 100;
    status.stats_date = today;
    return true;
}

/**
 * Roll over every monitor whose counters belong to a past day, and prune old history.
 * Each monitor gets its own short transaction so checks are never blocked for long.
 */
async function rolloverAll(pool, logger) {
    const today = localDate();
    const [rows] = await pool.query(
        'SELECT monitor_id FROM monitor_status WHERE stats_date IS NULL OR stats_date < ?',
        [today]
    );

    let rolled = 0;
    for (const { monitor_id: monitorId } of rows) {
        const conn = await pool.getConnection();
        try {
            await conn.beginTransaction();
            const [[status]] = await conn.execute(
                'SELECT * FROM monitor_status WHERE monitor_id = ? FOR UPDATE',
                [monitorId]
            );
            if (status) {
                if (!status.stats_date) {
                    // Freshly migrated row: its counters are today's.
                    await conn.execute('UPDATE monitor_status SET stats_date = ? WHERE monitor_id = ?', [today, monitorId]);
                } else if (await rolloverRow(conn, status, today)) {
                    rolled++;
                }
            }
            await conn.commit();
        } catch (error) {
            await conn.rollback().catch(() => {});
            logger.error(`Rollover failed for monitor ${monitorId}: ${error.message}`);
        } finally {
            conn.release();
        }
    }

    await pool.execute(
        'DELETE FROM daily_uptime WHERE date < ? - INTERVAL ? DAY',
        [today, config.monitor.dailyRetentionDays]
    );
    await pool.execute(
        'DELETE FROM monitor_hourly WHERE hour < UTC_TIMESTAMP() - INTERVAL ? DAY',
        [config.monitor.dailyRetentionDays]
    );
    await pool.execute('DELETE FROM maintenance_windows WHERE ends_at < UTC_TIMESTAMP() - INTERVAL 180 DAY');

    if (rolled > 0) {
        logger.info(`Rolled over daily uptime for ${rolled} monitor(s)`);
    }
    return rolled;
}

module.exports = { rolloverRow, rolloverAll };
