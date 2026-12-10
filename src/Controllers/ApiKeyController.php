<?php
namespace Controllers;

use Core\Database;

/** Admin management of API keys for the read-only /uptime-api endpoints. */
class ApiKeyController extends BaseController {
    private $db;

    public function __construct() {
        parent::__construct();
        $this->auth->requireAdmin();
        $this->db = Database::getInstance();
    }

    public function index() {
        $keys = $this->db->query(
            "SELECT k.id, k.key_prefix, k.description, k.created_at, k.last_used_at, u.username
             FROM api_keys k LEFT JOIN users u ON u.id = k.user_id
             ORDER BY k.created_at DESC"
        )->fetchAll();

        $newKey = $_SESSION['new_api_key'] ?? null;
        unset($_SESSION['new_api_key']);

        $this->view('settings/api-keys', [
            'pageTitle' => 'API keys',
            'settingsTab' => 'api-keys',
            'keys' => $keys,
            'newKey' => $newKey,
            'legacyKey' => (string)\Core\Config::get('api.key') !== '',
        ]);
    }

    public function store() {
        $this->requireCsrf('/settings/api-keys');
        $description = trim((string)($_POST['description'] ?? ''));
        if ($description === '' || mb_strlen($description) > 255) {
            $this->flash('danger', 'Name the key after what will use it, e.g. “Homepage widget”.');
            $this->redirect('/settings/api-keys');
        }
        $key = 'upt_' . bin2hex(random_bytes(24));
        $this->db->query(
            "INSERT INTO api_keys (user_id, key_hash, key_prefix, description) VALUES (?, ?, ?, ?)",
            [$this->auth->getCurrentUser()['id'], hash('sha256', $key), substr($key, 0, 12), $description]
        );
        // Shown once on the next page load, never stored in plain text.
        $_SESSION['new_api_key'] = ['key' => $key, 'description' => $description];
        $this->redirect('/settings/api-keys');
    }

    public function delete($id) {
        $this->requireCsrf('/settings/api-keys');
        $this->db->query("DELETE FROM api_keys WHERE id = ?", [(int)$id]);
        $this->flash('success', 'Key revoked. Anything using it stops working right away.');
        $this->redirect('/settings/api-keys');
    }
}
