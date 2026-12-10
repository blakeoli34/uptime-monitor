<?php
namespace Controllers;

use Core\Auth;
use Core\Config;

class BaseController {
    protected $auth;
    protected $config;

    public function __construct() {
        $this->auth = Auth::getInstance();
        $this->config = Config::get();
    }

    protected function view($name, $data = []) {
        // Add some default data
        $data['auth'] = $this->auth;
        $data['config'] = $this->config;
        $data['currentUser'] = $this->auth->getCurrentUser();
        $data['currentPath'] = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        if ($data['currentUser'] && !isset($data['navSummary'])) {
            $data['navSummary'] = $this->navSummary();
        }
        
        // Extract data to make variables available in view
        extract($data);
        
        // Include header
        require __DIR__ . '/../Views/layout/header.php';
        
        // Include the view file
        require __DIR__ . '/../Views/' . $name . '.php';
        
        // Include footer
        require __DIR__ . '/../Views/layout/footer.php';
    }

    /** Small summary for the sidebar health card. */
    protected function navSummary(): array {
        $row = \Core\Database::getInstance()->query(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN ms.current_status = 0 THEN 1 ELSE 0 END) AS down
             FROM monitors m
             LEFT JOIN monitor_status ms ON ms.monitor_id = m.id
             WHERE m.active = 1"
        )->fetch();
        return ['total' => (int)($row['total'] ?? 0), 'down' => (int)($row['down'] ?? 0)];
    }

    protected function flash(string $type, string $message, array $errors = []): void {
        $_SESSION['flash'] = ['type' => $type, 'message' => $message] + ($errors ? ['errors' => $errors] : []);
    }

    /** Stop a POST without a valid CSRF token. */
    protected function requireCsrf(string $back): void {
        if (!\Core\CSRF::validateToken($_POST['csrf_token'] ?? '')) {
            $this->flash('danger', 'Your session expired. Please try again.');
            $this->redirect($back);
        }
    }

    protected function json($data, $status = 200) {
        http_response_code($status);
        header('Content-Type: application/json');
        echo json_encode($data);
    }

    protected function redirect($path) {
        header('Location: ' . $path);
        exit;
    }

    protected function error($message, $code = 400) {
        http_response_code($code);
        $this->view('errors/error', ['message' => $message]);
        exit;
    }
}