<?php

error_reporting(E_ALL);
ini_set('display_errors', 0);

$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

// PHP's built-in dev server: let it serve real files (css, js, images) directly.
if (PHP_SAPI === 'cli-server' && $requestUri !== '/' && is_file(__DIR__ . $requestUri)) {
    return false;
}

// Handle static image files
if (strpos($requestUri, '/images/') === 0) {
    $imagePath = __DIR__ . '/../src' . $requestUri;

    // If file exists, serve it with appropriate headers
    if (file_exists($imagePath)) {
        $extension = pathinfo($imagePath, PATHINFO_EXTENSION);
        $contentType = 'application/octet-stream'; // Default

        // Set appropriate content type based on file extension
        switch(strtolower($extension)) {
            case 'png':
                $contentType = 'image/png';
                break;
            case 'jpg':
            case 'jpeg':
                $contentType = 'image/jpeg';
                break;
            case 'svg':
                $contentType = 'image/svg+xml';
                break;
            case 'ico':
                $contentType = 'image/x-icon';
                break;
            case 'webmanifest':
                $contentType = 'application/manifest+json';
                header('Content-Disposition: inline');
                break;
        }

        // Cache control
        $expires = 60*60*24*30; // 30 days
        header("Pragma: public");
        header("Cache-Control: max-age=".$expires);
        header('Expires: ' . gmdate('D, d M Y H:i:s', time()+$expires) . ' GMT');
        header('Content-Type: ' . $contentType);
        header('Content-Length: ' . filesize($imagePath));
        readfile($imagePath);
        exit;
    }

    // If file doesn't exist, return 404
    header($_SERVER["SERVER_PROTOCOL"] . " 404 Not Found");
    echo "404 Not Found";
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/Core/helpers.php';

use Core\Router;
use Core\Auth;
use Core\Logger;
use Core\Config;

if (Config::get('app.debug')) {
    ini_set('display_errors', 1);
}
// PHP's own clock (date(), footer year, etc.) follows the app timezone. Database
// timestamps are always UTC and are converted through Core\Time.
date_default_timezone_set(Config::get('app.timezone') ?: 'America/Detroit');

session_start();
// Error handling
set_error_handler(function($errno, $errstr, $errfile, $errline) {
    $logger = Logger::getInstance();
    $logger->error("PHP Error: {$errstr}", [
        'errno' => $errno,
        'file' => $errfile,
        'line' => $errline
    ]);
    return false;
});

// Exception handling
set_exception_handler(function($exception) {
    $logger = Logger::getInstance();
    $logger->critical("Uncaught Exception: {$exception->getMessage()}", [
        'file' => $exception->getFile(),
        'line' => $exception->getLine(),
        'trace' => $exception->getTraceAsString()
    ]);
});

// Initialize router
$router = new Router();

// API Route
$router->add('GET', '/uptime-api/monitor-statuses', 'ApiController@getMonitorStatuses');
$router->add('GET', '/uptime-api/status', 'ApiController@getStatus');

// Auth routes
$router->add('GET', '/login', 'AuthController@showLogin');
$router->add('POST', '/login', 'AuthController@login');
$router->add('GET', '/register', 'AuthController@showRegister');
$router->add('POST', '/register', 'AuthController@register');
$router->add('POST', '/logout', 'AuthController@logout');

// Dashboard routes
$router->add('GET', '/', 'DashboardController@index');

// Monitor routes
$router->add('GET', '/monitors', 'MonitorController@index');
$router->add('GET', '/monitors/add', 'MonitorController@create');
$router->add('POST', '/monitors/add', 'MonitorController@store');
$router->add('GET', '/monitors/{id}', 'MonitorController@show');
$router->add('GET', '/monitors/{id}/edit', 'MonitorController@edit');
$router->add('POST', '/monitors/{id}/edit', 'MonitorController@update');
$router->add('POST', '/monitors/{id}/delete', 'MonitorController@delete');
$router->add('POST', '/monitors/{id}/toggle', 'MonitorController@toggle');
$router->add('POST', '/monitors/{id}/check', 'MonitorController@check');

// Maintenance windows and notices
$router->add('POST', '/monitors/{id}/maintenance', 'MaintenanceController@store');
$router->add('POST', '/maintenance/{id}/end', 'MaintenanceController@end');
$router->add('POST', '/maintenance/{id}/delete', 'MaintenanceController@delete');
$router->add('POST', '/monitors/{id}/notices', 'NoticeController@store');
$router->add('POST', '/notices/{id}/edit', 'NoticeController@update');
$router->add('POST', '/notices/{id}/resolve', 'NoticeController@resolve');
$router->add('POST', '/notices/{id}/delete', 'NoticeController@delete');

// Settings (admin) and account
$router->add('GET', '/settings', 'SettingsController@index');
$router->add('GET', '/settings/alerts', 'SettingsController@alerts');
$router->add('POST', '/settings/alerts', 'SettingsController@saveAlerts');
$router->add('GET', '/settings/channels/add', 'SettingsController@createChannel');
$router->add('POST', '/settings/channels/add', 'SettingsController@storeChannel');
$router->add('GET', '/settings/channels/{id}/edit', 'SettingsController@editChannel');
$router->add('POST', '/settings/channels/{id}/edit', 'SettingsController@updateChannel');
$router->add('POST', '/settings/channels/{id}/delete', 'SettingsController@deleteChannel');
$router->add('POST', '/settings/channels/{id}/test', 'SettingsController@testChannel');
$router->add('GET', '/settings/email', 'SettingsController@email');
$router->add('POST', '/settings/email', 'SettingsController@saveEmail');
$router->add('POST', '/settings/email/test', 'SettingsController@testEmail');
$router->add('GET', '/settings/users', 'UserController@index');
$router->add('POST', '/settings/users/add', 'UserController@store');
$router->add('POST', '/settings/users/{id}/edit', 'UserController@update');
$router->add('POST', '/settings/users/{id}/delete', 'UserController@delete');
$router->add('GET', '/settings/api-keys', 'ApiKeyController@index');
$router->add('POST', '/settings/api-keys/add', 'ApiKeyController@store');
$router->add('POST', '/settings/api-keys/{id}/delete', 'ApiKeyController@delete');
$router->add('GET', '/account', 'UserController@account');
$router->add('POST', '/account', 'UserController@saveAccount');

// Status page routes
$router->add('GET', '/status-pages', 'StatusPageController@index');
$router->add('GET', '/status-pages/add', 'StatusPageController@create');
$router->add('POST', '/status-pages/add', 'StatusPageController@store');
$router->add('GET', '/status-pages/{id}/edit', 'StatusPageController@edit');
$router->add('POST', '/status-pages/{id}/edit', 'StatusPageController@update');
$router->add('POST', '/status-pages/{id}/delete', 'StatusPageController@delete');
$router->add('GET', '/status/{slug}', 'StatusPageController@show');
$router->add('GET', '/status/{slug}/monitors/{id}', 'StatusPageController@monitor');

// Handle the request
$router->handle($_SERVER['REQUEST_METHOD'], parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));