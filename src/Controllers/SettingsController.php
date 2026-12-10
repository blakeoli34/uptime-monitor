<?php
namespace Controllers;

use Core\Checker;
use Core\Database;
use Core\Settings;

/** Admin settings: alert channels, alert rules and outgoing email. */
class SettingsController extends BaseController {
    private $db;

    public const PRESETS = [
        'slack' => [
            'label' => 'Slack / Mattermost',
            'body' => "{\n  \"username\": \"Uptime Bot\",\n  \"icon_url\": \"{{app.url}}/images/uptime-logo.png\",\n  \"text\": \"{{text}}\"\n}",
        ],
        'discord' => [
            'label' => 'Discord',
            'body' => "{\n  \"username\": \"Uptime Bot\",\n  \"avatar_url\": \"{{app.url}}/images/uptime-logo.png\",\n  \"content\": \"{{text}}\"\n}",
        ],
        'gchat' => [
            'label' => 'Google Chat',
            'body' => "{\n  \"text\": \"{{text}}\"\n}",
        ],
        'json' => [
            'label' => 'Generic JSON',
            'body' => "{\n  \"event\": \"{{event}}\",\n  \"status\": \"{{status}}\",\n  \"message\": \"{{text}}\",\n  \"monitor\": {\n    \"id\": \"{{monitor.id}}\",\n    \"name\": \"{{monitor.name}}\",\n    \"url\": \"{{monitor.url}}\",\n    \"link\": \"{{monitor.link}}\"\n  },\n  \"error\": \"{{error}}\",\n  \"duration\": \"{{duration}}\",\n  \"time\": \"{{timestamp}}\"\n}",
        ],
    ];

    public const PLACEHOLDERS = [
        'text' => 'Ready-made message, e.g. “🔴 Website is DOWN (HTTP 503)”',
        'event' => 'down, up, still_down, ssl or test',
        'status' => 'DOWN, UP, STILL DOWN, SSL EXPIRING, SSL EXPIRED',
        'emoji' => '🔴 🟢 🟠 🔒',
        'monitor.name' => 'Monitor name',
        'monitor.url' => 'Checked address',
        'monitor.link' => 'Link to the monitor in this app',
        'error' => 'Error message (down alerts)',
        'duration' => 'How long it was down, e.g. “12 minutes”',
        'ssl.days' => 'Days until the certificate expires',
        'time' => 'Local time, e.g. “Dec 10, 2026, 3:04 PM EST”',
        'timestamp' => 'ISO-8601 UTC time',
    ];

    public function __construct() {
        parent::__construct();
        $this->auth->requireAdmin();
        $this->db = Database::getInstance();
    }

    public function index() {
        $this->redirect('/settings/alerts');
    }

    /* ---------- Alerts: channels + rules ---------- */

    public function alerts() {
        $channels = $this->db->query(
            "SELECT c.*, COUNT(mac.monitor_id) AS monitor_count
             FROM alert_channels c
             LEFT JOIN monitor_alert_channels mac ON mac.channel_id = c.id
             GROUP BY c.id
             ORDER BY c.is_default DESC, c.name ASC"
        )->fetchAll();

        $this->view('settings/alerts', [
            'pageTitle' => 'Alerts',
            'settingsTab' => 'alerts',
            'channels' => $channels,
            'settings' => Settings::all(),
            'monitorCount' => (int)$this->db->query("SELECT COUNT(*) FROM monitors")->fetchColumn(),
            'emailReady' => Settings::get('smtp_host') !== '' && Settings::get('mail_from') !== '',
        ]);
    }

    public function saveAlerts() {
        $this->requireCsrf('/settings/alerts');
        $minutes = (int)($_POST['still_down_minutes'] ?? 60);
        Settings::set([
            'still_down_enabled' => !empty($_POST['still_down_enabled']) ? '1' : '0',
            'still_down_minutes' => in_array($minutes, [15, 30, 60, 120, 240, 480], true) ? $minutes : 60,
            'still_down_repeat' => !empty($_POST['still_down_repeat']) ? '1' : '0',
            'ssl_alerts_enabled' => !empty($_POST['ssl_alerts_enabled']) ? '1' : '0',
        ]);
        $this->flash('success', 'Alert rules saved');
        $this->redirect('/settings/alerts');
    }

    /* ---------- Channels ---------- */

