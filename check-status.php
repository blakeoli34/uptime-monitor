<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/src/Core/Config.php';
require_once __DIR__ . '/src/Core/Database.php';

// Initialize config and database
\Core\Config::load();
$db = \Core\Database::getInstance();

// Get a specific monitor ID for detailed analysis
$monitorId = 1; // Change this to a monitor ID that's showing "just now"

echo "=== Monitor Status Data ===\n";
$status = $db->query("SELECT * FROM monitor_status WHERE monitor_id = ?", [$monitorId])->fetch();
print_r($status);

echo "\n=== Monitor Basic Info ===\n";
$monitor = $db->query("SELECT * FROM monitors WHERE id = ?", [$monitorId])->fetch();
print_r($monitor);

echo "\n=== Latest Incidents ===\n";
$incidents = $db->query("
    SELECT * FROM monitor_incidents 
    WHERE monitor_id = ? 
    ORDER BY started_at DESC 
    LIMIT 5", [$monitorId])->fetchAll();
print_r($incidents);