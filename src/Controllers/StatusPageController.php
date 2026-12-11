<?php
namespace Controllers;

use Core\Database;
use Core\Config;
use Core\Time;

class StatusPageController extends BaseController {
    private $db;

    public function __construct() {
        parent::__construct();
        $this->db = Database::getInstance();
    }

    public function index() {
        $this->auth->requireLogin();
        $sql = "SELECT sp.*,
                    COUNT(spm.monitor_id) AS monitor_count,
                    SUM(CASE WHEN ms.current_status = 0 THEN 1 ELSE 0 END) AS down_count
                FROM status_pages sp
                LEFT JOIN status_page_monitors spm ON spm.status_page_id = sp.id
                LEFT JOIN monitor_status ms ON ms.monitor_id = spm.monitor_id
                GROUP BY sp.id
                ORDER BY sp.name ASC";

        $pages = $this->db->query($sql)->fetchAll();

        $this->view('status-pages/list', ['pages' => $pages, 'pageTitle' => 'Status pages']);
    }

    public function create() {
        $this->auth->requireLogin();

        $monitors = $this->db->query("SELECT id, name, type, url FROM monitors ORDER BY name ASC")->fetchAll();

        $this->view('status-pages/edit', [
            'page' => null,
            'display' => [],
            'monitors' => $monitors,
            'isNew' => true,
            'pageTitle' => 'New status page'
        ]);
    }

    public function store() {
        $this->auth->requireLogin();

        if (!\Core\CSRF::validateToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Invalid security token'];
            $this->redirect('/status-pages/add');
            return;
        }

        $validator = new \Core\Validator();
        $rules = [
            'name' => ['required', 'min:1', 'max:255'],
            'slug' => ['required', 'slug', 'min:1', 'max:255'],
            'description' => ['max:1000'],
            'is_public' => ['boolean'],
            'custom_domain' => ['max:255'],
            'monitor_ids' => []  // Made optional since it was causing validation failure
        ];

        if (!$validator->validate($_POST, $rules)) {
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Validation failed',
                'errors' => $validator->getErrors()
            ];
            $this->redirect('/status-pages/add');
            return;
        }

        $data = $validator->sanitize($_POST, [
            'name' => 'string',
            'slug' => 'string',
            'description' => 'string',
            'custom_domain' => 'string'
        ]);

        $userId = $this->auth->getCurrentUser()['id'];

        try {
            $this->db->getConnection()->beginTransaction();

            $options = $this->displayOptions();
            $sql = "INSERT INTO status_pages (user_id, name, slug, description, is_public, custom_domain,
                        show_uptime, show_bars, show_response_time, show_incidents, show_error_details)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

            $this->db->query($sql, array_merge([
                $userId,
                $data['name'],
                $data['slug'],
                $data['description'] ?? null,
                isset($_POST['is_public']) ? 1 : 0,
                $data['custom_domain'] ?? null
            ], array_values($options)));

            $pageId = (int)$this->db->getConnection()->lastInsertId();
            $this->saveMonitors($pageId);

