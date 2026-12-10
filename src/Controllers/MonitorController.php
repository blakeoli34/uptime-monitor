<?php
namespace Controllers;

use Core\Checker;
use Core\CSRF;
use Core\Database;
use Core\History;
use Core\Time;

class MonitorController extends BaseController {
    private $db;

    private const TYPES = ['http', 'tcp', 'ssl'];
    private const INTERVALS = [60, 120, 300, 600];

    public function __construct() {
        parent::__construct();
        $this->auth->requireLogin();
        $this->db = Database::getInstance();
    }

    public function index() {
        $monitors = $this->db->query(
            "SELECT m.*,
                    ms.current_status, ms.status_since, ms.stats_date,
                    ms.last_response_time,
                    ms.last_check_time AS last_checked,
                    ms.last_error_message AS latest_error,
                    ms.daily_uptime_percentage AS todays_uptime,
                    ms.ssl_expires_at,
                    (SELECT COUNT(*) FROM monitor_alert_channels mac WHERE mac.monitor_id = m.id) AS channel_count
             FROM monitors m
             LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
             ORDER BY (ms.current_status = 0 AND m.active = 1) DESC, m.active DESC, m.name ASC"
        )->fetchAll();

        $history = History::daily($monitors, 30);
        $maintenance = array_flip(History::inMaintenance());
        foreach ($monitors as &$monitor) {
            $h = $history[(int)$monitor['id']];
            $monitor['history'] = $h['series'];
            $monitor['uptime_30d'] = $h['average'];
            $monitor['in_maintenance'] = isset($maintenance[(int)$monitor['id']]);
        }
        unset($monitor);

        $this->view('monitors/list', ['monitors' => $monitors, 'pageTitle' => 'Monitors']);
    }

    /* ---------- Detail page ---------- */

