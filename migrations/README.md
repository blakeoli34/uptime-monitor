# Deploying the 2026-12-10 alerts + workspace update

Run on `js-software` from `/var/www/uptimemonitor`. Expect about a minute of no checks.

```bash
cd /var/www/uptimemonitor
set -a; . ./.env; set +a

# 1. Back up the database (this migration drops monitor_logs and the old webhook column)
mysqldump --single-transaction --no-tablespaces -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" | gzip > ~/uptimemonitor-$(date +%F).sql.gz

# 2. Stop the checker
pm2 stop uptime

# 3. Pull the code and install the new dependency (nodemailer)
git pull origin master
npm install --omit=dev

# 4. Migrate
mysql -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" < migrations/2026-12-10-alerts-and-workspace.sql

# 5. Remove the old untracked config file (it held DB credentials and is no longer used)
rm -f config.js

# 6. Start the checker again
pm2 restart uptime --update-env
pm2 logs uptime --lines 20 --nostream
```

What the migration does:

- Each distinct webhook URL becomes an alert channel (Settings → Alerts) using the
  Slack/Mattermost payload the old code sent. The most-used one is the default for new monitors.
- Existing users become admins; new users default to members.
- `search_string` becomes `keyword`; `webhook_url`, `last_check_status` and `monitor_logs` are dropped.
- Existing API keys (there were none) are cleared; keys are now stored hashed.

Email alerts need SMTP details in Settings → Email before email channels can send.

## Rollback

```bash
pm2 stop uptime
git checkout 0bde6c8
gunzip < ~/uptimemonitor-YYYY-MM-DD.sql.gz | mysql -u"$DB_USER" -p"$DB_PASS" "$DB_NAME"
npm install --omit=dev
pm2 restart uptime
```

---

# Deploying the 2026-12-09 timezone + performance update

Run on `js-software` from `/var/www/uptimemonitor`. Expect about a minute of no checks.

```bash
cd /var/www/uptimemonitor
set -a; . ./.env; set +a

# 1. Back up the database (keeps the old monitor_logs table too)
mysqldump --single-transaction -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" | gzip > ~/uptimemonitor-$(date +%F).sql.gz

# 2. Stop the checker so nothing writes during the migration
pm2 stop uptime

# 3. Pull the code
git fetch origin && git checkout master && git pull origin master

# 4. Migrate the schema/data
mysql -u"$DB_USER" -p"$DB_PASS" "$DB_NAME" < migrations/2026-12-09-timezone-and-performance.sql

# 5. Start the checker again
pm2 restart uptime --update-env
pm2 logs uptime --lines 20 --nostream
curl -s http://127.0.0.1:3000/api/health
```

Then update the crontab (`crontab -e`):

- Delete `0 2 * * * pm2 restart uptime`. The service now uses a connection pool
  that reconnects on its own, so it no longer needs a nightly restart.
- `0 0 * * * node .../src/daily-rollover.js` can stay or go. The service now rolls
  each monitor over at local midnight itself, and the script is safe to run at any time.

## Optional .env settings

| Key | Default | Purpose |
| --- | --- | --- |
| `TIMEZONE` | `America/Detroit` | Timezone for calendar days and displayed times (already set) |
| `OUTAGE_THRESHOLD_SECONDS` | `120` | How long failures must last before an incident and a DOWN alert |
| `ALLOW_REGISTRATION` | `false` | Allow public sign-up at `/register` |
| `NODE_HOST` | `127.0.0.1` | Interface the Node control API listens on |
| `DB_POOL_SIZE` | `5` | MySQL connections used by the checker |

## Rollback

```bash
pm2 stop uptime
git checkout d64c389
gunzip < ~/uptimemonitor-YYYY-MM-DD.sql.gz | mysql -u"$DB_USER" -p"$DB_PASS" "$DB_NAME"
pm2 restart uptime
```
