<?php
if (!defined('ABSPATH')) { exit; }

class WPWP_REST {
    public function register(): void {
        add_action('rest_api_init', function () {
            register_rest_route('wp-webpush/v1', '/subscribe', [
                'methods' => 'POST',
                'callback' => [$this, 'subscribe'],
                'permission_callback' => '__return_true',
            ]);
            register_rest_route('wp-webpush/v1', '/unsubscribe', [
                'methods' => 'POST',
                'callback' => [$this, 'unsubscribe'],
                'permission_callback' => '__return_true',
            ]);
            register_rest_route('wp-webpush/v1', '/sw.js', [
                'methods' => 'GET',
                'callback' => [$this, 'service_worker'],
                'permission_callback' => '__return_true',
            ]);
        });
    }

    public function subscribe(WP_REST_Request $req) {
        $data = $req->get_json_params();
        $guest_key = wpwp_get_or_set_guest_key();
        $user_id = get_current_user_id() ?: null;

        $required = ['endpoint','keys' => ['p256dh','auth']];
        if (empty($data['endpoint']) || empty($data['keys']['p256dh']) || empty($data['keys']['auth'])) {
            return new WP_Error('invalid', 'Invalid subscription');
        }
        $subs = new WPWP_Subscriptions();
        $id = $subs->upsert([
            'user_id' => $user_id,
            'guest_key' => $guest_key,
            'endpoint' => $data['endpoint'],
            'p256dh' => $data['keys']['p256dh'],
            'auth' => $data['keys']['auth'],
            'content_encoding' => !empty($data['contentEncoding']) ? $data['contentEncoding'] : 'aesgcm',
            'browser' => $data['browser'] ?? null,
            'device' => $data['device'] ?? null,
        ]);
        return rest_ensure_response(['ok' => true, 'id' => $id]);
    }

    public function unsubscribe(WP_REST_Request $req) {
        $data = $req->get_json_params();
        if (empty($data['endpoint'])) {
            return new WP_Error('invalid', 'Missing endpoint');
        }
        $subs = new WPWP_Subscriptions();
        $ok = $subs->delete_by_endpoint($data['endpoint']);
        return rest_ensure_response(['ok' => $ok]);
    }

    public function service_worker(WP_REST_Request $req) {
        $settings = wpwp_get_settings();
        $icon = esc_url_raw($settings['default_icon'] ?: WPWP_PLUGIN_URL . 'assets/icon.png');
        // Allow root scope
        header('Content-Type: application/javascript');
        header('Service-Worker-Allowed: /');
        $sw = file_get_contents(WPWP_PLUGIN_DIR . 'public/service-worker.js');
        $sw = str_replace('@@WPWP_DEFAULT_ICON@@', $icon, $sw);
        echo $sw;
        exit;
    }
}

