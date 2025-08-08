<?php
require_once __DIR__ . '/src/Core/Config.php';
require_once __DIR__ . '/src/Core/Database.php';

// Initialize database connection
$db = \Core\Database::getInstance();

// Populate incidents data using a simpler approach
// First, get all monitor logs ordered by monitor_id and checked_at
$monitorLogs = $db->query('
    SELECT 
        monitor_id,
        status,
        checked_at,
        error_message
    FROM monitor_logs
    ORDER BY monitor_id, checked_at
')->fetchAll();

// Process logs to identify incidents
$incidents = [];
$openIncident = null;

// Group by monitor_id
$monitorGroups = [];
foreach ($monitorLogs as $log) {
    if (!isset($monitorGroups[$log['monitor_id']])) {
        $monitorGroups[$log['monitor_id']] = [];
    }
    $monitorGroups[$log['monitor_id']][] = $log;
}

// Process each monitor's logs
foreach ($monitorGroups as $monitorId => $logs) {
    $openIncident = null;
    
    foreach ($logs as $log) {
        // If status is DOWN (0) and no open incident
        if ($log['status'] == 0 && $openIncident === null) {
            // Start a new incident
            $openIncident = [
                'monitor_id' => $log['monitor_id'],
                'started_at' => $log['checked_at'],
                'error_message' => $log['error_message'],
                'ended_at' => null
            ];
        } 
        // If status is UP (1) and there's an open incident
        else if ($log['status'] == 1 && $openIncident !== null) {
            // Close the incident
            $openIncident['ended_at'] = $log['checked_at'];
            $openIncident['duration_seconds'] = strtotime($log['checked_at']) - strtotime($openIncident['started_at']);
            $incidents[] = $openIncident;
            $openIncident = null;
        }
    }
    
    // Handle still-open incident
    if ($openIncident !== null) {
        $openIncident['duration_seconds'] = time() - strtotime($openIncident['started_at']);
        $incidents[] = $openIncident;
    }
}

// Insert incidents into the database
foreach ($incidents as $incident) {
    $db->query('
        INSERT INTO monitor_incidents 
        (monitor_id, started_at, ended_at, error_message, duration_seconds)
        VALUES (?, ?, ?, ?, ?)
    ', [
        $incident['monitor_id'],
        $incident['started_at'],
        $incident['ended_at'],
        $incident['error_message'],
        $incident['duration_seconds']
    ]);
}