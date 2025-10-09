<?php
if (!defined('ABSPATH')) { exit; }

class WPWP_Subscriptions {
    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'wpwp_subscriptions';
    }

    public function upsert(array $data): int {
        global $wpdb;
        $now = current_time('mysql');
        $row = [
            'user_id' => isset($data['user_id']) ? (int)$data['user_id'] : null,
            'guest_key' => isset($data['guest_key']) ? sanitize_text_field($data['guest_key']) : null,
            'endpoint' => sanitize_textarea_field($data['endpoint']),
            'p256dh' => sanitize_text_field($data['p256dh']),
            'auth' => sanitize_text_field($data['auth']),
            'content_encoding' => isset($data['content_encoding']) ? sanitize_text_field($data['content_encoding']) : 'aesgcm',
            'browser' => isset($data['browser']) ? sanitize_text_field($data['browser']) : null,
            'device' => isset($data['device']) ? sanitize_text_field($data['device']) : null,
            'status' => 1,
            'updated_at' => $now,
        ];

        $existing = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->table} WHERE endpoint=%s", $row['endpoint']));
        if ($existing) {
            $wpdb->update($this->table, $row, ['id' => (int)$existing]);
            return (int)$existing;
        }
        $row['created_at'] = $now;
        $wpdb->insert($this->table, $row);
        return (int)$wpdb->insert_id;
    }

    public function delete_by_endpoint(string $endpoint): bool {
        global $wpdb;
        return (bool)$wpdb->delete($this->table, ['endpoint' => $endpoint]);
    }

    public function attach_guest_to_user(string $guest_key, int $user_id): int {
        global $wpdb;
        return (int)$wpdb->update($this->table, ['user_id' => $user_id], ['guest_key' => $guest_key]);
    }

    public function get_for_user(int $user_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table} WHERE user_id=%d AND status=1", $user_id), ARRAY_A) ?: [];
    }

    public function get_all(array $args = []): array {
        global $wpdb;
        $where = 'WHERE status=1';
        $params = [];
        if (!empty($args['guests_only'])) {
            $where .= ' AND user_id IS NULL';
        }
        if (!empty($args['users_only'])) {
            $where .= ' AND user_id IS NOT NULL';
        }
        return $wpdb->get_results("SELECT * FROM {$this->table} $where", ARRAY_A) ?: [];
    }
}