    public function show($id) {
        $monitor = $this->findWithStatus((int)$id);

        $history = History::daily([$monitor], 90)[(int)$monitor['id']];

        // Hourly rollups for the last 30 days drive the response-time chart and short-range uptime.
        $hourly = $this->db->query(
            "SELECT hour, checks, failures, response_total, response_min, response_max
             FROM monitor_hourly
             WHERE monitor_id = ? AND hour >= UTC_TIMESTAMP() - INTERVAL 30 DAY
             ORDER BY hour ASC",
            [$monitor['id']]
        )->fetchAll();

        $points = [];
        $now = time();
        $cuts = ['24h' => $now - 86400, '7d' => $now - 7 * 86400, '30d' => 0];
        $agg = ['24h' => [0, 0, 0], '7d' => [0, 0, 0], '30d' => [0, 0, 0]];
        foreach ($hourly as $h) {
            $ts = Time::fromDb($h['hour'])->getTimestamp();
            $checks = (int)$h['checks'];
            $points[] = [
                't' => $ts,
                'avg' => $checks ? (int)round($h['response_total'] / $checks) : null,
                'min' => $h['response_min'] !== null ? (int)$h['response_min'] : null,
                'max' => $h['response_max'] !== null ? (int)$h['response_max'] : null,
                'checks' => $checks,
                'fail' => (int)$h['failures'],
            ];
            foreach ($cuts as $key => $cut) {
                // An hour bucket counts if any part of it falls inside the range.
                if ($ts + 3600 > $cut) {
                    $agg[$key][0] += $checks;
                    $agg[$key][1] += (int)$h['failures'];
                    $agg[$key][2] += (int)$h['response_total'];
                }
            }
        }
        $stats = [];
        foreach ($agg as $key => [$checks, $fails, $total]) {
            $stats[$key] = [
                'uptime' => $checks ? 100 * ($checks - $fails) / $checks : null,
                'response' => $checks ? (int)round($total / $checks) : null,
                'checks' => $checks,
            ];
        }
        $stats['90d'] = ['uptime' => $history['average'], 'response' => null, 'checks' => null];

        $incidents = $this->db->query(
            "SELECT id, started_at, ended_at, error_message, duration_seconds, reminders_sent
             FROM monitor_incidents WHERE monitor_id = ?
             ORDER BY started_at DESC LIMIT 50",
            [$monitor['id']]
        )->fetchAll();
        foreach ($incidents as &$incident) {
            $incident['duration_seconds'] = $incident['ended_at']
                ? (int)$incident['duration_seconds']
                : Time::secondsSince($incident['started_at']);
        }
        unset($incident);

        $maintenance = $this->db->query(
            "SELECT mw.*, u.username AS created_by_name,
                    (mw.starts_at <= UTC_TIMESTAMP() AND mw.ends_at > UTC_TIMESTAMP()) AS is_active,
                    (mw.starts_at > UTC_TIMESTAMP()) AS is_upcoming
             FROM maintenance_windows mw
             LEFT JOIN users u ON u.id = mw.created_by
             WHERE mw.monitor_id = ? AND mw.ends_at > UTC_TIMESTAMP() - INTERVAL 30 DAY
             ORDER BY (mw.ends_at > UTC_TIMESTAMP()) DESC, mw.starts_at ASC",
            [$monitor['id']]
        )->fetchAll();

        $notices = $this->db->query(
            "SELECT n.*, u.username AS created_by_name
             FROM monitor_notices n
             LEFT JOIN users u ON u.id = n.created_by
             WHERE n.monitor_id = ? AND (n.resolved_at IS NULL OR n.created_at > UTC_TIMESTAMP() - INTERVAL 90 DAY)
             ORDER BY (n.resolved_at IS NULL) DESC, n.created_at DESC",
            [$monitor['id']]
        )->fetchAll();

        $statusPages = $this->db->query(
            "SELECT sp.id, sp.name, sp.slug FROM status_pages sp
             JOIN status_page_monitors spm ON spm.status_page_id = sp.id
             WHERE spm.monitor_id = ? ORDER BY sp.name",
            [$monitor['id']]
        )->fetchAll();

        $channels = $this->db->query(
            "SELECT c.id, c.name, c.type FROM alert_channels c
             JOIN monitor_alert_channels mac ON mac.channel_id = c.id
             WHERE mac.monitor_id = ? ORDER BY c.name",
            [$monitor['id']]
        )->fetchAll();

        $this->view('monitors/show', [
            'pageTitle' => $monitor['name'],
            'monitor' => $monitor,
            'history' => $history,
            'points' => $points,
            'stats' => $stats,
            'incidents' => $incidents,
            'maintenance' => $maintenance,
            'notices' => $notices,
            'statusPages' => $statusPages,
            'channels' => $channels,
            'inMaintenance' => (bool)array_filter($maintenance, fn($w) => (int)$w['is_active'] === 1),
        ]);
    }

