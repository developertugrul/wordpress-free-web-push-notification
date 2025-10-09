<?php
if (!defined('ABSPATH')) { exit; }

class WPWP_Plugin {
    public function run(): void {
        // Rewrite for SW at /wp-webpush-sw.js
        add_action('init', [$this, 'add_rewrite']);
        add_filter('query_vars', function ($vars) { $vars[] = 'wpwp_sw'; return $vars; });
        add_action('template_redirect', [$this, 'maybe_output_sw']);
        add_filter('query_vars', function($vars){ $vars[]='wpwp_click'; $vars[]='to'; $vars[]='job'; return $vars; });
        add_action('template_redirect', [$this, 'maybe_track_click']);

        // Frontend scripts
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
        add_action('wp_footer', [$this, 'render_prompt']);

        // REST
        (new WPWP_REST())->register();

        // Admin
        (new WPWP_Admin())->register();

        // WooCommerce
        (new WPWP_WooCommerce())->register();

        // Shortcodes
        (new WPWP_Shortcodes())->register();

        // Attach guest subscriptions on login/register
        add_action('wp_login', [$this, 'attach_guest_to_user'], 10, 2);
        add_action('user_register', [$this, 'attach_guest_to_user_on_register'], 10, 1);

        // New post notifications (robust)
        add_action('publish_post', [$this, 'notify_new_post'], 10, 1);
        add_action('transition_post_status', [$this, 'maybe_notify_on_transition'], 10, 3);
        add_action('future_to_publish', [$this, 'maybe_notify_on_scheduled'], 10, 1);

        // Cron schedules
        add_filter('cron_schedules', function($s){ $s['minute'] = ['interval' => 60, 'display' => 'Every Minute']; return $s; });
        add_action('wpwp_queue_worker', [$this, 'run_queue_worker']);
        add_action('init', function(){ if (!wp_next_scheduled('wpwp_queue_worker')) { wp_schedule_event(time()+60, 'minute', 'wpwp_queue_worker'); } });

        // Flush rewrites if flagged
        add_action('init', function () {
            if (get_option('wpwp_flush_rewrite')) {
                flush_rewrite_rules();
                delete_option('wpwp_flush_rewrite');
            }
        }, 99);
    }

    public function add_rewrite(): void {
        add_rewrite_rule('^wp-webpush-sw.js$', 'index.php?wpwp_sw=1', 'top');
        add_rewrite_rule('^wp-webpush-click$', 'index.php?wpwp_click=1', 'top');
    }

    public function maybe_output_sw(): void {
        if (get_query_var('wpwp_sw')) {
            $settings = wpwp_get_settings();
            header('Content-Type: application/javascript');
            header('Service-Worker-Allowed: /');
            $sw = file_get_contents(WPWP_PLUGIN_DIR . 'public/service-worker.js');
            $icon = esc_url_raw($settings['default_icon'] ?: WPWP_PLUGIN_URL . 'assets/icon.png');
            $sw = str_replace('@@WPWP_DEFAULT_ICON@@', $icon, $sw);
            echo $sw;
            exit;
        }
    }

    public function maybe_track_click(): void {
        if (get_query_var('wpwp_click')) {
            $to = isset($_GET['to']) ? rawurldecode((string)$_GET['to']) : home_url('/');
            $job = isset($_GET['job']) ? (int)$_GET['job'] : 0;
            $user_id = get_current_user_id() ?: null;
            global $wpdb; $etable = $wpdb->prefix . 'wpwp_events';
            $wpdb->insert($etable, [
                'job_id' => $job ?: null,
                'type' => 'click',
                'target_url' => $to,
                'user_id' => $user_id ?: null,
                'ua' => $_SERVER['HTTP_USER_AGENT'] ?? '',
                'created_at' => current_time('mysql')
            ]);
            wp_safe_redirect(esc_url_raw($to));
            exit;
        }
    }

    public function enqueue(): void {
        $settings = wpwp_get_settings();
        if ($settings['enabled'] !== 'yes') return;
        wp_enqueue_script('wpwp-webpush', WPWP_PLUGIN_URL . 'assets/js/webpush.js', ['jquery'], WPWP_VERSION, true);
        wp_localize_script('wpwp-webpush', 'WPWP', [
            'rest' => [
                'subscribe' => rest_url('wp-webpush/v1/subscribe'),
                'unsubscribe' => rest_url('wp-webpush/v1/unsubscribe'),
                'sw' => home_url('/wp-webpush-sw.js'),
                'swAlt' => rest_url('wp-webpush/v1/sw.js'),
            ],
            'nonce' => wp_create_nonce('wp_rest'),
            'vapidPublicKey' => $settings['vapid_public'],
            'autoPrompt' => $settings['prompt_auto'] === 'yes',
        ]);
        wp_enqueue_style('wpwp-style', WPWP_PLUGIN_URL . 'assets/css/style.css', [], WPWP_VERSION);
    }