            $this->db->getConnection()->commit();

            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Status page created successfully'];
            $this->redirect('/status-pages');

        } catch (\Exception $e) {
            $this->db->getConnection()->rollBack();
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Failed to create status page: ' . $e->getMessage()
            ];
            $this->redirect('/status-pages/add');
        }
    }

    public function update($id) {
        $this->auth->requireLogin();

        if (!\Core\CSRF::validateToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Invalid security token'];
            $this->redirect("/status-pages/$id/edit");
            return;
        }

        $validator = new \Core\Validator();
        $rules = [
            'name' => ['required', 'min:1', 'max:255'],
            'slug' => ['required', 'slug', 'min:1', 'max:255'],
            'description' => ['max:1000'],
            'is_public' => ['boolean'],
            'custom_domain' => ['max:255'],
            'monitor_ids' => []  // Made optional since it was causing validation failure
        ];

        if (!$validator->validate($_POST, $rules)) {
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Validation failed',
                'errors' => $validator->getErrors()
            ];
            $this->redirect("/status-pages/$id/edit");
            return;
        }

        $data = $validator->sanitize($_POST, [
            'name' => 'string',
            'slug' => 'string',
            'description' => 'string',
            'custom_domain' => 'string'
        ]);


        try {
            $this->db->getConnection()->beginTransaction();

            $options = $this->displayOptions();
            $sql = "UPDATE status_pages
                    SET name = ?, slug = ?, description = ?, is_public = ?, custom_domain = ?,
                        show_uptime = ?, show_bars = ?, show_response_time = ?, show_incidents = ?, show_error_details = ?
                    WHERE id = ?";

            $this->db->query($sql, array_merge([
                $data['name'],
                $data['slug'],
                $data['description'] ?? null,
                isset($_POST['is_public']) ? 1 : 0,
                $data['custom_domain'] ?? null,
            ], array_values($options), [$id]));

            $owns = $this->db->query("SELECT 1 FROM status_pages WHERE id = ?", [$id])->fetchColumn();
            if (!$owns) {
                throw new \Exception('Status page not found');
            }

            $this->saveMonitors((int)$id);

            $this->db->getConnection()->commit();

            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Status page updated successfully'];
            $this->redirect('/status-pages');

        } catch (\Exception $e) {
            $this->db->getConnection()->rollBack();
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Failed to update status page: ' . $e->getMessage()
            ];
            $this->redirect("/status-pages/$id/edit");
        }
    }

    public function edit($id) {
        $this->auth->requireLogin();
        $page = $this->db->query("SELECT * FROM status_pages WHERE id = ?", [$id])->fetch();

        if (!$page) {
            $this->error('Status page not found', 404);
        }

        $rows = $this->db->query(
            "SELECT monitor_id, display_name, description, show_link, sort_order
             FROM status_page_monitors WHERE status_page_id = ? ORDER BY sort_order, monitor_id",
            [$id]
        )->fetchAll();
        $display = [];
        foreach ($rows as $row) {
            $display[(int)$row['monitor_id']] = $row;
        }
        $selectedMonitors = array_keys($display);

        // Monitors on the page first, in page order; the rest alphabetically.
        $monitors = $this->db->query("SELECT id, name, type, url FROM monitors ORDER BY name ASC")->fetchAll();
        $rank = array_flip($selectedMonitors);
        usort($monitors, function ($a, $b) use ($rank) {
            $ra = $rank[(int)$a['id']] ?? PHP_INT_MAX;
            $rb = $rank[(int)$b['id']] ?? PHP_INT_MAX;
            return $ra <=> $rb ?: strcasecmp($a['name'], $b['name']);
        });

        $this->view('status-pages/edit', [
            'page' => $page,
            'display' => $display,
            'monitors' => $monitors,
            'selectedMonitors' => $selectedMonitors,
            'isNew' => false,
            'pageTitle' => 'Edit ' . $page['name']
        ]);
    }


    public function delete($id) {
        $this->auth->requireLogin();
        if (!\Core\CSRF::validateToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Invalid security token'];
            $this->redirect('/status-pages');
            return;
        }


        try {
            $this->db->getConnection()->beginTransaction();

            // Delete monitor associations
            $sql = "DELETE spm FROM status_page_monitors spm
                    JOIN status_pages sp ON sp.id = spm.status_page_id
                    WHERE sp.id = ?";
            $this->db->query($sql, [$id]);

            // Delete status page
            $result = $this->db->query("DELETE FROM status_pages WHERE id = ?", [$id]);

            $this->db->getConnection()->commit();

            if ($result->rowCount() > 0) {
                $_SESSION['flash'] = [
                    'type' => 'success',
                    'message' => 'Status page deleted successfully.'
                ];
            } else {
                $_SESSION['flash'] = [
                    'type' => 'danger',
                    'message' => 'Status page not found.'
                ];
            }
        } catch (\Exception $e) {
            $this->db->getConnection()->rollBack();
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Failed to delete status page: ' . $e->getMessage()
            ];
        }

        $this->redirect('/status-pages');
    }

    /** Page-level display switches from the form, in column order. */
    private function displayOptions(): array {
        $out = [];
        foreach (['show_uptime', 'show_bars', 'show_response_time', 'show_incidents', 'show_error_details'] as $key) {
            $out[$key] = isset($_POST[$key]) ? 1 : 0;
        }
        return $out;
    }

    /** Replace the page's monitors with the selected ones, in the submitted order, with their public details. */
    private function saveMonitors(int $pageId): void {
        $this->db->query("DELETE FROM status_page_monitors WHERE status_page_id = ?", [$pageId]);

        $selected = $this->existingMonitorIds((array)($_POST['monitor_ids'] ?? []));
        if (!$selected) {
            return;
        }
        $order = array_values(array_unique(array_map('intval', (array)($_POST['order'] ?? []))));
        $ordered = array_values(array_intersect($order, $selected));
        $ordered = array_merge($ordered, array_values(array_diff($selected, $ordered)));
        $details = (array)($_POST['display'] ?? []);
        $clean = function ($value, int $max) {
            $value = trim(preg_replace('/\s+/u', ' ', (string)$value));
            return $value === '' ? null : mb_substr($value, 0, $max);
        };

        foreach ($ordered as $position => $monitorId) {
            $d = (array)($details[$monitorId] ?? []);
            $this->db->query(
                "INSERT INTO status_page_monitors (status_page_id, monitor_id, display_name, description, show_link, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?)",
                [$pageId, $monitorId, $clean($d['name'] ?? '', 255), $clean($d['description'] ?? '', 255),
                 !empty($d['link']) ? 1 : 0, $position + 1]
            );
        }
    }

    /** Keep only IDs of monitors that exist. */
    private function existingMonitorIds(array $ids): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT id FROM monitors WHERE id IN ($placeholders)";
        return array_map('intval', $this->db->query($sql, $ids)->fetchAll(\PDO::FETCH_COLUMN));
    }

    // Public status page view
    public function show($slug) {
        $page = $this->db->query(
            "SELECT * FROM status_pages WHERE slug = ? AND is_public = 1",
            [$slug]
        )->fetch();

        if (!$page) {
            $this->error('Status page not found', 404);
        }

        $monitors = $this->db->query(
            "SELECT m.id, COALESCE(spm.display_name, m.name) AS name, m.type, m.url, m.created_at,
                    spm.description AS public_description, spm.show_link,
                    ms.current_status, ms.status_since, ms.stats_date, ms.last_response_time,
                    ms.daily_uptime_percentage AS todays_uptime
             FROM status_page_monitors spm
             JOIN monitors m ON m.id = spm.monitor_id
             LEFT JOIN monitor_status ms ON ms.monitor_id = m.id
             WHERE spm.status_page_id = ? AND m.active = 1
             ORDER BY spm.sort_order ASC, m.name ASC",
            [$page['id']]
        )->fetchAll();

        // 90 local calendar days ending today, in the app timezone.
        $today = Time::today();
        $todayDt = new \DateTimeImmutable($today);
        $dates = [];
        for ($i = 89; $i >= 0; $i--) {
            $dates[] = $todayDt->modify("-{$i} days")->format('Y-m-d');
        }

        // One query for every monitor's history instead of one per monitor.
        $history = [];
        $rows = $this->db->query(
            "SELECT du.monitor_id, du.date, du.uptime_percentage
             FROM daily_uptime du
             JOIN status_page_monitors spm ON spm.monitor_id = du.monitor_id
             WHERE spm.status_page_id = ? AND du.date >= ? AND du.date < ?",
            [$page['id'], $dates[0], $today]
        );
        foreach ($rows as $row) {
            $history[$row['monitor_id']][$row['date']] = (float)$row['uptime_percentage'];
        }

        foreach ($monitors as &$monitor) {
            $createdDate = Time::localDate($monitor['created_at']);
            // Counters belong to today unless the service hasn't rolled them over yet.
            $countersAreToday = $monitor['todays_uptime'] !== null
                && ($monitor['stats_date'] === null || $monitor['stats_date'] === $today);

            $series = [];
            $sum = 0.0;
            $days = 0;
            foreach ($dates as $date) {
                if ($createdDate !== null && $date < $createdDate) {
                    $series[] = ['date' => $date, 'uptime' => null, 'state' => 'before'];
                    continue;
                }
                if ($date === $today) {
                    $uptime = $countersAreToday ? (float)$monitor['todays_uptime'] : null;
                } else {
                    $uptime = $history[$monitor['id']][$date] ?? null;
                }
                $series[] = ['date' => $date, 'uptime' => $uptime, 'state' => $uptime === null ? 'nodata' : 'ok'];
                if ($uptime !== null) {
                    $sum += $uptime;
                    $days++;
                }
            }

            $monitor['daily_status'] = $series;
            $monitor['total_uptime'] = $days > 0 ? $sum / $days : 100;
            // Fall back to creation time if the monitor has never changed state.
            $monitor['status_since'] = $monitor['status_since'] ?: $monitor['created_at'];
        }
        unset($monitor);

        // Public names (a page can rename a monitor) for incidents, notices and maintenance.
        $publicName = [];
        foreach ($monitors as $monitor) {
            $publicName[(int)$monitor['id']] = $monitor['name'];
        }

        // Average response time over the last 24 hours, if the page shows it.
        if (!empty($page['show_response_time']) && $publicName) {
            $in = implode(',', array_fill(0, count($publicName), '?'));
            $avg = $this->db->query(
                "SELECT monitor_id, SUM(response_total) / NULLIF(SUM(checks), 0) AS avg_ms
                 FROM monitor_hourly
                 WHERE monitor_id IN ($in) AND hour >= UTC_TIMESTAMP() - INTERVAL 24 HOUR
                 GROUP BY monitor_id",
                array_keys($publicName)
            )->fetchAll(\PDO::FETCH_KEY_PAIR);
            foreach ($monitors as &$monitor) {
                $value = $avg[$monitor['id']] ?? null;
                $monitor['avg_response'] = $value !== null ? (int)round((float)$value) : null;
            }
            unset($monitor);
        }

        $incidents = $this->db->query(
            "SELECT mi.monitor_id, m.name AS monitor_name, mi.started_at, mi.ended_at, mi.error_message, mi.duration_seconds
             FROM monitor_incidents mi
             JOIN status_page_monitors spm ON spm.monitor_id = mi.monitor_id
             JOIN monitors m ON m.id = mi.monitor_id
             WHERE spm.status_page_id = ?
               AND mi.started_at >= UTC_TIMESTAMP() - INTERVAL 30 DAY
             ORDER BY mi.started_at DESC
             LIMIT 30",
            [$page['id']]
        )->fetchAll();

        foreach ($incidents as &$incident) {
            $incident['monitor_name'] = $publicName[(int)$incident['monitor_id']] ?? $incident['monitor_name'];
            $incident['duration_seconds'] = $incident['ended_at']
                ? (int)$incident['duration_seconds']
                : Time::secondsSince($incident['started_at']);
        }
        unset($incident);

        // Maintenance (active now, or starting within a week) and public notices.
        $ids = array_map(fn($m) => (int)$m['id'], $monitors);
        $maintenance = [];
        $notices = [];
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $maintenance = $this->db->query(
                "SELECT mw.id, mw.monitor_id, mw.title, mw.starts_at, mw.ends_at, m.name AS monitor_name,
                        (mw.starts_at <= UTC_TIMESTAMP()) AS is_active
                 FROM maintenance_windows mw JOIN monitors m ON m.id = mw.monitor_id
                 WHERE mw.monitor_id IN ($in) AND mw.ends_at > UTC_TIMESTAMP()
                   AND mw.starts_at < UTC_TIMESTAMP() + INTERVAL 7 DAY
                 ORDER BY mw.starts_at ASC",
                $ids
            )->fetchAll();
            $notices = $this->db->query(
                "SELECT n.id, n.monitor_id, n.severity, n.title, n.body, n.created_at, n.updated_at, n.resolved_at,
                        m.name AS monitor_name
                 FROM monitor_notices n JOIN monitors m ON m.id = n.monitor_id
                 WHERE n.monitor_id IN ($in)
                   AND (n.resolved_at IS NULL OR n.resolved_at > UTC_TIMESTAMP() - INTERVAL 3 DAY)
                 ORDER BY (n.resolved_at IS NULL) DESC, FIELD(n.severity, 'major', 'minor', 'info'), n.created_at DESC",
                $ids
            )->fetchAll();
        }
        foreach ($maintenance as &$w) {
            $w['monitor_name'] = $publicName[(int)$w['monitor_id']] ?? $w['monitor_name'];
        }
        unset($w);
        foreach ($notices as &$n) {
            $n['monitor_name'] = $publicName[(int)$n['monitor_id']] ?? $n['monitor_name'];
        }
        unset($n);
        $inMaintenance = [];
        foreach ($maintenance as $w) {
            if ((int)$w['is_active'] === 1) {
                $inMaintenance[(int)$w['monitor_id']] = $w;
            }
        }
        $openNotice = [];
        foreach ($notices as $n) {
            if ($n['resolved_at'] === null && !isset($openNotice[(int)$n['monitor_id']])) {
                $openNotice[(int)$n['monitor_id']] = $n;
            }
        }
        foreach ($monitors as &$monitor) {
            $monitor['maintenance'] = $inMaintenance[(int)$monitor['id']] ?? null;
            $monitor['notice'] = $openNotice[(int)$monitor['id']] ?? null;
        }
        unset($monitor);

        // A monitor under maintenance doesn't count as an outage.
        $upCount = 0;
        foreach ($monitors as $monitor) {
            if ($monitor['current_status'] || $monitor['maintenance']) {
                $upCount++;
            }
        }
        $allUp = $upCount === count($monitors);
        $partialOutage = !$allUp && $upCount > 0;

        $pageTitle = stripos($page['name'], 'status') !== false ? $page['name'] : $page['name'] . ' status';
        $base = $this->publicBase($page);

        require __DIR__ . '/../Views/status-pages/public.php';
    }

    /** Links on a custom domain live at its root; otherwise under /status/{slug}. */
    private function publicBase(array $page): string {
        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
        return strpos($host, 'status.') === 0 ? '' : '/status/' . rawurlencode($page['slug']);
    }

    /** Public detail page for one monitor on a status page. */
    public function monitor($slug, $id) {
        $page = $this->db->query(
            "SELECT * FROM status_pages WHERE slug = ? AND is_public = 1",
            [$slug]
        )->fetch();
        if (!$page) {
            $this->error('Status page not found', 404);
        }

        $monitor = $this->db->query(
            "SELECT m.id, COALESCE(spm.display_name, m.name) AS name, m.type, m.url, m.created_at,
                    spm.description AS public_description, spm.show_link,
                    ms.current_status, ms.status_since, ms.last_check_time, ms.last_response_time,
                    ms.stats_date, ms.daily_uptime_percentage AS todays_uptime
             FROM status_page_monitors spm
             JOIN monitors m ON m.id = spm.monitor_id
             LEFT JOIN monitor_status ms ON ms.monitor_id = m.id
             WHERE spm.status_page_id = ? AND spm.monitor_id = ? AND m.active = 1",
            [$page['id'], (int)$id]
        )->fetch();
        if (!$monitor) {
            $this->error('Service not found', 404);
        }
        $monitorId = (int)$monitor['id'];
        $monitor['status_since'] = $monitor['status_since'] ?: $monitor['created_at'];

        $history = \Core\History::daily([$monitor], 90)[$monitorId];
        ['points' => $points, 'stats' => $stats] = \Core\History::recent($monitorId);
        $stats['90d'] = ['uptime' => $history['average'], 'response' => null, 'checks' => null];

        $incidents = $this->db->query(
            "SELECT started_at, ended_at, error_message, duration_seconds
             FROM monitor_incidents
             WHERE monitor_id = ? AND started_at >= UTC_TIMESTAMP() - INTERVAL 90 DAY
             ORDER BY started_at DESC LIMIT 50",
            [$monitorId]
        )->fetchAll();
        foreach ($incidents as &$incident) {
            $incident['duration_seconds'] = $incident['ended_at']
                ? (int)$incident['duration_seconds']
                : Time::secondsSince($incident['started_at']);
        }
        unset($incident);

        $maintenance = $this->db->query(
            "SELECT title, starts_at, ends_at, (starts_at <= UTC_TIMESTAMP()) AS is_active
             FROM maintenance_windows
             WHERE monitor_id = ? AND ends_at > UTC_TIMESTAMP() AND starts_at < UTC_TIMESTAMP() + INTERVAL 7 DAY
             ORDER BY starts_at ASC",
            [$monitorId]
        )->fetchAll();

        $notices = $this->db->query(
            "SELECT severity, title, body, created_at, updated_at, resolved_at
             FROM monitor_notices
             WHERE monitor_id = ? AND (resolved_at IS NULL OR resolved_at > UTC_TIMESTAMP() - INTERVAL 30 DAY)
             ORDER BY (resolved_at IS NULL) DESC, FIELD(severity, 'major', 'minor', 'info'), created_at DESC",
            [$monitorId]
        )->fetchAll();

        $activeMaintenance = null;
        foreach ($maintenance as $w) {
            if ((int)$w['is_active'] === 1) {
                $activeMaintenance = $w;
                break;
            }
        }

        $base = $this->publicBase($page);
        $pageTitle = $monitor['name'] . ' · ' . $page['name'];

        require __DIR__ . '/../Views/status-pages/monitor.php';
    }
}
