/**
 * Manual / fallback daily rollover. The monitor service already rolls each monitor
 * over at local midnight on its own, so this cron job is optional. It is safe to run
 * at any time and any number of times: it archives counters only for days that have
 * already ended, under the correct date.
 */
const { createPool } = require('./db');
const { rolloverAll } = require('./rollover');
const { logger } = require('./utils/logger');

(async () => {
    const pool = createPool();
    try {
        const rolled = await rolloverAll(pool, logger);
        logger.info(`Daily rollover finished (${rolled} monitor(s) rolled over)`);
    } catch (error) {
        logger.error('Error during daily uptime data rollover:', { error: error.message });
        process.exitCode = 1;
    } finally {
        await pool.end();
    }
})();
