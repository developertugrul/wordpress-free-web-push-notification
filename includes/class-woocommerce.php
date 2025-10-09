<?php
if (!defined('ABSPATH')) { exit; }

class WPWP_WooCommerce {
    public function register(): void {
        if (!class_exists('WooCommerce')) return;
        add_action('woocommerce_order_status_changed', [$this, 'order_status_changed'], 10, 4);
        add_action('woocommerce_new_order', [$this, 'new_order'], 10, 1);
        add_action('woocommerce_checkout_create_order', [$this, 'capture_guest_key_on_order'], 10, 2);
        add_action('woocommerce_checkout_order_processed', [$this, 'maybe_attach_guest_by_email'], 10, 3);
    }

    private function notify_user(int $user_id, string $title, string $body, string $url): void {
        $subs = new WPWP_Subscriptions();
        $rows = $subs->get_for_user($user_id);
        if (!$rows) return;
        $sender = new WPWP_Sender();
        $settings = wpwp_get_settings();
        if (!empty($settings['track_clicks'])) { $url = wpwp_track_url($url, null); }
        $sender->send_bulk($rows, [
            'title' => $title,
            'body' => $body,
            'url' => $url,
            'icon' => wpwp_get_settings()['default_icon'] ?: WPWP_PLUGIN_URL . 'assets/icon.png',
            'tag' => 'wc-order',
            'channel' => 'woocommerce',
        ]);
    }

    public function new_order($order_id): void {
        $order = wc_get_order($order_id);
        if (!$order) return;
        $user_id = (int)$order->get_user_id();
        if ($user_id) {
            if (wpwp_user_pref_allows($user_id, 'woocommerce')) {
                $title = sprintf(__('Order #%s received', 'wp-webpush'), $order->get_order_number());
                $body = __('We have received your order. Thank you!', 'wp-webpush');
                $this->notify_user($user_id, $title, $body, $order->get_view_order_url());
            }
        }
    }

    public function order_status_changed($order_id, $old_status, $new_status, $order): void {
        if (!$order instanceof WC_Order) $order = wc_get_order($order_id);
        if (!$order) return;
        $user_id = (int)$order->get_user_id();
        $map = [
            'processing' => __('Your order is processing', 'wp-webpush'),
            'completed' => __('Your order is completed', 'wp-webpush'),
            'cancelled' => __('Your order has been cancelled', 'wp-webpush'),
            'refunded' => __('Your order was refunded', 'wp-webpush'),
            'on-hold' => __('Your order is on hold', 'wp-webpush'),
            'shipped' => __('Your order shipped', 'wp-webpush'),
        ];
        $body = $map[$new_status] ?? sprintf(__('Order status changed to %s', 'wp-webpush'), $new_status);
        $title = sprintf(__('Order #%s update', 'wp-webpush'), $order->get_order_number());
        if ($user_id) {
            if (wpwp_user_pref_allows($user_id, 'woocommerce')) {
                $this->notify_user($user_id, $title, $body, $order->get_view_order_url());
            }
        } else {
            // Guest order: try guest_key mapping
            $guest_key = $order->get_meta('_wpwp_guest_key');
            if ($guest_key) {
                $subs = new WPWP_Subscriptions();
                global $wpdb; $table = $wpdb->prefix . 'wpwp_subscriptions';
                $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE guest_key=%s AND status=1", $guest_key), ARRAY_A) ?: [];
                if ($rows) {
                    $sender = new WPWP_Sender();
                    $sender->send_bulk($rows, [
                        'title' => $title,
                        'body' => $body,
                        'url' => $order->get_view_order_url(),
                        'icon' => wpwp_get_settings()['default_icon'] ?: WPWP_PLUGIN_URL . 'assets/icon.png',
                        'tag' => 'wc-order',
                    ]);
                }
            }
        }
    }

    public function capture_guest_key_on_order($order, $data): void {
        if ($order instanceof WC_Order) {
            $guest_key = isset($_COOKIE['wpwp_guest']) ? sanitize_text_field($_COOKIE['wpwp_guest']) : '';
            if ($guest_key) {
                $order->update_meta_data('_wpwp_guest_key', $guest_key);
            }
        }
    }

    public function maybe_attach_guest_by_email($order_id, $posted_data, $order): void {
        if (!$order instanceof WC_Order) $order = wc_get_order($order_id);
        if (!$order) return;
        if ((int)$order->get_user_id() > 0) return; // already a user order
        $email = $order->get_billing_email();
        if (!$email) return;
        $user = get_user_by('email', $email);
        if (!$user) return;
        $guest_key = $order->get_meta('_wpwp_guest_key');
        if (!$guest_key) return;
        $subs = new WPWP_Subscriptions();
        $subs->attach_guest_to_user($guest_key, (int)$user->ID);
    }
}
