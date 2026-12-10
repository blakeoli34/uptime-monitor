<?php

namespace Core;

/**
 * Session auth for a shared workspace: every signed-in user sees the same
 * monitors and status pages. Admins also manage users, alert settings and API keys.
 */
class Auth {
    private const REMEMBER_COOKIE = 'uptime_remember';
    private const REMEMBER_DAYS = 30;

    private static $instance = null;
    private $db;
    private ?array $user = null;
    private bool $loaded = false;

    private function __construct() {
        $this->db = Database::getInstance();
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
            self::initSession();
        }
        return self::$instance;
    }

    private static function initSession() {
        if (session_status() === PHP_SESSION_NONE) {
            $config = Config::get('session');
            session_set_cookie_params([
                'lifetime' => $config['lifetime'],
                'path' => '/',
                'domain' => $config['domain'],
                'secure' => filter_var($config['secure'], FILTER_VALIDATE_BOOLEAN),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }
    }

    public function login($username, $password, bool $remember = false): bool {
        $user = $this->db->query(
            "SELECT id, password FROM users WHERE username = ? OR email = ?",
            [$username, $username]
        )->fetch();

        if (!$user || !password_verify($password, $user['password'])) {
            return false;
        }

        if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
            $this->db->query("UPDATE users SET password = ? WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        $this->startSession((int)$user['id']);
        if ($remember) {
            $this->issueRememberToken((int)$user['id']);
        }
        return true;
    }

    private function startSession(int $userId): void {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $this->loaded = false;
        $this->db->query("UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?", [$userId]);
    }

    public function createUser(string $username, string $email, string $password, string $role = 'member'): int {
        $this->db->query(
            "INSERT INTO users (username, email, password, role) VALUES (?, ?, ?, ?)",
            [$username, $email, password_hash($password, PASSWORD_DEFAULT), $role === 'admin' ? 'admin' : 'member']
        );
        return (int)$this->db->getConnection()->lastInsertId();
    }

    /** Public sign-up (only when ALLOW_REGISTRATION is on). The first account is an admin. */
    public function register($username, $password, $email) {
        try {
            $count = (int)$this->db->query("SELECT COUNT(*) FROM users")->fetchColumn();
            $this->createUser($username, $email, $password, $count === 0 ? 'admin' : 'member');
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

    public function logout() {
        $this->forgetRememberToken();
        $_SESSION = [];
        session_destroy();
        $this->user = null;
        $this->loaded = true;
        return true;
    }

    public function isLoggedIn() {
        return $this->getCurrentUser() !== null;
    }

    /** The signed-in user, loaded fresh once per request (role changes and removals apply at once). */
    public function getCurrentUser() {
        if ($this->loaded) {
            return $this->user;
        }
        $this->loaded = true;
        $this->user = null;

        if (empty($_SESSION['user_id'])) {
            $this->loginFromRememberCookie();
        }
        if (!empty($_SESSION['user_id'])) {
            $row = $this->db->query(
                "SELECT id, username, email, role FROM users WHERE id = ?",
                [(int)$_SESSION['user_id']]
            )->fetch();
            if ($row) {
                $row['id'] = (int)$row['id'];
                $this->user = $row;
            } else {
                unset($_SESSION['user_id']);
            }
        }
        return $this->user;
    }

    public function isAdmin(): bool {
        return ($this->getCurrentUser()['role'] ?? null) === 'admin';
    }

    public function requireLogin() {
        if (!$this->isLoggedIn()) {
            header('Location: /login');
            exit;
        }
    }

    public function requireAdmin() {
        $this->requireLogin();
        if (!$this->isAdmin()) {
            http_response_code(403);
            $message = 'Only admins can open this page.';
            require __DIR__ . '/../Views/errors/403.php';
            exit;
        }
    }

    /* ---------- "Keep me signed in" ---------- */

    private function issueRememberToken(int $userId): void {
        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $this->db->query(
            "INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL " . self::REMEMBER_DAYS . " DAY)",
            [$userId, $selector, hash('sha256', $validator)]
        );
        $this->setRememberCookie($selector . ':' . $validator, time() + self::REMEMBER_DAYS * 86400);
    }

    private function loginFromRememberCookie(): void {
        $cookie = $_COOKIE[self::REMEMBER_COOKIE] ?? '';
        if (!is_string($cookie) || !preg_match('/^([a-f0-9]{24}):([a-f0-9]{64})$/', $cookie, $m)) {
            return;
        }
        $row = $this->db->query(
            "SELECT id, user_id, validator_hash FROM remember_tokens WHERE selector = ? AND expires_at > UTC_TIMESTAMP()",
            [$m[1]]
        )->fetch();
        if (!$row || !hash_equals($row['validator_hash'], hash('sha256', $m[2]))) {
            $this->setRememberCookie('', time() - 3600);
            return;
        }
        // Rotate the token on every use.
        $this->db->query("DELETE FROM remember_tokens WHERE id = ?", [$row['id']]);
        $this->startSession((int)$row['user_id']);
        $this->issueRememberToken((int)$row['user_id']);
    }

    private function forgetRememberToken(): void {
        $cookie = $_COOKIE[self::REMEMBER_COOKIE] ?? '';
        if (is_string($cookie) && preg_match('/^([a-f0-9]{24}):/', $cookie, $m)) {
            $this->db->query("DELETE FROM remember_tokens WHERE selector = ?", [$m[1]]);
        }
        $this->setRememberCookie('', time() - 3600);
    }

    /** Sign a user out everywhere (password change, removal). */
    public function revokeRememberTokens(int $userId): void {
        $this->db->query("DELETE FROM remember_tokens WHERE user_id = ?", [$userId]);
    }

    private function setRememberCookie(string $value, int $expires): void {
        $config = Config::get('session');
        setcookie(self::REMEMBER_COOKIE, $value, [
            'expires' => $expires,
            'path' => '/',
            'domain' => $config['domain'],
            'secure' => filter_var($config['secure'], FILTER_VALIDATE_BOOLEAN),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
