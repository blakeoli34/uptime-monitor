<?php
namespace Controllers;

class ApiController extends BaseController {
    private $db;
    
    public function __construct() {
        parent::__construct();
        $this->db = \Core\Database::getInstance();
    }
    
    public function getMonitorStatuses() {
        // Optional API key authentication
        if (!$this->validateApiKey()) {
            $this->json(['error' => 'Invalid API key'], 401);
            return;
        }
        
        // Get all monitor statuses
        $sql = "SELECT 
                    m.id, m.name, m.url, m.type,
                    ms.current_status, ms.last_check_time, 
                    ms.last_response_time, ms.daily_uptime_percentage,
                    ms.last_error_message
                FROM monitors m
                LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
                WHERE m.active = 1
                ORDER BY m.name ASC";
        
        $monitors = $this->db->query($sql)->fetchAll();
        foreach ($monitors as &$monitor) {
            $monitor['last_check_time'] = \Core\Time::iso($monitor['last_check_time']);
        }
        unset($monitor);
        
        $this->json(['monitors' => $monitors]);
    }
    
    public function getStatus() {
        // API key validation
        if (!$this->validateApiKey()) {
            $this->json(['error' => 'Invalid API key'], 401);
            return;
        }
        
        // Get status page ID if provided
        $statusPageId = isset($_GET['status_page']) ? (int)$_GET['status_page'] : null;
        $statusPageSlug = isset($_GET['slug']) ? $_GET['slug'] : null;
        
        // Prepare SQL based on whether we're filtering by status page
        if ($statusPageId) {
            $sql = "SELECT 
                      m.id, m.name, ms.current_status
                    FROM monitors m
                    JOIN status_page_monitors spm ON m.id = spm.monitor_id
                    LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
                    WHERE spm.status_page_id = ? AND m.active = 1
                    ORDER BY m.name ASC";
            $params = [$statusPageId];
        } elseif ($statusPageSlug) {
            $sql = "SELECT 
                      m.id, m.name, ms.current_status
                    FROM monitors m
                    JOIN status_page_monitors spm ON m.id = spm.monitor_id
                    JOIN status_pages sp ON spm.status_page_id = sp.id
                    LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
                    WHERE sp.slug = ? AND m.active = 1
                    ORDER BY m.name ASC";
            $params = [$statusPageSlug];
        } else {
            $sql = "SELECT 
                      m.id, m.name, ms.current_status
                    FROM monitors m
                    LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
                    WHERE m.active = 1
                    ORDER BY m.name ASC";
            $params = [];
        }
        
        $monitors = $this->db->query($sql, $params)->fetchAll();
        
        // Count monitors and how many are down
        $totalMonitors = count($monitors);
        $downMonitors = 0;
        $downMonitorNames = [];
        
        foreach ($monitors as $monitor) {
            if (!$monitor['current_status']) {
                $downMonitors++;
                $downMonitorNames[] = $monitor['name'];
            }
        }
        
        // Format the response
        $response = [
            'status' => $downMonitors === 0 ? 'all_up' : 'degraded',
            'total_monitors' => $totalMonitors,
            'down_monitors' => $downMonitors
        ];
        
        // Include names of down monitors if there are any
        if ($downMonitors > 0) {
            $response['down_monitor_names'] = $downMonitorNames;
        }
        
        $this->json($response);
    }
    
    /** Accepts a key from Settings → API keys, or the legacy API_KEY in .env. */
    private function validateApiKey() {
        $apiKey = $_SERVER['HTTP_X_API_KEY'] ?? $_GET['api_key'] ?? '';
        if (!is_string($apiKey) || $apiKey === '') {
            return false;
        }

        $row = $this->db->query(
            "SELECT id FROM api_keys WHERE key_hash = ?",
            [hash('sha256', $apiKey)]
        )->fetch();
        if ($row) {
            $this->db->query(
                "UPDATE api_keys SET last_used_at = UTC_TIMESTAMP()
                 WHERE id = ? AND (last_used_at IS NULL OR last_used_at < UTC_TIMESTAMP() - INTERVAL 1 MINUTE)",
                [$row['id']]
            );
            return true;
        }

        // An unset key must never match an empty one.
        $legacy = (string)\Core\Config::get('api.key');
        return $legacy !== '' && hash_equals($legacy, $apiKey);
    }
}
