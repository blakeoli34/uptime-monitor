<?php
namespace Controllers;

use Core\Database;

class MonitorController extends BaseController {
    private $db;

    public function __construct() {
        parent::__construct();
        $this->auth->requireLogin();
        $this->db = Database::getInstance();
    }

    public function index() {
        $userId = $this->auth->getCurrentUser()['id'];

        $monitors = $this->db->query(
            "SELECT m.*,
                    ms.current_status, ms.status_since, ms.stats_date,
                    ms.last_response_time,
                    ms.last_check_time AS last_checked,
                    ms.last_error_message AS latest_error,
                    ms.daily_uptime_percentage AS todays_uptime
             FROM monitors m
             LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
             WHERE m.user_id = ?
             ORDER BY (ms.current_status = 0) DESC, m.name ASC",
            [$userId]
        )->fetchAll();

        // Last 30 local days for every monitor, in one query.
        $today = \Core\Time::today();
        $todayDt = new \DateTimeImmutable($today);
        $dates = [];
        for ($i = 29; $i >= 0; $i--) {
            $dates[] = $todayDt->modify("-{$i} days")->format('Y-m-d');
        }
        $history = [];
        $rows = $this->db->query(
            "SELECT du.monitor_id, du.date, du.uptime_percentage
             FROM daily_uptime du
             JOIN monitors m ON m.id = du.monitor_id
             WHERE m.user_id = ? AND du.date >= ?",
            [$userId, $dates[0]]
        );
        foreach ($rows as $row) {
            $history[$row['monitor_id']][$row['date']] = (float)$row['uptime_percentage'];
        }

        foreach ($monitors as &$monitor) {
            $created = \Core\Time::localDate($monitor['created_at']);
            $todayValid = $monitor['todays_uptime'] !== null
                && ($monitor['stats_date'] === null || $monitor['stats_date'] === $today);
            $series = [];
            $sum = 0.0;
            $n = 0;
            foreach ($dates as $date) {
                if ($created && $date < $created) {
                    $series[] = ['date' => $date, 'uptime' => null, 'state' => 'before'];
                    continue;
                }
                $pct = $date === $today
                    ? ($todayValid ? (float)$monitor['todays_uptime'] : null)
                    : ($history[$monitor['id']][$date] ?? null);
                $series[] = ['date' => $date, 'uptime' => $pct, 'state' => $pct === null ? 'nodata' : 'ok'];
                if ($pct !== null) {
                    $sum += $pct;
                    $n++;
                }
            }
            $monitor['history'] = $series;
            $monitor['uptime_30d'] = $n ? $sum / $n : null;
        }
        unset($monitor);

        $this->view('monitors/list', ['monitors' => $monitors, 'pageTitle' => 'Monitors']);
    }

