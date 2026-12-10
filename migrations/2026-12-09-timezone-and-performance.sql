-- Uptime Monitor: timezone + performance migration (2026-12-09)
--
-- Run ONCE, with the Node service stopped (pm2 stop uptime), BEFORE deploying the new code:
--   mysql -u uptime_user -p uptimemonitor < migrations/2026-12-09-timezone-and-performance.sql
--
-- TIMESTAMP columns need no data changes: MySQL stores them in UTC internally, and the
-- app now reads and writes them with session time_zone = '+00:00'.

-- 1. daily_uptime rows were written by the 00:00 cron with CURRENT_DATE(), which is
--    already the *next* day, so every row is labelled one day late. Shift them back.
UPDATE daily_uptime SET date = date - INTERVAL 1 DAY;

-- 2. daily_uptime: one row per monitor per day (lets rollover be idempotent), and
--    store raw check counts so the dashboard can weight days correctly.
ALTER TABLE daily_uptime
    ADD COLUMN total_checks INT NULL AFTER uptime_percentage,
    ADD COLUMN successful_checks INT NULL AFTER total_checks,
    ADD UNIQUE KEY uq_monitor_date (monitor_id, date),
    DROP KEY monitor_id,
    DROP KEY date,
    ADD KEY idx_date (date);

-- 3. monitor_status: remember which local day the counters belong to, so the Node
--    service can roll each monitor over itself at local midnight (no cron needed).
--    NULL means "today" -- the service stamps the current local date on its first check.
ALTER TABLE monitor_status ADD COLUMN stats_date DATE NULL AFTER daily_uptime_percentage;

-- 4. Incidents: support the "open incident for monitor" and "recent incidents" lookups.
ALTER TABLE monitor_incidents
    ADD KEY idx_monitor_open (monitor_id, ended_at),
    ADD KEY idx_started_at (started_at);

-- 5. Drop duplicate indexes (each duplicates a primary/unique key or another index and
--    only slows writes).
ALTER TABLE monitors
    DROP KEY idx_monitors_user_id,
    DROP KEY idx_monitor_user_id;
ALTER TABLE status_page_monitors
    DROP KEY idx_page_monitor,
    DROP KEY idx_status_page_id,
    DROP KEY idx_status_page_monitors_composite,
    DROP KEY idx_status_page_monitors_page_id,
    DROP KEY idx_status_page_monitors_page_monitor;
ALTER TABLE status_pages DROP KEY idx_slug;
ALTER TABLE users
    DROP KEY idx_username,
    DROP KEY idx_email;

-- 6. Names/descriptions used to be HTML-escaped before saving, which leaked entities
--    like "Blake&#039;s Bar" into webhooks. Store plain text; views escape on output.
UPDATE monitors SET name =
    REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(name, '&lt;', '<'), '&gt;', '>'), '&quot;', '"'), '&#039;', ''''), '&amp;', '&');
UPDATE status_pages SET
    name = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(name, '&lt;', '<'), '&gt;', '>'), '&quot;', '"'), '&#039;', ''''), '&amp;', '&'),
    description = REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(description, '&lt;', '<'), '&gt;', '>'), '&quot;', '"'), '&#039;', ''''), '&amp;', '&');
