<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/src/Core/Config.php';
require_once __DIR__ . '/src/Core/Database.php';
require_once __DIR__ . '/src/Controllers/StatusPageController.php';

// Initialize config and database
\Core\Config::load();
$db = \Core\Database::getInstance();
$controller = new \Controllers\StatusPageController();

echo "=== Incident Duration Test ===\n";
$incidents = $db->query("
    SELECT * FROM monitor_incidents 
    ORDER BY started_at DESC 
    LIMIT 50")->fetchAll();

foreach ($incidents as $incident) {
    echo "Incident ID: {$incident['id']}\n";
    echo "  Raw duration_seconds: " . var_export($incident['duration_seconds'], true) . " (type: " . gettype($incident['duration_seconds']) . ")\n";
    echo "  formatUptime output: " . $controller->formatUptime($incident['duration_seconds']) . "\n\n";
}