    /** Optional expected HTTP status (100-599) from the form, or null. */
    private function expectedStatus(): ?int {
        if (($_POST['type'] ?? '') !== 'http') {
            return null;
        }
        $code = filter_var($_POST['expected_status_code'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 100, 'max_range' => 599]]);
        return $code === false ? null : $code;
    }

    /** Clamp the check interval to the supported options. */
    private function interval($value): int {
        $value = (int)$value;
        return in_array($value, [60, 120, 300, 600], true) ? $value : 300;
    }

    public function create() {
        $this->view('monitors/edit', [
            'monitor' => null,
            'isNew' => true,
            'pageTitle' => 'Add monitor'
        ]);
    }

    public function store() {
        if (!\Core\CSRF::validateToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Invalid security token'];
            $this->redirect('/monitors/add');
            return;
        }
    
        $validator = new \Core\Validator();
        $rules = [
            'name' => ['required', 'min:1', 'max:255'],
            'type' => ['required'],
            'interval_seconds' => ['required', 'numeric'],
            'webhook_url' => ['url', 'max:255']
        ];

        if ($_POST['type'] === 'http') {
            $rules['url'] = ['required', 'url', 'max:255'];
        } else {
            $rules['url'] = ['required', 'max:255'];
            $rules['port'] = ['required', 'port'];
        }
    
        if (!$validator->validate($_POST, $rules)) {
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Validation failed',
                'errors' => $validator->getErrors()
            ];
            $this->redirect('/monitors/add');
            return;
        }
    
        $data = $validator->sanitize($_POST, [
            'name' => 'string',
            'url' => 'url',
            'type' => 'string',
            'webhook_url' => 'url',
            'interval_seconds' => 'int',
            'port' => 'int'
        ]);
    
        try {
            $sql = "INSERT INTO monitors (user_id, name, url, type, interval_seconds, port, webhook_url, expected_status_code) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            
            $this->db->query($sql, [
                $this->auth->getCurrentUser()['id'],
                $data['name'],
                $data['url'],
                $data['type'],
                $this->interval($data['interval_seconds']),
                $data['type'] === 'tcp' ? ($data['port'] ?? null) : null,
                ($data['webhook_url'] ?? '') !== '' ? $data['webhook_url'] : null,
                $this->expectedStatus()
            ]);
    
            $monitorId = $this->db->getConnection()->lastInsertId();
            $this->startMonitor($monitorId);
    
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Monitor created successfully'];
            $this->redirect('/monitors');
            
        } catch (\Exception $e) {
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Failed to create monitor: ' . $e->getMessage()
            ];
            $this->redirect('/monitors/add');
        }
    }
    
    public function update($id) {
        if (!\Core\CSRF::validateToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Invalid security token'];
            $this->redirect("/monitors/$id/edit");
            return;
        }
    
        $validator = new \Core\Validator();
        $rules = [
            'name' => ['required', 'min:1', 'max:255'],
            'type' => ['required'],
            'interval_seconds' => ['required', 'numeric'],
            'webhook_url' => ['url', 'max:255']
        ];

        if ($_POST['type'] === 'http') {
            $rules['url'] = ['required', 'url', 'max:255'];
        } else {
            $rules['url'] = ['required', 'max:255'];
            $rules['port'] = ['required', 'port'];
        }
    
        if (!$validator->validate($_POST, $rules)) {
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Validation failed',
                'errors' => $validator->getErrors()
            ];
            $this->redirect("/monitors/$id/edit");
            return;
        }
    
        $data = $validator->sanitize($_POST, [
            'name' => 'string',
            'url' => 'url',
            'type' => 'string',
            'webhook_url' => 'url',
            'interval_seconds' => 'int',
            'port' => 'int'
        ]);
    
        try {
            $sql = "UPDATE monitors 
                    SET name = ?, url = ?, type = ?, interval_seconds = ?, 
                        port = ?, webhook_url = ?, expected_status_code = ?
                    WHERE id = ? AND user_id = ?";
            
            $this->db->query($sql, [
                $data['name'],
                $data['url'],
                $data['type'],
                $this->interval($data['interval_seconds']),
                $data['type'] === 'tcp' ? ($data['port'] ?? null) : null,
                ($data['webhook_url'] ?? '') !== '' ? $data['webhook_url'] : null,
                $this->expectedStatus(),
                $id,
                $this->auth->getCurrentUser()['id']
            ]);
    
            $this->restartMonitor($id);
    
            $_SESSION['flash'] = ['type' => 'success', 'message' => 'Monitor updated successfully'];
            $this->redirect('/monitors');
            
        } catch (\Exception $e) {
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Failed to update monitor: ' . $e->getMessage()
            ];
            $this->redirect("/monitors/$id/edit");
        }
    }

    public function edit($id) {
        $userId = $this->auth->getCurrentUser()['id'];
        
        $sql = "SELECT * FROM monitors WHERE id = ? AND user_id = ?";
        $monitor = $this->db->query($sql, [$id, $userId])->fetch();
        
        if (!$monitor) {
            $this->error('Monitor not found', 404);
        }
        
        $this->view('monitors/edit', [
            'monitor' => $monitor,
            'isNew' => false,
            'pageTitle' => 'Edit ' . $monitor['name']
        ]);
    }

    public function delete($id) {
        if (!\Core\CSRF::validateToken($_POST['csrf_token'] ?? '')) {
            $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Invalid security token'];
            $this->redirect('/monitors');
            return;
        }

        $userId = $this->auth->getCurrentUser()['id'];
        
        try {
            // Stop the monitor first
            $this->stopMonitor($id);
            
            // Delete the monitor
            $sql = "DELETE FROM monitors WHERE id = ? AND user_id = ?";
            $result = $this->db->query($sql, [$id, $userId]);
            
            if ($result->rowCount() > 0) {
                $_SESSION['flash'] = [
                    'type' => 'success',
                    'message' => 'Monitor deleted successfully.'
                ];
            } else {
                $_SESSION['flash'] = [
                    'type' => 'danger',
                    'message' => 'Monitor not found.'
                ];
            }
        } catch (\Exception $e) {
            $_SESSION['flash'] = [
                'type' => 'danger',
                'message' => 'Failed to delete monitor: ' . $e->getMessage()
            ];
        }
        
        $this->redirect('/monitors');
    }

    /** Call the local Node monitor service. */
    private function callMonitorService(string $action, $id) {
        $logger = \Core\Logger::getInstance();
        $port = (int)(\Core\Config::get('monitor.port') ?: 3000);

        $ch = curl_init("http://127.0.0.1:{$port}/api/monitors/{$action}");
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['monitorId' => (int)$id]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 5,
        ]);
        $result = curl_exec($ch);
        $error = curl_error($ch);

        if ($error) {
            $logger->error("Failed to {$action} monitor {$id}: " . $error);
            return false;
        }
        return $result;
    }

    private function startMonitor($id) {
        return $this->callMonitorService('start', $id);
    }

    private function stopMonitor($id) {
        return $this->callMonitorService('stop', $id);
    }

    // The service reloads the monitor and replaces its schedule on start.
    private function restartMonitor($id) {
        return $this->startMonitor($id);
    }
}
