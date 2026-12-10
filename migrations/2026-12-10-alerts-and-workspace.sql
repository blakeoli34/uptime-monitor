-- 2026-12-10: alert channels, settings, maintenance, notices, users, API keys, cleanup.
-- Safe to run once on top of 2026-12-09-timezone-and-performance.sql.
-- All TIMESTAMP columns are written and read in UTC.

SET NAMES utf8mb4;

-- ---------------------------------------------------------------------------
-- Users: shared workspace with roles. Every existing user becomes an admin.
-- ---------------------------------------------------------------------------
ALTER TABLE users
    ADD COLUMN role ENUM('admin', 'member') NOT NULL DEFAULT 'member' AFTER email,
    ADD COLUMN last_login_at TIMESTAMP NULL DEFAULT NULL;
UPDATE users SET role = 'admin';

-- ---------------------------------------------------------------------------
-- Global settings (key/value).
-- ---------------------------------------------------------------------------
CREATE TABLE settings (
    name VARCHAR(64) NOT NULL PRIMARY KEY,
    value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO settings (name, value) VALUES
    ('still_down_enabled', '0'),
    ('still_down_minutes', '60'),
    ('still_down_repeat', '1'),
    ('ssl_alerts_enabled', '1'),
    ('smtp_host', ''),
    ('smtp_port', '587'),
    ('smtp_secure', 'tls'),
    ('smtp_user', ''),
    ('smtp_pass', ''),
    ('mail_from', ''),
    ('mail_from_name', 'Uptime');

-- ---------------------------------------------------------------------------
-- Alert channels (webhooks and email) and which monitors use them.
-- ---------------------------------------------------------------------------
CREATE TABLE alert_channels (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    type ENUM('webhook', 'email') NOT NULL,
    url VARCHAR(1000) NULL,
    method ENUM('POST', 'PUT') NOT NULL DEFAULT 'POST',
    content_type VARCHAR(100) NOT NULL DEFAULT 'application/json',
    headers TEXT NULL,
    body_template TEXT NULL,
    recipients TEXT NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    last_sent_at TIMESTAMP NULL DEFAULT NULL,
    last_error TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE monitor_alert_channels (
    monitor_id INT NOT NULL,
    channel_id INT NOT NULL,
    PRIMARY KEY (monitor_id, channel_id),
    KEY idx_channel (channel_id),
    CONSTRAINT fk_mac_monitor FOREIGN KEY (monitor_id) REFERENCES monitors (id) ON DELETE CASCADE,
    CONSTRAINT fk_mac_channel FOREIGN KEY (channel_id) REFERENCES alert_channels (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- One channel per distinct webhook URL already in use, with the payload the
-- checker has always sent (Slack / Mattermost format).
INSERT INTO alert_channels (name, type, url, body_template, is_default)
SELECT CONCAT('Webhook · ', SUBSTRING_INDEX(SUBSTRING_INDEX(w.webhook_url, '://', -1), '/', 1)),
       'webhook',
       w.webhook_url,
       '{\n  "username": "Uptime Bot",\n  "icon_url": "{{app.url}}/images/uptime-logo.png",\n  "text": "{{text}}"\n}',
       0
FROM (SELECT webhook_url, COUNT(*) AS n, MIN(id) AS first_id
      FROM monitors
      WHERE webhook_url IS NOT NULL AND webhook_url <> ''
      GROUP BY webhook_url) w
ORDER BY w.n DESC, w.first_id;

-- Same host twice? Number the names so they stay distinguishable.
UPDATE alert_channels c
JOIN (SELECT id, ROW_NUMBER() OVER (PARTITION BY name ORDER BY id) AS rn,
             COUNT(*) OVER (PARTITION BY name) AS cnt
      FROM alert_channels) d ON d.id = c.id
SET c.name = CONCAT(c.name, ' (', d.rn, ')')
WHERE d.cnt > 1;

-- The most widely used webhook becomes the default for new monitors.
UPDATE alert_channels SET is_default = 1 ORDER BY id LIMIT 1;

INSERT INTO monitor_alert_channels (monitor_id, channel_id)
SELECT m.id, c.id
FROM monitors m
JOIN alert_channels c ON c.url = m.webhook_url
WHERE m.webhook_url IS NOT NULL AND m.webhook_url <> '';

-- ---------------------------------------------------------------------------
-- Monitors: keyword checks; drop columns replaced above or never used.
-- ---------------------------------------------------------------------------
ALTER TABLE monitors
    CHANGE COLUMN search_string keyword VARCHAR(500) NULL,
    ADD COLUMN keyword_mode ENUM('present', 'absent') NOT NULL DEFAULT 'present' AFTER keyword,
    ADD COLUMN keyword_case_sensitive TINYINT(1) NOT NULL DEFAULT 0 AFTER keyword_mode,
    DROP COLUMN webhook_url,
    DROP COLUMN last_check_status;
UPDATE monitors SET keyword = NULL WHERE keyword = '';

-- ---------------------------------------------------------------------------
-- Status: SSL certificate tracking.
-- ---------------------------------------------------------------------------
ALTER TABLE monitor_status
    ADD COLUMN ssl_expires_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN ssl_issuer VARCHAR(255) NULL,
    ADD COLUMN ssl_checked_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN ssl_alert_level TINYINT NULL DEFAULT NULL;

-- Still-down reminders.
ALTER TABLE monitor_incidents
    ADD COLUMN last_reminder_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN reminders_sent INT NOT NULL DEFAULT 0;

-- ---------------------------------------------------------------------------
-- Hourly response-time and uptime rollups (monitor detail charts).
-- ---------------------------------------------------------------------------
CREATE TABLE monitor_hourly (
    monitor_id INT NOT NULL,
    hour TIMESTAMP NOT NULL,
    checks INT NOT NULL DEFAULT 0,
    failures INT NOT NULL DEFAULT 0,
    response_total BIGINT NOT NULL DEFAULT 0,
    response_min INT NULL,
    response_max INT NULL,
    PRIMARY KEY (monitor_id, hour),
    KEY idx_hour (hour),
    CONSTRAINT fk_hourly_monitor FOREIGN KEY (monitor_id) REFERENCES monitors (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ---------------------------------------------------------------------------
-- Maintenance windows and public notices.
-- ---------------------------------------------------------------------------
CREATE TABLE maintenance_windows (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    monitor_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    starts_at TIMESTAMP NOT NULL,
    ends_at TIMESTAMP NOT NULL,
    notes TEXT NULL,
    created_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_monitor_window (monitor_id, starts_at, ends_at),
    CONSTRAINT fk_mw_monitor FOREIGN KEY (monitor_id) REFERENCES monitors (id) ON DELETE CASCADE,
    CONSTRAINT fk_mw_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE monitor_notices (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    monitor_id INT NOT NULL,
    severity ENUM('info', 'minor', 'major') NOT NULL DEFAULT 'info',
    title VARCHAR(255) NOT NULL,
    body TEXT NULL,
    resolved_at TIMESTAMP NULL DEFAULT NULL,
    created_by INT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    KEY idx_monitor_created (monitor_id, created_at),
    CONSTRAINT fk_notice_monitor FOREIGN KEY (monitor_id) REFERENCES monitors (id) ON DELETE CASCADE,
    CONSTRAINT fk_notice_user FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ---------------------------------------------------------------------------
-- API keys: store a SHA-256 hash, never the key itself.
-- ---------------------------------------------------------------------------
DELETE FROM api_keys;
ALTER TABLE api_keys
    CHANGE COLUMN key_value key_hash CHAR(64) NOT NULL,
    ADD COLUMN key_prefix VARCHAR(16) NOT NULL DEFAULT '' AFTER key_hash,
    ADD COLUMN last_used_at TIMESTAMP NULL DEFAULT NULL;
ALTER TABLE api_keys DROP FOREIGN KEY api_keys_ibfk_1;
ALTER TABLE api_keys ADD CONSTRAINT api_keys_ibfk_1 FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE;

-- ---------------------------------------------------------------------------
-- Cleanup: the per-check log table was replaced by daily_uptime in 2026-12-09.
-- ---------------------------------------------------------------------------
DROP TABLE IF EXISTS monitor_logs;

-- ---------------------------------------------------------------------------
-- "Keep me signed in" tokens (selector + hashed validator).
-- ---------------------------------------------------------------------------
CREATE TABLE remember_tokens (
    id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    selector CHAR(24) NOT NULL,
    validator_hash CHAR(64) NOT NULL,
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_selector (selector),
    KEY idx_user (user_id),
    CONSTRAINT fk_rt_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