    public function createChannel() {
        $type = ($_GET['type'] ?? '') === 'email' ? 'email' : 'webhook';
        $this->view('settings/channel', [
            'pageTitle' => $type === 'email' ? 'New email channel' : 'New webhook',
            'settingsTab' => 'alerts',
            'channel' => [
                'id' => null, 'name' => '', 'type' => $type, 'url' => '', 'method' => 'POST',
                'content_type' => 'application/json', 'headers' => '',
                'body_template' => self::PRESETS['slack']['body'], 'recipients' => '', 'is_default' => 0,
            ],
            'isNew' => true,
            'monitorCount' => (int)$this->db->query("SELECT COUNT(*) FROM monitors")->fetchColumn(),
        ]);
    }

    public function editChannel($id) {
        $channel = $this->findChannel((int)$id);
        $this->view('settings/channel', [
            'pageTitle' => 'Edit ' . $channel['name'],
            'settingsTab' => 'alerts',
            'channel' => $channel,
            'isNew' => false,
            'monitorCount' => (int)$this->db->query("SELECT COUNT(*) FROM monitors")->fetchColumn(),
            'attached' => (int)$this->db->query("SELECT COUNT(*) FROM monitor_alert_channels WHERE channel_id = ?", [$channel['id']])->fetchColumn(),
        ]);
    }

    public function storeChannel() {
        $this->requireCsrf('/settings/channels/add');
        $data = $this->channelInput('/settings/channels/add?type=' . (($_POST['type'] ?? '') === 'email' ? 'email' : 'webhook'));
        $this->db->query(
            "INSERT INTO alert_channels (name, type, url, method, content_type, headers, body_template, recipients, is_default)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
            array_values($data)
        );
        $id = (int)$this->db->getConnection()->lastInsertId();
        if (!empty($_POST['apply_all'])) {
            $this->db->query("INSERT IGNORE INTO monitor_alert_channels (monitor_id, channel_id) SELECT id, ? FROM monitors", [$id]);
        }
        $this->flash('success', 'Channel created. Send a test to make sure it works.');
        $this->redirect('/settings/channels/' . $id . '/edit');
    }

    public function updateChannel($id) {
        $channel = $this->findChannel((int)$id);
        $back = '/settings/channels/' . $channel['id'] . '/edit';
        $this->requireCsrf($back);
        $_POST['type'] = $channel['type'];
        $data = $this->channelInput($back);
        $this->db->query(
            "UPDATE alert_channels SET name = ?, type = ?, url = ?, method = ?, content_type = ?, headers = ?,
                    body_template = ?, recipients = ?, is_default = ?
             WHERE id = ?",
            array_merge(array_values($data), [$channel['id']])
        );
        if (!empty($_POST['apply_all'])) {
            $this->db->query("INSERT IGNORE INTO monitor_alert_channels (monitor_id, channel_id) SELECT id, ? FROM monitors", [$channel['id']]);
        }
        $this->flash('success', 'Channel saved');
        $this->redirect($back);
    }

    public function deleteChannel($id) {
        $this->requireCsrf('/settings/alerts');
        $this->db->query("DELETE FROM alert_channels WHERE id = ?", [(int)$id]);
        $this->flash('success', 'Channel deleted. Monitors that used it no longer send there.');
        $this->redirect('/settings/alerts');
    }

