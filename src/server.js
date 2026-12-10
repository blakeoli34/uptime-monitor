const express = require('express');
const UptimeMonitor = require('./monitor');
const config = require('./utils/config');
const { rolloverAll } = require('./rollover');
const { logger, addRequestContext } = require('./utils/logger');

const app = express();
const monitor = new UptimeMonitor();

// This API controls the monitors and is meant only for the PHP app on the same host.
// nginx forwards /api/ here and always adds X-Forwarded-For / X-Real-IP, so any request
// carrying those headers came from the internet: refuse it.
app.use((req, res, next) => {
    if (req.headers['x-forwarded-for'] || req.headers['x-real-ip']) {
        return res.status(404).json({ status: 'error', message: 'Not found' });
    }
    next();
});

app.use(express.json());
app.use(addRequestContext);

const parseId = (value) => {
    const id = Number(value);
    return Number.isInteger(id) && id > 0 ? id : null;
};

app.get('/api/monitors/:id/status', async (req, res) => {
    const id = parseId(req.params.id);
    if (!id) return res.status(400).json({ status: 'error', message: 'Invalid monitor ID' });
    try {
        const [rows] = await monitor.db.execute(
            'SELECT current_status, last_check_time, last_response_time, last_error_message FROM monitor_status WHERE monitor_id = ?',
            [id]
        );
        if (rows.length === 0) {
            return res.json({ status: 'unknown', message: 'No monitoring data available' });
        }
        res.json({
            status: 'success',
            data: {
                status: rows[0].current_status,
                checked_at: rows[0].last_check_time, // serialized as ISO-8601 UTC
                response_time: rows[0].last_response_time,
                error_message: rows[0].last_error_message
            }
        });
    } catch (error) {
        logger.error('Failed to get monitor status', { monitorId: id, error: error.message });
        res.status(500).json({ status: 'error', message: 'Internal server error' });
    }
});

app.get('/api/monitors/:id/stats', async (req, res) => {
    const id = parseId(req.params.id);
    if (!id) return res.status(400).json({ status: 'error', message: 'Invalid monitor ID' });
    try {
        const [[today]] = await monitor.db.execute(
            `SELECT todays_checks, todays_successful_checks, daily_uptime_percentage, last_response_time
             FROM monitor_status WHERE monitor_id = ?`,
            [id]
        );
        res.json({
            status: 'success',
            data: {
                total_checks: today ? today.todays_checks : 0,
                successful_checks: today ? today.todays_successful_checks : 0,
                uptime_percentage: today ? Number(today.daily_uptime_percentage) : 100,
                last_response_time: today ? today.last_response_time : null
            }
        });
    } catch (error) {
        logger.error('Failed to get monitor stats', { monitorId: id, error: error.message });
        res.status(500).json({ status: 'error', message: 'Internal server error' });
    }
});

app.post('/api/monitors/start', async (req, res) => {
    const id = parseId(req.body && req.body.monitorId);
    if (!id) return res.status(400).json({ status: 'error', message: 'Monitor ID is required' });
    try {
        const started = await monitor.startMonitor(id);
        logger.info('Monitor started', { monitorId: id, active: started });
        res.json({ status: 'success', message: started ? 'Monitor started successfully' : 'Monitor is inactive' });
    } catch (error) {
        logger.error('Failed to start monitor', { monitorId: id, error: error.message });
        res.status(error.message === 'Monitor not found' ? 404 : 500).json({ status: 'error', message: error.message });
    }
});

app.post('/api/monitors/stop', (req, res) => {
    const id = parseId(req.body && req.body.monitorId);
    if (!id) return res.status(400).json({ status: 'error', message: 'Monitor ID is required' });
    monitor.stopMonitor(id);
    logger.info('Monitor stopped', { monitorId: id });
    res.json({ status: 'success', message: 'Monitor stopped successfully' });
});

app.post('/api/monitors/:id/check', async (req, res) => {
    const id = parseId(req.params.id);
    if (!id) return res.status(400).json({ status: 'error', message: 'Invalid monitor ID' });
    try {
        const result = await monitor.checkNow(id);
        res.json({
            status: 'success',
            data: {
                up: result.up,
                response_time: result.responseTime,
                error: result.error || null,
                note: result.note || null,
                recorded: result.recorded,
                ssl_expires_at: result.cert && result.cert.validTo ? result.cert.validTo.toISOString() : null
            }
        });
    } catch (error) {
        res.status(error.message === 'Monitor not found' ? 404 : 409).json({ status: 'error', message: error.message });
    }
});

app.post('/api/alerts/test', async (req, res) => {
    const id = parseId(req.body && req.body.channelId);
    if (!id) return res.status(400).json({ status: 'error', message: 'Channel ID is required' });
    try {
        monitor.settings.invalidate();
        const result = await monitor.notifier.testChannel(id);
        res.json({ status: result.ok ? 'success' : 'error', message: result.ok ? 'Test alert sent' : result.error });
    } catch (error) {
        res.status(500).json({ status: 'error', message: error.message });
    }
});

app.post('/api/alerts/test-email', async (req, res) => {
    const to = req.body && typeof req.body.to === 'string' ? req.body.to.trim() : '';
    if (!/^[^\s@]+@[^\s@]+$/.test(to)) return res.status(400).json({ status: 'error', message: 'A valid address is required' });
    monitor.settings.invalidate();
    const result = await monitor.notifier.testEmail(to);
    res.json({ status: result.ok ? 'success' : 'error', message: result.ok ? `Test email sent to ${to}` : result.error });
});

app.post('/api/settings/reload', (req, res) => {
    monitor.settings.invalidate();
    res.json({ status: 'success' });
});

app.get('/api/health', (req, res) => {
    res.json({ status: 'healthy', environment: config.app.env, monitors: monitor.size });
});

// Error handler must be registered after the routes.
app.use((err, req, res, next) => {
    logger.error('Express error:', { error: err.message, stack: err.stack, path: req.path, method: req.method });
    res.status(500).json({ status: 'error', message: config.app.debug ? err.message : 'Internal server error' });
});

let server;
let rolloverTimer;

async function runRollover() {
    try {
        await rolloverAll(monitor.db, logger);
    } catch (error) {
        logger.error(`Daily rollover sweep failed: ${error.message}`);
    }
}

async function startServer() {
    try {
        await monitor.initialize();
        await runRollover();
        // Catch midnight for monitors that are paused or check infrequently.
        rolloverTimer = setInterval(runRollover, 5 * 60 * 1000);

        await monitor.startAll();

        server = app.listen(config.monitor.port, config.monitor.host, () => {
            logger.info(`Server running on ${config.monitor.host}:${config.monitor.port}`, {
                environment: config.app.env,
                timezone: config.app.timezone
            });
        });
    } catch (error) {
        logger.critical('Failed to start server:', { error: error.message, stack: error.stack });
        process.exit(1);
    }
}

async function shutdown(signal) {
    logger.info(`Received ${signal}, shutting down`);
    clearInterval(rolloverTimer);
    if (server) server.close();
    try {
        await monitor.close();
    } finally {
        process.exit(0);
    }
}

process.on('SIGINT', () => shutdown('SIGINT'));
process.on('SIGTERM', () => shutdown('SIGTERM'));

startServer();
