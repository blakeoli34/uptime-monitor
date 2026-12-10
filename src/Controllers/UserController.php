<?php
namespace Controllers;

use Core\Database;

/** Admin user management, plus each user's own account page. */
class UserController extends BaseController {
    private $db;

    public function __construct() {
        parent::__construct();
        $this->auth->requireLogin();
        $this->db = Database::getInstance();
    }

    public function index() {
        $this->auth->requireAdmin();
        $users = $this->db->query(
            "SELECT u.id, u.username, u.email, u.role, u.created_at, u.last_login_at,
                    (SELECT COUNT(*) FROM monitors m WHERE m.user_id = u.id) AS monitor_count
             FROM users u ORDER BY u.role = 'admin' DESC, u.username ASC"
        )->fetchAll();
        $this->view('settings/users', [
            'pageTitle' => 'Users',
            'settingsTab' => 'users',
            'users' => $users,
        ]);
    }

    public function store() {
        $this->auth->requireAdmin();
        $this->requireCsrf('/settings/users');
        $username = trim((string)($_POST['username'] ?? ''));
        $email = trim((string)($_POST['email'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'member';

        $errors = $this->checkIdentity($username, $email, null);
        if (strlen($password) < 10) $errors[] = 'Passwords need at least 10 characters.';
        if ($errors) {
            $this->flash('danger', 'Couldn’t add the user', $errors);
            $this->redirect('/settings/users');
        }
        $this->auth->createUser($username, $email, $password, $role);
        $this->flash('success', "Added {$username}. Share their password with them privately; they can change it under Account.");
        $this->redirect('/settings/users');
    }

    public function update($id) {
        $this->auth->requireAdmin();
        $this->requireCsrf('/settings/users');
        $user = $this->find((int)$id);
        $me = $this->auth->getCurrentUser();

        $email = trim((string)($_POST['email'] ?? $user['email']));
        $role = ($_POST['role'] ?? $user['role']) === 'admin' ? 'admin' : 'member';
        $password = (string)($_POST['password'] ?? '');

        $errors = $this->checkIdentity($user['username'], $email, (int)$user['id']);
        if ($password !== '' && strlen($password) < 10) $errors[] = 'Passwords need at least 10 characters.';
        if ($role !== 'admin' && $user['role'] === 'admin' && $this->adminCount() <= 1) $errors[] = 'There must always be at least one admin.';
        if ((int)$user['id'] === (int)$me['id'] && $role !== 'admin') $errors[] = 'You can’t remove your own admin access.';
        if ($errors) {
            $this->flash('danger', 'Couldn’t update ' . $user['username'], $errors);
            $this->redirect('/settings/users');
        }

        $this->db->query("UPDATE users SET email = ?, role = ? WHERE id = ?", [$email, $role, $user['id']]);
        if ($password !== '') {
            $this->db->query("UPDATE users SET password = ? WHERE id = ?", [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            $this->auth->revokeRememberTokens((int)$user['id']);
        }
        $this->flash('success', 'Updated ' . $user['username']);
        $this->redirect('/settings/users');
    }

    public function delete($id) {
        $this->auth->requireAdmin();
        $this->requireCsrf('/settings/users');
        $user = $this->find((int)$id);
        $me = $this->auth->getCurrentUser();
        if ((int)$user['id'] === (int)$me['id']) {
            $this->flash('danger', 'You can’t remove your own account.');
            $this->redirect('/settings/users');
        }
        if ($user['role'] === 'admin' && $this->adminCount() <= 1) {
            $this->flash('danger', 'There must always be at least one admin.');
            $this->redirect('/settings/users');
        }

        $conn = $this->db->getConnection();
        $conn->beginTransaction();
        // Everything is shared: hand their monitors and pages to the admin removing them.
        $this->db->query("UPDATE monitors SET user_id = ? WHERE user_id = ?", [$me['id'], $user['id']]);
        $this->db->query("UPDATE status_pages SET user_id = ? WHERE user_id = ?", [$me['id'], $user['id']]);
        $this->db->query("DELETE FROM users WHERE id = ?", [$user['id']]);
        $conn->commit();

        $this->flash('success', "Removed {$user['username']}. Their monitors and status pages now belong to you.");
        $this->redirect('/settings/users');
    }

    /* ---------- Own account ---------- */

    public function account() {
        $this->view('settings/account', [
            'pageTitle' => 'Your account',
            'settingsTab' => 'account',
            'user' => $this->find((int)$this->auth->getCurrentUser()['id']),
        ]);
    }

    public function saveAccount() {
        $this->requireCsrf('/account');
        $user = $this->find((int)$this->auth->getCurrentUser()['id']);
        $full = $this->db->query("SELECT password FROM users WHERE id = ?", [$user['id']])->fetch();

        $email = trim((string)($_POST['email'] ?? ''));
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');

        $errors = $this->checkIdentity($user['username'], $email, (int)$user['id']);
        $changingPassword = $new !== '' || $confirm !== '';
        if (($changingPassword || $email !== $user['email']) && !password_verify($current, $full['password'])) {
            $errors[] = 'Your current password is incorrect.';
        }
        if ($changingPassword) {
            if (strlen($new) < 10) $errors[] = 'New passwords need at least 10 characters.';
            if ($new !== $confirm) $errors[] = 'The new passwords don’t match.';
        }
        if ($errors) {
            $this->flash('danger', 'Couldn’t save your account', $errors);
            $this->redirect('/account');
        }

        $this->db->query("UPDATE users SET email = ? WHERE id = ?", [$email, $user['id']]);
        if ($changingPassword) {
            $this->db->query("UPDATE users SET password = ? WHERE id = ?", [password_hash($new, PASSWORD_DEFAULT), $user['id']]);
            $this->auth->revokeRememberTokens((int)$user['id']);
            session_regenerate_id(true);
        }
        $this->flash('success', $changingPassword ? 'Password changed. Other devices have been signed out.' : 'Account saved');
        $this->redirect('/account');
    }

    /* ---------- Helpers ---------- */

    private function checkIdentity(string $username, string $email, ?int $exceptId): array {
        $errors = [];
        if (!preg_match('/^[A-Za-z0-9._\-]{3,50}$/', $username)) {
            $errors[] = 'Usernames are 3–50 letters, numbers, dots, dashes or underscores.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
            $errors[] = 'Enter a valid email address.';
        }
        $taken = $this->db->query(
            "SELECT username, email FROM users WHERE (username = ? OR email = ?) AND id <> ?",
            [$username, $email, $exceptId ?? 0]
        )->fetchAll();
        foreach ($taken as $row) {
            if (strcasecmp($row['username'], $username) === 0) $errors[] = 'That username is taken.';
            if (strcasecmp($row['email'], $email) === 0) $errors[] = 'That email is already used by another account.';
        }
        return $errors;
    }

    private function adminCount(): int {
        return (int)$this->db->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();
    }

    private function find(int $id): array {
        $user = $this->db->query(
            "SELECT id, username, email, role, created_at, last_login_at FROM users WHERE id = ?",
            [$id]
        )->fetch();
        if (!$user) {
            $this->error('User not found', 404);
        }
        return $user;
    }
}