    /** POST /settings/channels/{id}/test (JSON) */
    public function testChannel($id) {
        if (!\Core\CSRF::validateToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''))) {
            $this->json(['status' => 'error', 'message' => 'Invalid security token'], 419);
            return;
        }
        $this->findChannel((int)$id);
        $res = Checker::call('POST', '/api/alerts/test', ['channelId' => (int)$id], 25);
        $this->json($res ?? ['status' => 'error', 'message' => 'The checker service is not reachable']);
    }

    /* ---------- Email ---------- */

    public function email() {
        $this->view('settings/email', [
            'pageTitle' => 'Email',
            'settingsTab' => 'email',
            'settings' => Settings::all(),
        ]);
    }

    public function saveEmail() {
        $this->requireCsrf('/settings/email');
        $host = trim((string)($_POST['smtp_host'] ?? ''));
        $from = trim((string)($_POST['mail_from'] ?? ''));
        $port = (int)($_POST['smtp_port'] ?? 587);
        $errors = [];
        if ($host !== '' && !preg_match('/^[a-z0-9.\-]+$/i', $host)) $errors[] = 'SMTP host should be a hostname like smtp.example.com.';
        if ($from !== '' && !filter_var($from, FILTER_VALIDATE_EMAIL)) $errors[] = 'From address must be an email address.';
        if ($port < 1 || $port > 65535) $errors[] = 'Port must be between 1 and 65535.';
        if ($errors) {
            $this->flash('danger', 'Couldn’t save email settings', $errors);
            $this->redirect('/settings/email');
        }
        $values = [
            'smtp_host' => $host,
            'smtp_port' => $port,
            'smtp_secure' => in_array($_POST['smtp_secure'] ?? '', ['tls', 'ssl', 'none'], true) ? $_POST['smtp_secure'] : 'tls',
            'smtp_user' => trim((string)($_POST['smtp_user'] ?? '')),
            'mail_from' => $from,
            'mail_from_name' => mb_substr(trim((string)($_POST['mail_from_name'] ?? '')), 0, 100),
        ];
        // A blank password field keeps the saved one; the checkbox clears it.
        if (!empty($_POST['smtp_pass_clear'])) {
            $values['smtp_pass'] = '';
        } elseif (($_POST['smtp_pass'] ?? '') !== '') {
            $values['smtp_pass'] = (string)$_POST['smtp_pass'];
        }
        Settings::set($values);
        $this->flash('success', 'Email settings saved');
        $this->redirect('/settings/email');
    }

    /** POST /settings/email/test (JSON): send a test email to the signed-in user. */
    public function testEmail() {
        if (!\Core\CSRF::validateToken($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''))) {
            $this->json(['status' => 'error', 'message' => 'Invalid security token'], 419);
            return;
        }
        $to = $this->auth->getCurrentUser()['email'];
        $res = Checker::call('POST', '/api/alerts/test-email', ['to' => $to], 25);
        $this->json($res ?? ['status' => 'error', 'message' => 'The checker service is not reachable']);
    }

    /* ---------- Helpers ---------- */

    private function findChannel(int $id): array {
        $channel = $this->db->query("SELECT * FROM alert_channels WHERE id = ?", [$id])->fetch();
        if (!$channel) {
            $this->error('Channel not found', 404);
        }
        return $channel;
    }

    private function channelInput(string $back): array {
        $type = ($_POST['type'] ?? '') === 'email' ? 'email' : 'webhook';
        $name = trim((string)($_POST['name'] ?? ''));
        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) $errors[] = 'Give the channel a name (up to 100 characters).';

        $url = null;
        $method = 'POST';
        $contentType = 'application/json';
        $headers = null;
        $body = null;
        $recipients = null;

        if ($type === 'webhook') {
            $url = trim((string)($_POST['url'] ?? ''));
            if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url) || strlen($url) > 1000) {
                $errors[] = 'Enter the full webhook URL, starting with https://.';
            }
            $method = ($_POST['method'] ?? 'POST') === 'PUT' ? 'PUT' : 'POST';
            $contentType = trim((string)($_POST['content_type'] ?? 'application/json')) ?: 'application/json';
            if (!preg_match('#^[a-z]+/[a-z0-9.+\-]+(;.*)?$#i', $contentType)) $errors[] = 'Content type should look like application/json.';
            $headerLines = [];
            foreach (preg_split('/\r?\n/', (string)($_POST['headers'] ?? '')) as $line) {
                $line = trim($line);
                if ($line === '') continue;
                if (!preg_match('/^[A-Za-z0-9\-]+\s*:\s*.+$/', $line)) {
                    $errors[] = 'Each header goes on its own line as “Name: value”.';
                    break;
                }
                $headerLines[] = $line;
            }
            $headers = $headerLines ? implode("\n", $headerLines) : null;
            $body = str_replace("\r\n", "\n", (string)($_POST['body_template'] ?? ''));
            if (trim($body) === '') {
                $errors[] = 'The payload template can’t be empty.';
            } elseif (stripos($contentType, 'json') !== false) {
                // Fill placeholders with sample values to make sure the result is valid JSON.
                $sample = preg_replace('/\{\{\s*[a-z0-9_.]+\s*\}\}/i', 'sample', $body);
                json_decode($sample);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    $errors[] = 'The payload isn’t valid JSON: ' . json_last_error_msg() . '. Placeholders belong inside quotes, e.g. "{{text}}".';
                }
            }
        } else {
            $list = preg_split('/[\s,;]+/', (string)($_POST['recipients'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            $bad = array_filter($list, fn($r) => !filter_var($r, FILTER_VALIDATE_EMAIL));
            if (!$list) $errors[] = 'Add at least one email address.';
            if ($bad) $errors[] = 'Not a valid email address: ' . implode(', ', $bad);
            if (count($list) > 50) $errors[] = 'Up to 50 recipients per channel.';
            $recipients = implode(', ', array_unique($list));
        }

        if ($errors) {
            $this->flash('danger', 'Couldn’t save the channel', $errors);
            $this->redirect($back);
        }

        return [
            'name' => $name,
            'type' => $type,
            'url' => $url,
            'method' => $method,
            'content_type' => $contentType,
            'headers' => $headers,
            'body_template' => $body,
            'recipients' => $recipients,
            'is_default' => !empty($_POST['is_default']) ? 1 : 0,
        ];
    }
}
