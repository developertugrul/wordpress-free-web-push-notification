<?php
if (!defined('ABSPATH')) { exit; }

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WPWP_Sender {
    private array $settings;

    public function __construct() {
        $this->settings = wpwp_get_settings();
    }

    public function can_send(): bool {
        if (!wpwp_webpush_available()) return false;
        if (!wpwp_has_openssl_ec()) return false;
        $ok = !empty($this->settings['vapid_public'])
            && !empty($this->settings['vapid_private'])
            && wpwp_valid_vapid_keys($this->settings['vapid_public'], $this->settings['vapid_private']);
        if (!$ok) return false;
        if (class_exists('Minishlink\\WebPush\\VAPID')) {
            try {
                \Minishlink\WebPush\VAPID::validate([
                    'publicKey' => $this->settings['vapid_public'],
                    'privateKey' => $this->settings['vapid_private'],
                ]);
            } catch (\Throwable $e) { return false; }
        }
        return true;
    }

    /**
     * Send to multiple subscription rows
     * @param array $rows Rows from DB table
     * @param array $payload [title, body, icon, url, tag]
     * @return array results
     */
    public function send_bulk(array $rows, array $payload): array {
        if (!$this->can_send()) {
            return ['ok' => false, 'message' => 'WebPush library not available or keys missing'];
        }
        // Merge defaults
        $defaults = wpwp_get_settings();
        $vibrate = array_values(array_filter(array_map('intval', array_map('trim', explode(',', (string)$defaults['default_vibrate'])))));
        $payload = array_merge([
            'icon' => $defaults['default_icon'] ?: WPWP_PLUGIN_URL . 'assets/icon.png',
            'badge' => $defaults['default_badge'] ?: '',
            'url' => $defaults['default_url'] ?: home_url('/'),
            'vibrate' => $vibrate,
            'requireInteraction' => ($defaults['require_interaction'] === 'yes'),
            'renotify' => ($defaults['renotify'] === 'yes'),
        ], $payload);
        if (empty($payload['actions'])) {
            $payload['actions'] = [ ['action' => 'view_detail', 'title' => 'View'] ];
        }
        $subject = 'mailto:' . get_bloginfo('admin_email');
        if (!is_email(get_bloginfo('admin_email'))) { $subject = home_url('/'); }
        $auth = [
            'VAPID' => [
                'subject' => $subject,
                'publicKey' => $this->settings['vapid_public'],
                'privateKey' => $this->settings['vapid_private'],
            ]
        ];
        try {
            $webPush = new WebPush($auth);
        } catch (\Throwable $e) {
            return ['ok'=>false, 'message'=>'WebPush init failed: '.$e->getMessage()];
        }
        $payloadJson = wp_json_encode($payload);

        foreach ($rows as $r) {
            try {
                $sub = Subscription::create([
                    'endpoint' => $r['endpoint'],
                    'publicKey' => $r['p256dh'],
                    'authToken' => $r['auth'],
                    'contentEncoding' => $r['content_encoding'] ?? 'aesgcm',
                ]);
                $webPush->queueNotification($sub, $payloadJson);
            } catch (\Throwable $e) {
                // skip malformed
                continue;
            }
        }
        $sent = 0; $fails = 0;
        try {
            foreach ($webPush->flush() as $report) {
                if ($report->isSuccess()) $sent++; else $fails++;
            }
            return ['ok' => true, 'sent' => $sent, 'failed' => $fails];
        } catch (\Throwable $e) {
            return ['ok'=>false, 'message'=>'Send failed: '.$e->getMessage(), 'sent'=>$sent, 'failed'=>$fails];
        }
    }
}
