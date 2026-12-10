<?php
namespace Controllers;

use Core\Database;

/** Public notices posted on a monitor; shown on every status page that lists it. */
class NoticeController extends BaseController {
    private $db;
    private const SEVERITIES = ['info', 'minor', 'major'];

    public function __construct() {
        parent::__construct();
        $this->auth->requireLogin();
        $this->db = Database::getInstance();
    }

    public function store($id) {
        $monitorId = (int)$id;
        $back = "/monitors/$monitorId#notices";
        $this->requireCsrf($back);
        if (!$this->db->query("SELECT 1 FROM monitors WHERE id = ?", [$monitorId])->fetchColumn()) {
            $this->error('Monitor not found', 404);
        }
        [$severity, $title, $body] = $this->input($back);
        $this->db->query(
            "INSERT INTO monitor_notices (monitor_id, severity, title, body, created_by) VALUES (?, ?, ?, ?, ?)",
            [$monitorId, $severity, $title, $body, $this->auth->getCurrentUser()['id']]
        );
        $this->flash('success', 'Notice posted. It now shows on status pages that include this monitor.');
        $this->redirect($back);
    }

    public function update($id) {
        $notice = $this->find((int)$id);
        $back = '/monitors/' . (int)$notice['monitor_id'] . '#notices';
        $this->requireCsrf($back);
        [$severity, $title, $body] = $this->input($back);
        $this->db->query(
            "UPDATE monitor_notices SET severity = ?, title = ?, body = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?",
            [$severity, $title, $body, $notice['id']]
        );
        $this->flash('success', 'Notice updated');
        $this->redirect($back);
    }

    /** Toggle resolved / reopened. */
    public function resolve($id) {
        $notice = $this->find((int)$id);
        $back = '/monitors/' . (int)$notice['monitor_id'] . '#notices';
        $this->requireCsrf($back);
        $resolved = $notice['resolved_at'] === null;
        $this->db->query(
            "UPDATE monitor_notices SET resolved_at = " . ($resolved ? 'UTC_TIMESTAMP()' : 'NULL') . " WHERE id = ?",
            [$notice['id']]
        );
        $this->flash('success', $resolved ? 'Notice marked resolved' : 'Notice reopened');
        $this->redirect($back);
    }

    public function delete($id) {
        $notice = $this->find((int)$id);
        $back = '/monitors/' . (int)$notice['monitor_id'] . '#notices';
        $this->requireCsrf($back);
        $this->db->query("DELETE FROM monitor_notices WHERE id = ?", [$notice['id']]);
        $this->flash('success', 'Notice deleted');
        $this->redirect($back);
    }

    private function input(string $back): array {
        $severity = in_array($_POST['severity'] ?? '', self::SEVERITIES, true) ? $_POST['severity'] : 'info';
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        $errors = [];
        if ($title === '' || mb_strlen($title) > 255) $errors[] = 'Add a short headline (up to 255 characters).';
        if (mb_strlen($body) > 5000) $errors[] = 'Keep the details under 5,000 characters.';
        if ($errors) {
            $this->flash('danger', 'Couldn’t save the notice', $errors);
            $this->redirect($back);
        }
        return [$severity, $title, $body === '' ? null : $body];
    }

    private function find(int $id): array {
        $row = $this->db->query("SELECT * FROM monitor_notices WHERE id = ?", [$id])->fetch();
        if (!$row) {
            $this->error('Notice not found', 404);
        }
        return $row;
    }
}
