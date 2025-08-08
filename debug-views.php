<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/src/Core/Config.php';
require_once __DIR__ . '/src/Core/Database.php';
require_once __DIR__ . '/src/Controllers/StatusPageController.php';

// Initialize config and database
\Core\Config::load();
$db = \Core\Database::getInstance();
$controller = new \Controllers\StatusPageController();

// Get a specific status page
$pageSlug = 'jointly-status'; // Change this to an actual status page slug

echo "=== Status Page Data ===\n";
$sql = "SELECT * FROM status_pages WHERE slug = ?";
$page = $db->query($sql, [$pageSlug])->fetch();
print_r($page);

if (!$page) {
    echo "Status page not found!\n";
    exit;
}

echo "\n=== Monitor Data for Status Page ===\n";
$sql = "SELECT m.*, 
        ms.current_status, ms.status_since, ms.last_check_time
        FROM monitors m
        JOIN status_page_monitors spm ON spm.monitor_id = m.id
        LEFT JOIN monitor_status ms ON m.id = ms.monitor_id
        WHERE spm.status_page_id = ?";
$monitors = $db->query($sql, [$page['id']])->fetchAll();

foreach ($monitors as $monitor) {
    echo "Monitor: {$monitor['name']} (ID: {$monitor['id']})\n";
    echo "  Status: " . ($monitor['current_status'] ? 'UP' : 'DOWN') . "\n";
    echo "  Status Since: {$monitor['status_since']}\n";
    
    // Simulate how the view would format the uptime
    $formattedUptime = $controller->formatUptime($monitor['status_since']);
    echo "  Formatted Uptime: $formattedUptime\n";
    
    // Test direct timestamp formatting
    $now = new \DateTime('now', new \DateTimeZone('UTC'));
    $statusTime = new \DateTime($monitor['status_since'], new \DateTimeZone('UTC'));
    $seconds = $now->getTimestamp() - $statusTime->getTimestamp();
    echo "  Direct Seconds Calculation: $seconds seconds\n";
    echo "  Direct Formatting: " . $controller->formatUptime($seconds) . "\n\n";
}