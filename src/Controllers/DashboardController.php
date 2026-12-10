<?php
namespace Controllers;

use Core\Database;
use Core\Time;

class DashboardController extends BaseController {
    private $db;

    public function __construct() {
        parent::__construct();
        $this->auth->requireLogin();
        $this->db = Database::getInstance();
    }

    public function index() {
        // Get monitor statistics
        $stats = $this->getMonitorStats();
        
        // Get recent incidents
        $recentIncidents = $this->getRecentIncidents();
        
        // Get uptime overview
        $uptimeOverview = $this->getUptimeOverview();

        $this->view('dashboard/index', [
            'stats' => $stats,
            'recentIncidents' => $recentIncidents,
            'uptimeOverview' => $uptimeOverview,
        ]);
    }

    private function getMonitorStats() {
        $userId = $this->auth->getCurrentUser()['id'];
        
        $sql = "SELECT 
            COUNT(m.id) as total_monitors,
            SUM(CASE WHEN ms.current_status = 1 THEN 1 ELSE 0 END) as monitors_up,
            SUM(CASE WHEN ms.current_status = 0 OR ms.current_status IS NULL THEN 1 ELSE 0 END) as monitors_down
        FROM monitors m
        LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
        WHERE m.user_id = ? AND m.active = 1";
        
        $result = $this->db->query($sql, [$userId])->fetch();
        
        return [
            'total' => $result['total_monitors'] ?? 0,
            'up' => $result['monitors_up'] ?? 0,
            'down' => $result['monitors_down'] ?? 0
        ];
    }
    
    private function getRecentIncidents() {
        $userId = $this->auth->getCurrentUser()['id'];

        $incidents = $this->db->query(
            "SELECT m.name, mi.error_message, mi.started_at, mi.ended_at, mi.duration_seconds
             FROM monitor_incidents mi
             JOIN monitors m ON m.id = mi.monitor_id
             WHERE m.user_id = ?
               AND mi.started_at >= UTC_TIMESTAMP() - INTERVAL 7 DAY
             ORDER BY mi.started_at DESC
             LIMIT 20",
            [$userId]
        )->fetchAll();

        foreach ($incidents as &$incident) {
            $incident['duration_seconds'] = $incident['ended_at']
                ? (int)$incident['duration_seconds']
                : Time::secondsSince($incident['started_at']);
        }
        unset($incident);

        return $incidents;
    }

    /**
     * Approximate rolling 24h uptime: today's percentage weighted by how much of the
     * local day has elapsed, plus yesterday's percentage for the remainder.
     */
    private function getUptimeOverview() {
        $userId = $this->auth->getCurrentUser()['id'];
        $today = Time::today();
        $yesterday = (new \DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');

        $rows = $this->db->query(
            "SELECT m.name, ms.todays_checks, ms.daily_uptime_percentage, ms.stats_date,
                    du.uptime_percentage AS yesterday_uptime
             FROM monitors m
             JOIN monitor_status ms ON ms.monitor_id = m.id
             LEFT JOIN daily_uptime du ON du.monitor_id = m.id AND du.date = ?
             WHERE m.user_id = ? AND m.active = 1
             ORDER BY m.name ASC",
            [$yesterday, $userId]
        )->fetchAll();

        $elapsed = Time::dayElapsedFraction();
        foreach ($rows as &$row) {
            $todayValid = $row['todays_checks'] > 0
                && ($row['stats_date'] === null || $row['stats_date'] === $today);
            $todayPct = $todayValid ? (float)$row['daily_uptime_percentage'] : null;
            $yPct = $row['yesterday_uptime'] !== null ? (float)$row['yesterday_uptime'] : null;

            if ($todayPct !== null && $yPct !== null) {
                $pct = $todayPct * $elapsed + $yPct * (1 - $elapsed);
            } else {
                $pct = $todayPct ?? $yPct ?? 100.0;
            }
            $row['uptime_percentage'] = round($pct, 2);
        }
        unset($row);

        return $rows;
    }
}