    public function render_prompt(): void {
        $settings = wpwp_get_settings();
        if ($settings['prompt_auto'] !== 'yes') return;
        echo '<div id="wpwp-banner" class="wpwp-banner" style="display:none">'
            . '<span>' . esc_html__('Enable notifications?', 'wp-webpush') . '</span>'
            . '<button id="wpwp-enable" class="button">' . esc_html__('Enable', 'wp-webpush') . '</button>'
            . '<button id="wpwp-dismiss" class="button button-link">' . esc_html__('Not now', 'wp-webpush') . '</button>'
            . '</div>';
    }

    public function attach_guest_to_user(string $user_login, WP_User $user): void {
        $guest_key = isset($_COOKIE['wpwp_guest']) ? sanitize_text_field($_COOKIE['wpwp_guest']) : '';
        if (!$guest_key) return;
        $subs = new WPWP_Subscriptions();
        $subs->attach_guest_to_user($guest_key, (int)$user->ID);
    }

    public function attach_guest_to_user_on_register(int $user_id): void {
        $guest_key = isset($_COOKIE['wpwp_guest']) ? sanitize_text_field($_COOKIE['wpwp_guest']) : '';
        if (!$guest_key) return;
        $subs = new WPWP_Subscriptions();
        $subs->attach_guest_to_user($guest_key, (int)$user_id);
    }

    public function notify_new_post(int $post_id): void {
        $settings = wpwp_get_settings();
        if (($settings['auto_post'] ?? 'yes') !== 'yes') return;
        $post = get_post($post_id);
        if (!$post || $post->post_status !== 'publish' || $post->post_type !== 'post') return;
        if (wp_is_post_revision($post_id)) return;
        if (get_post_meta($post_id, '_wpwp_notified', true)) return;
        $subs = new WPWP_Subscriptions();
        $rows = $subs->get_all();
        if (!$rows) return;
        // Respect user preferences for posts channel
        $rows = wpwp_filter_rows_by_channel($rows, 'posts');
        // Filter by user topics matching post categories/product_cat
        $term_ids = [];
        $cats = wp_get_post_terms($post_id, ['category','product_cat'], ['fields'=>'ids']);
        if (is_wp_error($cats)) { $cats = []; }
        $term_ids = array_map('intval', (array)$cats);
        if (!empty($term_ids)) {
            $rows = wpwp_filter_rows_by_terms($rows, $term_ids);
        }
        if (!$rows) return;
        $sender = new WPWP_Sender();
        $settings = wpwp_get_settings();
        $url = get_permalink($post);
        if (!empty($settings['track_clicks'])) { $url = wpwp_track_url($url, null); }
        $sender->send_bulk($rows, [
            'title' => get_bloginfo('name') . ': ' . wp_strip_all_tags($post->post_title),
            'body' => wp_strip_all_tags(wp_trim_words($post->post_content, 20)),
            'url' => $url,
            'tag' => 'new-post',
            'channel' => 'posts',
            'icon' => wpwp_get_settings()['default_icon'] ?: WPWP_PLUGIN_URL . 'assets/icon.png',
        ]);
        update_post_meta($post_id, '_wpwp_notified', 1);
    }

    public function maybe_notify_on_transition(string $new, string $old, $post): void {
        if ($new === 'publish' && $old !== 'publish' && $post instanceof WP_Post) {
            if ($post->post_type === 'post') {
                $this->notify_new_post((int)$post->ID);
            }
        }
    }

    public function maybe_notify_on_scheduled($post): void {
        if ($post instanceof WP_Post) {
            if ($post->post_type === 'post') {
                $this->notify_new_post((int)$post->ID);
            }
        } elseif (is_numeric($post)) {
            $p = get_post((int)$post);
            if ($p && $p->post_type === 'post') $this->notify_new_post((int)$p->ID);
        }
    }

    public function run_queue_worker(): void {
        $queue = new WPWP_Queue();
        $job = $queue->get_next_pending();
        if (!$job) return;
        $queue->mark_status((int)$job['id'], 'sending');
        $res = $queue->process_job($job, 200);
        $queue->mark_status((int)$job['id'], 'sent', ['sent' => $res['sent'], 'failed' => $res['failed'], 'total' => $res['total']]);
    }
}
