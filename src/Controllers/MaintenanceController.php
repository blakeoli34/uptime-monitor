<?php
namespace Controllers;

use Core\Database;
use Core\Time;

/** Scheduled maintenance windows, per monitor. */
class MaintenanceController extends BaseController {
    private $db;

    public function __construct() {
        parent::__construct();
        $this->auth->requireLogin();
        $this->db = Database::getInstance();
    }

    public function store($id) {
        $monitorId = (int)$id;
        $back = "/monitors/$monitorId#maintenance";
        $this->requireCsrf($back);
        if (!$this->db->query("SELECT 1 FROM monitors WHERE id = ?", [$monitorId])->fetchColumn()) {
            $this->error('Monitor not found', 404);
        }

        $title = trim((string)($_POST['title'] ?? ''));
        $starts = ($_POST['start_mode'] ?? '') === 'now'
            ? gmdate('Y-m-d H:i:s')
            : Time::parseLocal($_POST['starts_at'] ?? '');
        $minutes = (int)($_POST['duration_minutes'] ?? 0);
        $ends = $minutes > 0 && $starts
            ? gmdate('Y-m-d H:i:s', strtotime($starts . ' UTC') + $minutes * 60)
            : Time::parseLocal($_POST['ends_at'] ?? '');

        $errors = [];
        if ($title === '' || mb_strlen($title) > 255) $errors[] = 'Give the window a short title.';
        if (!$starts) $errors[] = 'Pick a start time.';
        if (!$ends) $errors[] = 'Pick an end time or a duration.';
        if ($starts && $ends && strtotime($ends . ' UTC') <= strtotime($starts . ' UTC')) $errors[] = 'The window must end after it starts.';
        if ($ends && strtotime($ends . ' UTC') <= time()) $errors[] = 'That window is already over.';
        if ($starts && $ends && strtotime($ends . ' UTC') - strtotime($starts . ' UTC') > 31 * 86400) $errors[] = 'Windows can be at most 31 days long.';
        if ($errors) {
            $this->flash('danger', 'Couldn’t schedule maintenance', $errors);
            $this->redirect($back);
        }

        $this->db->query(
            "INSERT INTO maintenance_windows (monitor_id, title, starts_at, ends_at, notes, created_by) VALUES (?, ?, ?, ?, ?, ?)",
            [$monitorId, $title, $starts, $ends, trim((string)($_POST['notes'] ?? '')) ?: null, $this->auth->getCurrentUser()['id']]
        );
        $this->flash('success', strtotime($starts . ' UTC') <= time() ? 'Maintenance started' : 'Maintenance scheduled');
        $this->redirect($back);
    }

    /** End an active window now. */
    public function end($id) {
        $window = $this->find((int)$id);
        $back = '/monitors/' . (int)$window['monitor_id'] . '#maintenance';
        $this->requireCsrf($back);
        $this->db->query("UPDATE maintenance_windows SET ends_at = UTC_TIMESTAMP() WHERE id = ? AND ends_at > UTC_TIMESTAMP()", [$window['id']]);
        $this->flash('success', 'Maintenance ended. Checks count normally again.');
        $this->redirect($back);
    }

    public function delete($id) {
        $window = $this->find((int)$id);
        $back = '/monitors/' . (int)$window['monitor_id'] . '#maintenance';
        $this->requireCsrf($back);
        $this->db->query("DELETE FROM maintenance_windows WHERE id = ?", [$window['id']]);
        $this->flash('success', 'Maintenance window removed');
        $this->redirect($back);
    }

    private function find(int $id): array {
        $row = $this->db->query("SELECT * FROM maintenance_windows WHERE id = ?", [$id])->fetch();
        if (!$row) {
            $this->error('Maintenance window not found', 404);
        }
        return $row;
    }
}
