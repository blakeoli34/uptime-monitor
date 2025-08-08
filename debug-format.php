<?php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/src/Core/Config.php';
require_once __DIR__ . '/src/Controllers/StatusPageController.php';

// Initialize config
\Core\Config::load();

// Instantiate the controller
$controller = new \Controllers\StatusPageController();

// Test different timestamp formats
$testCases = [
    'Now minus 5 minutes' => date('Y-m-d H:i:s', time() - 300),
    'Now minus 2 hours' => date('Y-m-d H:i:s', time() - 7200),
    'Now minus 2 days' => date('Y-m-d H:i:s', time() - 172800),
    'Now minus 30 days' => date('Y-m-d H:i:s', time() - 2592000),
    'Seconds value 300' => 300,
    'Seconds value 7200' => 7200,
    'Seconds value 172800' => 172800,
];

echo "=== formatUptime Test Cases ===\n";
foreach ($testCases as $description => $input) {
    echo "$description: " . $controller->formatUptime($input) . "\n";
}