    /** POST /monitors/{id}/check: run a check now and return the result as JSON. */
    public function check($id) {
        if (!CSRF::validateToken($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) {
            $this->json(['status' => 'error', 'message' => 'Invalid security token'], 419);
            return;
        }
        $this->findWithStatus((int)$id);
        $res = Checker::call('POST', '/api/monitors/' . (int)$id . '/check', [], 30);
        if ($res === null) {
            $this->json(['status' => 'error', 'message' => 'The checker service is not reachable'], 503);
            return;
        }
        $this->json($res, ($res['status'] ?? '') === 'success' ? 200 : 409);
    }

    /** POST /monitors/{id}/toggle: pause or resume. */
    public function toggle($id) {
        $this->requireCsrf('/monitors/' . (int)$id);
        $monitor = $this->findWithStatus((int)$id);
        $active = $monitor['active'] ? 0 : 1;
        $this->db->query("UPDATE monitors SET active = ? WHERE id = ?", [$active, $monitor['id']]);
        if ($active) {
            Checker::start((int)$monitor['id']);
        } else {
            Checker::stop((int)$monitor['id']);
        }
        $this->flash('success', $active ? 'Monitoring resumed' : 'Monitor paused. Its history is kept.');
        $return = (string)($_POST['return'] ?? '');
        $this->redirect(preg_match('#^/[a-z0-9/\-]*$#i', $return) ? $return : '/monitors/' . (int)$monitor['id']);
    }

    /* ---------- Create / edit ---------- */

    public function create() {
        $channels = $this->allChannels();
        $this->view('monitors/edit', [
            'monitor' => null,
            'isNew' => true,
            'pageTitle' => 'Add monitor',
            'channels' => $channels,
            'selectedChannels' => array_map(
                fn($c) => (int)$c['id'],
                array_filter($channels, fn($c) => (int)$c['is_default'] === 1)
            ),
        ]);
    }

    public function edit($id) {
        $monitor = $this->db->query("SELECT * FROM monitors WHERE id = ?", [(int)$id])->fetch();
        if (!$monitor) {
            $this->error('Monitor not found', 404);
        }
        $selected = $this->db->query(
            "SELECT channel_id FROM monitor_alert_channels WHERE monitor_id = ?",
            [$monitor['id']]
        )->fetchAll(\PDO::FETCH_COLUMN);

        $this->view('monitors/edit', [
            'monitor' => $monitor,
            'isNew' => false,
            'pageTitle' => 'Edit ' . $monitor['name'],
            'channels' => $this->allChannels(),
            'selectedChannels' => array_map('intval', $selected),
        ]);
    }

    public function store() {
        $this->requireCsrf('/monitors/add');
        $data = $this->validated('/monitors/add');

        try {
            $this->db->getConnection()->beginTransaction();
            $this->db->query(
                "INSERT INTO monitors (user_id, name, url, type, interval_seconds, port, expected_status_code,
                                       keyword, keyword_mode, keyword_case_sensitive)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                [
                    $this->auth->getCurrentUser()['id'],
                    $data['name'], $data['url'], $data['type'], $data['interval_seconds'], $data['port'],
                    $data['expected_status_code'], $data['keyword'], $data['keyword_mode'], $data['keyword_case_sensitive'],
                ]
            );
            $monitorId = (int)$this->db->getConnection()->lastInsertId();
            $this->syncChannels($monitorId);
            $this->db->getConnection()->commit();

            Checker::start($monitorId);
            $this->flash('success', 'Monitor created. The first check is running now.');
            $this->redirect('/monitors/' . $monitorId);
        } catch (\Exception $e) {
            if ($this->db->getConnection()->inTransaction()) {
                $this->db->getConnection()->rollBack();
            }
            $this->flash('danger', 'Failed to create monitor: ' . $e->getMessage());
            $this->redirect('/monitors/add');
        }
    }

    public function update($id) {
        $id = (int)$id;
        $this->requireCsrf("/monitors/$id/edit");
        $data = $this->validated("/monitors/$id/edit");
        if (!$this->db->query("SELECT 1 FROM monitors WHERE id = ?", [$id])->fetchColumn()) {
            $this->error('Monitor not found', 404);
        }

        try {
            $this->db->getConnection()->beginTransaction();
            $this->db->query(
                "UPDATE monitors
                 SET name = ?, url = ?, type = ?, interval_seconds = ?, port = ?, expected_status_code = ?,
                     keyword = ?, keyword_mode = ?, keyword_case_sensitive = ?
                 WHERE id = ?",
                [
                    $data['name'], $data['url'], $data['type'], $data['interval_seconds'], $data['port'],
                    $data['expected_status_code'], $data['keyword'], $data['keyword_mode'], $data['keyword_case_sensitive'],
                    $id,
                ]
            );
            $this->syncChannels($id);
            $this->db->getConnection()->commit();

            // The service reloads the monitor and replaces its schedule on start.
            Checker::start($id);
            $this->flash('success', 'Monitor updated');
            $this->redirect('/monitors/' . $id);
        } catch (\Exception $e) {
            if ($this->db->getConnection()->inTransaction()) {
                $this->db->getConnection()->rollBack();
            }
            $this->flash('danger', 'Failed to update monitor: ' . $e->getMessage());
            $this->redirect("/monitors/$id/edit");
        }
    }

    public function delete($id) {
        $this->requireCsrf('/monitors');
        try {
            Checker::stop((int)$id);
            $result = $this->db->query("DELETE FROM monitors WHERE id = ?", [(int)$id]);
            $result->rowCount() > 0
                ? $this->flash('success', 'Monitor deleted.')
                : $this->flash('danger', 'Monitor not found.');
        } catch (\Exception $e) {
            $this->flash('danger', 'Failed to delete monitor: ' . $e->getMessage());
        }
        $this->redirect('/monitors');
    }

