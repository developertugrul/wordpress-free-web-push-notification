<?php
if (!defined('ABSPATH')) { exit; }

class WPWP_Queue {
    private string $table;
    private WPWP_Subscriptions $subs;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'wpwp_queue';
        $this->subs = new WPWP_Subscriptions();
    }

    public function enqueue(array $args): int {
        global $wpdb;
        $now = current_time('mysql');
        $row = [
            'audience' => sanitize_text_field($args['audience'] ?? 'all'),
            'roles' => !empty($args['roles']) ? wp_json_encode(array_map('sanitize_text_field', (array)$args['roles'])) : null,
            'user_ids' => !empty($args['user_ids']) ? wp_json_encode(array_map('intval', (array)$args['user_ids'])) : null,
            'payload' => wp_json_encode($args['payload'] ?? []),
            'status' => 'pending',
            'total' => 0,
            'sent' => 0,
            'failed' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $wpdb->insert($this->table, $row);
        return (int)$wpdb->insert_id;
    }

    public function get_next_pending(): ?array {
        global $wpdb;
        $row = $wpdb->get_row("SELECT * FROM {$this->table} WHERE status='pending' ORDER BY id ASC LIMIT 1", ARRAY_A);
        return $row ?: null;
    }

    public function mark_status(int $id, string $status, array $counts = []): void {
        global $wpdb;
        $data = array_merge($counts, ['status' => $status, 'updated_at' => current_time('mysql')]);
        $wpdb->update($this->table, $data, ['id' => $id]);
    }

    public function process_job(array $job, int $batchSize = 200): array {
        $payload = json_decode($job['payload'] ?? '{}', true) ?: [];
        $audience = $job['audience'] ?? 'all';
        $roles = $job['roles'] ? (json_decode($job['roles'], true) ?: []) : [];
        $user_ids = $job['user_ids'] ? (json_decode($job['user_ids'], true) ?: []) : [];
        $channel = $payload['channel'] ?? '';
        $terms = isset($payload['terms']) ? (array)$payload['terms'] : [];

        // Build audience
        $args = [];
        if ($audience === 'guests') $args['guests_only'] = true;
        if ($audience === 'users') $args['users_only'] = true;
        $rows = $this->subs->get_all($args);

        // Filter by roles/user_ids if any
        if (!empty($roles) || !empty($user_ids)) {
            $allowedUsers = [];
            if (!empty($roles)) {
                $users = get_users(['role__in' => $roles, 'fields' => 'ID']);
                $allowedUsers = array_map('intval', (array)$users);
            }
            if (!empty($user_ids)) $allowedUsers = array_unique(array_merge($allowedUsers, $user_ids));
            if (!empty($allowedUsers)) {
                $rows = array_values(array_filter($rows, function($r) use ($allowedUsers) {
                    return !empty($r['user_id']) && in_array((int)$r['user_id'], $allowedUsers, true);
                }));
            }
        }

        // Respect user preferences per channel for users
        if (!empty($channel)) {
            $rows = wpwp_filter_rows_by_channel($rows, $channel);
        }
        // Filter by topics/terms
        if (!empty($terms)) {
            $rows = wpwp_filter_rows_by_terms($rows, array_map('intval', $terms));
        }
        $total = count($rows);
        if ($total === 0) return ['sent' => 0, 'failed' => 0, 'total' => 0];

        $sender = new WPWP_Sender();
        // Track clicks: wrap URL with job id
        $settings = wpwp_get_settings();
        if (!empty($settings['track_clicks']) && !empty($payload['url'])) {
            $payload['url'] = wpwp_track_url($payload['url'], (int)$job['id']);
        }
        $sent = 0; $failed = 0;
        // Chunked sending
        foreach (array_chunk($rows, $batchSize) as $chunk) {
            $res = $sender->send_bulk($chunk, $payload);
            if (!empty($res['ok'])) { $sent += (int)$res['sent']; $failed += (int)$res['failed']; }
        }
        return ['sent' => $sent, 'failed' => $failed, 'total' => $total];
    }
}
