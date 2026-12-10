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
        $stats = $this->getMonitorStats();
        $recentIncidents = $this->getRecentIncidents();
        $uptimeOverview = $this->getUptimeOverview();

        // Worst first, so problems are at the top.
        usort($uptimeOverview, fn($a, $b) => $a['uptime_percentage'] <=> $b['uptime_percentage']);
        $avgUptime = $uptimeOverview
            ? array_sum(array_column($uptimeOverview, 'uptime_percentage')) / count($uptimeOverview)
            : 100.0;

        $downMonitors = $this->db->query(
            "SELECT m.id, m.name, ms.status_since, ms.last_error_message
             FROM monitors m
             JOIN monitor_status ms ON ms.monitor_id = m.id
             WHERE m.user_id = ? AND m.active = 1 AND ms.current_status = 0
             ORDER BY ms.status_since ASC",
            [$this->auth->getCurrentUser()['id']]
        )->fetchAll();

        $hour = (int)(new \DateTimeImmutable('now', Time::tz()))->format('G');
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');

        $this->view('dashboard/index', [
            'pageTitle' => 'Dashboard',
            'stats' => $stats,
            'recentIncidents' => $recentIncidents,
            'uptimeOverview' => $uptimeOverview,
            'avgUptime' => $avgUptime,
            'downMonitors' => $downMonitors,
            'greeting' => $greeting,
        ]);
    }

    private function getMonitorStats() {
        $userId = $this->auth->getCurrentUser()['id'];
        
        $sql = "SELECT 
            COUNT(m.id) as total_monitors,
            SUM(CASE WHEN ms.current_status = 1 THEN 1 ELSE 0 END) as monitors_up,
            SUM(CASE WHEN ms.current_status = 0 THEN 1 ELSE 0 END) as monitors_down
        FROM monitors m
        LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
        WHERE m.user_id = ? AND m.active = 1";
        
        $result = $this->db->query($sql, [$userId])->fetch();
        
        return [
            'total' => (int)($result['total_monitors'] ?? 0),
            'up' => (int)($result['monitors_up'] ?? 0),
            'down' => (int)($result['monitors_down'] ?? 0)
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
            "SELECT m.id, m.name, m.created_at, ms.current_status, ms.todays_checks, ms.daily_uptime_percentage, ms.stats_date,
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

        $this->attachTimelines($rows, $userId);
        return $rows;
    }

    /**
     * Downtime over the last 24 hours as positions (0-100, left = 24h ago) for the
     * ribbon on the dashboard. Uses confirmed incidents, so sub-threshold blips that
     * never became an outage don't show up as red.
     */
    private function attachTimelines(array &$rows, int $userId): void {
        $now = time();
        $windowStart = $now - 86400;
        $pos = fn(int $ts) => max(0.0, min(100.0, ($ts - $windowStart) / 864));

        $incidents = $this->db->query(
            "SELECT i.monitor_id, i.started_at, i.ended_at
             FROM monitor_incidents i
             JOIN monitors m ON m.id = i.monitor_id
             WHERE m.user_id = ? AND m.active = 1
               AND (i.ended_at IS NULL OR i.ended_at > UTC_TIMESTAMP() - INTERVAL 24 HOUR)
               AND i.started_at < UTC_TIMESTAMP()
             ORDER BY i.started_at ASC",
            [$userId]
        )->fetchAll();

        $byMonitor = [];
        foreach ($incidents as $incident) {
            $start = Time::fromDb($incident['started_at'])->getTimestamp();
            $end = $incident['ended_at'] ? Time::fromDb($incident['ended_at'])->getTimestamp() : $now;
            $byMonitor[$incident['monitor_id']][] = [
                'from' => $pos($start),
                'to' => $pos($end),
                'seconds' => min($end, $now) - max($start, $windowStart),
                'label' => Time::format($incident['started_at'], 'g:ia') . '–'
                    . ($incident['ended_at'] ? Time::format($incident['ended_at'], 'g:ia') : 'now'),
                'open' => $incident['ended_at'] === null,
            ];
        }

        foreach ($rows as &$row) {
            $created = Time::fromDb($row['created_at']);
            $row['timeline'] = [
                'before' => $created ? $pos($created->getTimestamp()) : 0.0,
                'down' => $byMonitor[$row['id']] ?? [],
            ];
        }
        unset($row);
    }
}
