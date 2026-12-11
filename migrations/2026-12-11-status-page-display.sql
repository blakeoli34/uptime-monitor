-- 2026-12-11: per-page display options and per-monitor details on status pages.
-- Safe to run once on top of 2026-12-10-alerts-and-workspace.sql.

SET NAMES utf8mb4;

ALTER TABLE status_pages
    ADD COLUMN show_uptime TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN show_bars TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN show_response_time TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN show_incidents TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN show_error_details TINYINT(1) NOT NULL DEFAULT 1;

ALTER TABLE status_page_monitors
    ADD COLUMN display_name VARCHAR(255) NULL,
    ADD COLUMN description VARCHAR(255) NULL,
    ADD COLUMN show_link TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN sort_order INT NOT NULL DEFAULT 0;

-- Keep today's alphabetical order as the starting order.
UPDATE status_page_monitors spm
JOIN (
    SELECT spm2.status_page_id, spm2.monitor_id,
           ROW_NUMBER() OVER (PARTITION BY spm2.status_page_id ORDER BY m.name) AS n
    FROM status_page_monitors spm2
    JOIN monitors m ON m.id = spm2.monitor_id
) o ON o.status_page_id = spm.status_page_id AND o.monitor_id = spm.monitor_id
SET spm.sort_order = o.n;
