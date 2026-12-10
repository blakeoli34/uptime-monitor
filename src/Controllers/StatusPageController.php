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
        $userId = $this->auth->getCurrentUser()['id'];
        
        $sql = "SELECT sp.*,
                    COUNT(spm.monitor_id) AS monitor_count,
                    SUM(CASE WHEN ms.current_status = 0 THEN 1 ELSE 0 END) AS down_count
                FROM status_pages sp
                LEFT JOIN status_page_monitors spm ON spm.status_page_id = sp.id
                LEFT JOIN monitor_status ms ON ms.monitor_id = spm.monitor_id
                WHERE sp.user_id = ?
                GROUP BY sp.id
                ORDER BY sp.name ASC";

        $pages = $this->db->query($sql, [$userId])->fetchAll();

        $this->view('status-pages/list', ['pages' => $pages, 'pageTitle' => 'Status pages']);
    }

    public function create() {
        $this->auth->requireLogin();
        
        // Get user's monitors for selection
        $userId = $this->auth->getCurrentUser()['id'];
        $sql = "SELECT id, name FROM monitors WHERE user_id = ? ORDER BY name ASC";
        $monitors = $this->db->query($sql, [$userId])->fetchAll();
        
        $this->view('status-pages/edit', [
            'page' => null,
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
            
            $sql = "INSERT INTO status_pages (user_id, name, slug, description, is_public, custom_domain) 
                    VALUES (?, ?, ?, ?, ?, ?)";

            $this->db->query($sql, [
                $userId,
                $data['name'],
                $data['slug'],
                $data['description'] ?? null,
                isset($_POST['is_public']) ? 1 : 0,
                $data['custom_domain'] ?? null
            ]);
            
            $pageId = $this->db->getConnection()->lastInsertId();
            
            // Handle monitor associations
            $monitorIds = $this->ownedMonitorIds((array)($_POST['monitor_ids'] ?? []), (int)$userId);
            if ($monitorIds) {
                $values = array_fill(0, count($monitorIds), "(?, ?)");
                $sql = "INSERT INTO status_page_monitors (status_page_id, monitor_id) VALUES " . 
                       implode(', ', $values);
                
                $params = [];
                foreach ($monitorIds as $monitorId) {
                    $params[] = $pageId;
                    $params[] = $monitorId;
                }
                
                $this->db->query($sql, $params);
            }
            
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

        $userId = $this->auth->getCurrentUser()['id'];
    
        try {
            $this->db->getConnection()->beginTransaction();
            
            $sql = "UPDATE status_pages 
                    SET name = ?, slug = ?, description = ?, is_public = ?, custom_domain = ?
                    WHERE id = ? AND user_id = ?";

            $this->db->query($sql, [
                $data['name'],
                $data['slug'],
                $data['description'] ?? null,
                isset($_POST['is_public']) ? 1 : 0,
                $data['custom_domain'] ?? null,
                $id,
                $userId
            ]);
            
            // Only touch associations if the page belongs to this user
            $owns = $this->db->query("SELECT 1 FROM status_pages WHERE id = ? AND user_id = ?", [$id, $userId])->fetchColumn();
            if (!$owns) {
                throw new \Exception('Status page not found');
            }

            // Update monitor associations
            $sql = "DELETE FROM status_page_monitors WHERE status_page_id = ?";
            $this->db->query($sql, [$id]);
            
            $monitorIds = $this->ownedMonitorIds((array)($_POST['monitor_ids'] ?? []), (int)$userId);
            if ($monitorIds) {
                $values = array_fill(0, count($monitorIds), "(?, ?)");
                $sql = "INSERT INTO status_page_monitors (status_page_id, monitor_id) VALUES " . 
                       implode(', ', $values);
                
                $params = [];
                foreach ($monitorIds as $monitorId) {
                    $params[] = (int)$id;
                    $params[] = $monitorId;
                }
                
                $this->db->query($sql, $params);
            }
            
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
        $userId = $this->auth->getCurrentUser()['id'];
        
        // Get status page
        $sql = "SELECT * FROM status_pages WHERE id = ? AND user_id = ?";
        $page = $this->db->query($sql, [$id, $userId])->fetch();
        
        if (!$page) {
            $this->error('Status page not found', 404);
        }
        
        // Get all user's monitors
        $sql = "SELECT id, name FROM monitors WHERE user_id = ? ORDER BY name ASC";
        $monitors = $this->db->query($sql, [$userId])->fetchAll();
        
        // Get selected monitors
        $sql = "SELECT monitor_id FROM status_page_monitors WHERE status_page_id = ?";
        $selectedMonitors = $this->db->query($sql, [$id])->fetchAll(\PDO::FETCH_COLUMN);
        
        $this->view('status-pages/edit', [
            'page' => $page,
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

        $userId = $this->auth->getCurrentUser()['id'];
        
        try {
            $this->db->getConnection()->beginTransaction();
            
            // Delete monitor associations
            $sql = "DELETE spm FROM status_page_monitors spm
                    JOIN status_pages sp ON sp.id = spm.status_page_id
                    WHERE sp.id = ? AND sp.user_id = ?";
            $this->db->query($sql, [$id, $userId]);
            
            // Delete status page
            $sql = "DELETE FROM status_pages WHERE id = ? AND user_id = ?";
            $result = $this->db->query($sql, [$id, $userId]);
            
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

    /**
     * Keep only monitor IDs that belong to the user, so a page can't expose
     * another account's monitors.
     */
    private function ownedMonitorIds(array $ids, int $userId): array {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if (!$ids) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "SELECT id FROM monitors WHERE user_id = ? AND id IN ($placeholders)";
        return array_map('intval', $this->db->query($sql, array_merge([$userId], $ids))->fetchAll(\PDO::FETCH_COLUMN));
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
            "SELECT m.id, m.name, m.created_at,
                    ms.current_status, ms.status_since, ms.stats_date,
                    ms.daily_uptime_percentage AS todays_uptime
             FROM status_page_monitors spm
             JOIN monitors m ON m.id = spm.monitor_id
             LEFT JOIN monitor_status ms ON ms.monitor_id = m.id
             WHERE spm.status_page_id = ? AND m.active = 1
             ORDER BY m.name ASC",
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

        $incidents = $this->db->query(
            "SELECT m.name AS monitor_name, mi.started_at, mi.ended_at, mi.error_message, mi.duration_seconds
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
            $incident['duration_seconds'] = $incident['ended_at']
                ? (int)$incident['duration_seconds']
                : Time::secondsSince($incident['started_at']);
        }
        unset($incident);

        $upCount = 0;
        foreach ($monitors as $monitor) {
            if ($monitor['current_status']) {
                $upCount++;
            }
        }
        $allUp = $upCount === count($monitors);
        $partialOutage = !$allUp && $upCount > 0;

        $pageTitle = stripos($page['name'], 'status') !== false ? $page['name'] : $page['name'] . ' status';

        require __DIR__ . '/../Views/status-pages/public.php';
    }
}