    /* ---------- Helpers ---------- */

    private function findWithStatus(int $id): array {
        $monitor = $this->db->query(
            "SELECT m.*, ms.current_status, ms.status_since, ms.last_check_time, ms.last_response_time,
                    ms.last_error_message, ms.daily_uptime_percentage AS todays_uptime, ms.stats_date,
                    ms.ssl_expires_at, ms.ssl_issuer, ms.ssl_checked_at,
                    po.started_at AS failing_since, u.username AS created_by_name
             FROM monitors m
             LEFT JOIN monitor_status ms ON ms.monitor_id = m.id
             LEFT JOIN monitor_potential_outages po ON po.monitor_id = m.id
             LEFT JOIN users u ON u.id = m.user_id
             WHERE m.id = ?",
            [$id]
        )->fetch();
        if (!$monitor) {
            $this->error('Monitor not found', 404);
        }
        return $monitor;
    }

    private function allChannels(): array {
        return $this->db->query(
            "SELECT id, name, type, is_default FROM alert_channels ORDER BY is_default DESC, name ASC"
        )->fetchAll();
    }

    private function syncChannels(int $monitorId): void {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['channels'] ?? [])))));
        $this->db->query("DELETE FROM monitor_alert_channels WHERE monitor_id = ?", [$monitorId]);
        if ($ids) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $this->db->query(
                "INSERT INTO monitor_alert_channels (monitor_id, channel_id)
                 SELECT ?, id FROM alert_channels WHERE id IN ($placeholders)",
                array_merge([$monitorId], $ids)
            );
        }
    }

    /** Validate the monitor form; on failure flash the errors and go back. */
    private function validated(string $back): array {
        $errors = [];
        $type = in_array($_POST['type'] ?? '', self::TYPES, true) ? $_POST['type'] : null;
        $name = trim((string)($_POST['name'] ?? ''));
        $url = trim((string)($_POST['url'] ?? ''));

        if ($type === null) $errors[] = 'Pick a check type.';
        if ($name === '' || mb_strlen($name) > 255) $errors[] = 'Give the monitor a name (up to 255 characters).';

        if ($type === 'http') {
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url) || strlen($url) > 255) {
                $errors[] = 'Enter a full URL starting with http:// or https://.';
            }
        } elseif ($type !== null) {
            $url = preg_replace('#^[a-z]+://#i', '', $url);
            $url = rtrim(explode('/', $url)[0] ?? '', '.');
            if ($url === '' || strlen($url) > 255 || !preg_match('/^[a-z0-9.\-:\[\]]+$/i', $url)) {
                $errors[] = 'Enter a hostname or IP address.';
            }
        }

        $port = null;
        if ($type === 'tcp') {
            $port = filter_var($_POST['port'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
            if ($port === false) {
                $errors[] = 'Enter a port between 1 and 65535.';
                $port = null;
            }
        }

        $expected = null;
        $keyword = null;
        if ($type === 'http') {
            $raw = trim((string)($_POST['expected_status_code'] ?? ''));
            if ($raw !== '') {
                $expected = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 599]]);
                if ($expected === false) {
                    $errors[] = 'Expected status must be between 100 and 599.';
                    $expected = null;
                }
            }
            $keyword = trim((string)($_POST['keyword'] ?? ''));
            if (mb_strlen($keyword) > 500) $errors[] = 'Keep the keyword under 500 characters.';
            $keyword = $keyword === '' ? null : $keyword;
        }

        if ($errors) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Please fix the following', 'errors' => $errors];
            $this->redirect($back);
        }

        $interval = (int)($_POST['interval_seconds'] ?? 300);
        return [
            'name' => $name,
            'url' => $url,
            'type' => $type,
            'port' => $port,
            'interval_seconds' => in_array($interval, self::INTERVALS, true) ? $interval : 300,
            'expected_status_code' => $expected,
            'keyword' => $keyword,
            'keyword_mode' => ($_POST['keyword_mode'] ?? '') === 'absent' ? 'absent' : 'present',
            'keyword_case_sensitive' => !empty($_POST['keyword_case_sensitive']) ? 1 : 0,
        ];
    }
}
