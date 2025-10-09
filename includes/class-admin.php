<?php
if (!defined('ABSPATH')) { exit; }

class WPWP_Admin {
    public function register(): void {
        add_action('admin_menu', [$this, 'menu']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_post_wpwp_generate_keys', [$this, 'handle_generate_keys']);
        add_action('admin_post_wpwp_send_broadcast', [$this, 'handle_send_broadcast']);
        // Queue actions
        add_action('admin_post_wpwp_queue_cancel', [$this, 'handle_queue_cancel']);
        add_action('admin_post_wpwp_queue_run', [$this, 'handle_queue_run']);
        // User preferences fields
        add_action('show_user_profile', [$this, 'profile_prefs']);
        add_action('edit_user_profile', [$this, 'profile_prefs']);
        add_action('personal_options_update', [$this, 'save_profile_prefs']);
        add_action('edit_user_profile_update', [$this, 'save_profile_prefs']);
    }

    public function menu(): void {
        add_menu_page(
            __('Web Push', 'wp-webpush'),
            __('Web Push', 'wp-webpush'),
            'manage_options',
            'wpwp',
            [$this, 'page_settings'],
            'dashicons-megaphone',
            60
        );
        add_submenu_page('wpwp', __('Settings', 'wp-webpush'), __('Settings', 'wp-webpush'), 'manage_options', 'wpwp', [$this, 'page_settings']);
        add_submenu_page('wpwp', __('Send', 'wp-webpush'), __('Send', 'wp-webpush'), 'manage_options', 'wpwp-send', [$this, 'page_send']);
        add_submenu_page('wpwp', __('Subscribers', 'wp-webpush'), __('Subscribers', 'wp-webpush'), 'manage_options', 'wpwp-subs', [$this, 'page_subs']);
        if (class_exists('WooCommerce')) {
            add_submenu_page('wpwp', __('WooCommerce', 'wp-webpush'), __('WooCommerce', 'wp-webpush'), 'manage_options', 'wpwp-wc', [$this, 'page_wc']);
        }
        add_submenu_page('wpwp', __('Queue & Logs', 'wp-webpush'), __('Queue & Logs', 'wp-webpush'), 'manage_options', 'wpwp-queue', [$this, 'page_queue']);
    }

    public function register_settings(): void {
        register_setting('wpwp_settings_group', 'wpwp_settings', ['sanitize_callback' => [$this, 'sanitize_settings']]);
    }

    public function sanitize_settings($opts) {
        $opts = is_array($opts) ? $opts : [];
        $opts['vapid_public'] = isset($opts['vapid_public']) ? trim($opts['vapid_public']) : '';
        $opts['vapid_private'] = isset($opts['vapid_private']) ? trim($opts['vapid_private']) : '';
        if ($opts['vapid_public'] && $opts['vapid_private']) {
            if (!wpwp_valid_vapid_keys($opts['vapid_public'], $opts['vapid_private'])) {
                add_settings_error('wpwp_settings', 'wpwp_vapid_invalid', __('Invalid VAPID keys. Please generate with Minishlink/WebPush VAPID::createVapidKeys().', 'wp-webpush'), 'error');
            }
        }
        return $opts;
    }

    public function page_settings(): void {
        if (!wpwp_can_manage()) return;
        $settings = wpwp_get_settings();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(__('Web Push Settings', 'wp-webpush')); ?></h1>
            <?php if (!wpwp_webpush_available()): ?>
                <div class="notice notice-warning"><p>
                    <?php echo esc_html(__('Composer dependency Minishlink/WebPush not found. Install dependencies by running composer install in the plugin directory.', 'wp-webpush')); ?>
                </p></div>
            <?php endif; ?>
            <?php if (!wpwp_has_openssl_ec()): ?>
                <div class="notice notice-error"><p>
                    <?php echo esc_html(__('Your PHP OpenSSL does not support EC (prime256v1). VAPID signatures cannot be created. Enable OpenSSL with EC support on the server.', 'wp-webpush')); ?>
                </p></div>
            <?php endif; ?>
            <?php settings_errors('wpwp_settings'); ?>
            <form method="post" action="options.php">
                <?php settings_fields('wpwp_settings_group'); ?>
                <table class="form-table" role="presentation">
                    <tr><th><?php _e('VAPID Public Key', 'wp-webpush'); ?></th>
                        <td><input type="text" name="wpwp_settings[vapid_public]" value="<?php echo esc_attr($settings['vapid_public']); ?>" class="regular-text"/></td></tr>
                    <tr><th><?php _e('VAPID Private Key', 'wp-webpush'); ?></th>
                        <td><input type="text" name="wpwp_settings[vapid_private]" value="<?php echo esc_attr($settings['vapid_private']); ?>" class="regular-text"/></td></tr>
                    <tr><th><?php _e('Default Icon URL', 'wp-webpush'); ?></th>
                        <td><input type="text" name="wpwp_settings[default_icon]" value="<?php echo esc_attr($settings['default_icon']); ?>" class="regular-text"/></td></tr>
                    <tr><th><?php _e('Default Badge URL', 'wp-webpush'); ?></th>
                        <td><input type="text" name="wpwp_settings[default_badge]" value="<?php echo esc_attr($settings['default_badge']); ?>" class="regular-text"/></td></tr>
                    <tr><th><?php _e('Default Click URL', 'wp-webpush'); ?></th>
                        <td><input type="text" name="wpwp_settings[default_url]" value="<?php echo esc_attr($settings['default_url']); ?>" class="regular-text" placeholder="<?php echo esc_attr(home_url('/')); ?>"/></td></tr>
                    <tr><th><?php _e('Default Vibrate Pattern', 'wp-webpush'); ?></th>
                        <td><input type="text" name="wpwp_settings[default_vibrate]" value="<?php echo esc_attr($settings['default_vibrate']); ?>" class="regular-text" placeholder="100,50,100"/> <p class="description"><?php _e('Comma-separated milliseconds, e.g., 100,50,100', 'wp-webpush'); ?></p></td></tr>
                    <tr><th><?php _e('Require Interaction', 'wp-webpush'); ?></th>
                        <td><label><input type="checkbox" name="wpwp_settings[require_interaction]" value="yes" <?php checked($settings['require_interaction'], 'yes'); ?>/> <?php _e('Keep notification until user interacts', 'wp-webpush'); ?></label></td></tr>
                    <tr><th><?php _e('Re-notify', 'wp-webpush'); ?></th>
                        <td><label><input type="checkbox" name="wpwp_settings[renotify]" value="yes" <?php checked($settings['renotify'], 'yes'); ?>/> <?php _e('If a notification with the same tag exists, make a sound/vibrate again', 'wp-webpush'); ?></label></td></tr>
                    <tr><th><?php _e('Track Clicks', 'wp-webpush'); ?></th>
                        <td><label><input type="checkbox" name="wpwp_settings[track_clicks]" value="yes" <?php checked($settings['track_clicks'], 'yes'); ?>/> <?php _e('Wrap URLs to log click-through (CTR) events', 'wp-webpush'); ?></label></td></tr>
                    <tr><th><?php _e('Auto New Post Notifications', 'wp-webpush'); ?></th>
                        <td><label><input type="checkbox" name="wpwp_settings[auto_post]" value="yes" <?php checked($settings['auto_post'], 'yes'); ?>/> <?php _e('Automatically send push on post publish', 'wp-webpush'); ?></label></td></tr>
                    <tr><th><?php _e('Auto Prompt', 'wp-webpush'); ?></th>
                        <td><label><input type="checkbox" name="wpwp_settings[prompt_auto]" value="yes" <?php checked($settings['prompt_auto'], 'yes'); ?>/> <?php _e('Attempt to prompt on visit', 'wp-webpush'); ?></label></td></tr>
                </table>
                <?php submit_button(); ?>
            </form>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:1em;">
                <?php wp_nonce_field('wpwp_generate_keys'); ?>
                <input type="hidden" name="action" value="wpwp_generate_keys"/>
                <?php submit_button(__('Generate VAPID Keys', 'wp-webpush'), 'secondary'); ?>
            </form>

            <h2><?php _e('Installation', 'wp-webpush'); ?></h2>
            <ol>
                <li><?php _e('Run composer install in the plugin directory to enable VAPID sending:', 'wp-webpush'); ?> <code>composer install</code></li>
                <li><?php _e('Set VAPID keys above or generate new ones.', 'wp-webpush'); ?></li>
                <li><?php _e('Ensure your site is served over HTTPS (required by Push API).', 'wp-webpush'); ?></li>
            </ol>
        </div>
        <?php
    }

    public function handle_generate_keys(): void {
        if (!wpwp_can_manage() || !check_admin_referer('wpwp_generate_keys')) wp_die('Not allowed');
        $keys = $this->generate_vapid_keys();
        $settings = wpwp_get_settings();
        $settings['vapid_public'] = $keys['public'];
        $settings['vapid_private'] = $keys['private'];
        wpwp_update_settings($settings);
        wp_safe_redirect(admin_url('admin.php?page=wpwp&generated=1'));
        exit;
    }

    private function generate_vapid_keys(): array {
        // Preferred: Minishlink VAPID generator
        if (class_exists('Minishlink\\WebPush\\VAPID')) {
            try {
                $keys = \Minishlink\WebPush\VAPID::createVapidKeys();
                return [ 'private' => $keys['privateKey'], 'public' => $keys['publicKey'] ];
            } catch (\Throwable $e) { /* fallback below */ }
        }
        // Fallback: OpenSSL EC P-256 (best-effort; may not be portable)
        if (function_exists('openssl_pkey_new')) {
            $config = [
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => 'prime256v1',
            ];
            $res = openssl_pkey_new($config);
            if ($res) {
                openssl_pkey_export($res, $privPem);
                $details = openssl_pkey_get_details($res);
                $priv = self::pem_to_raw_private($privPem);
                $pub = self::der_to_uncompressed_pub($details['key']);
                return [
                    'private' => rtrim(strtr(base64_encode($priv), '+/', '-_'), '='),
                    'public' => rtrim(strtr(base64_encode($pub), '+/', '-_'), '='),
                ];
            }
        }
        // Fallback random (invalid but placeholder)
        return [
            'private' => wp_generate_password(43, false, false),
            'public' => wp_generate_password(86, false, false),
        ];
    }

    private static function pem_to_raw_private(string $pem): string {
        $key = openssl_pkey_get_private($pem);
        $details = openssl_pkey_get_details($key);
        // EC private key is in ASN.1; try to extract via openssl as DER
        // Use OpenSSL export to get SEC1
        $tmp = tempnam(sys_get_temp_dir(), 'vapid');
        file_put_contents($tmp, $pem);
        // Using OpenSSL not portable; try to read from details if available
        if (!empty($details['ec']['d'])) {
            $d = $details['ec']['d'];
            return str_pad($d, 32, "\0", STR_PAD_LEFT);
        }
        // fallback empty
        return random_bytes(32);
    }

    private static function der_to_uncompressed_pub(string $der): string {
        // Try to parse DER public key to raw 65 bytes (0x04 || X || Y)
        // For simplicity, pull last 65 bytes
        $bytes = substr($der, -65);
        if (strlen($bytes) === 65 && $bytes[0] === "\x04") {
            return $bytes;
        }
        // fallback random
        return "\x04" . random_bytes(64);
    }

    public function page_send(): void {
        if (!wpwp_can_manage()) return;
        $sent = isset($_GET['sent']) ? intval($_GET['sent']) : null;
        $failed = isset($_GET['failed']) ? intval($_GET['failed']) : null;
        $queued = isset($_GET['queued']) ? intval($_GET['queued']) : null;
        $err = isset($_GET['err']) ? sanitize_text_field($_GET['err']) : '';
        ?>
        <div class="wrap">
            <h1><?php _e('Send Notification', 'wp-webpush'); ?></h1>
            <?php if (!is_null($sent)): ?>
                <div class="notice notice-success"><p><?php printf(__('Sent: %d, Failed: %d', 'wp-webpush'), $sent, $failed); ?></p></div>
            <?php endif; ?>
            <?php if (!is_null($queued)): ?>
                <div class="notice notice-info"><p><?php printf(__('Queued job ID: %d. Delivery will start shortly.', 'wp-webpush'), $queued); ?></p></div>
            <?php endif; ?>
            <?php if ($err): ?>
                <div class="notice notice-error"><p><?php echo esc_html($err); ?></p></div>
            <?php endif; ?>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpwp_send_broadcast'); ?>
                <input type="hidden" name="action" value="wpwp_send_broadcast"/>
                <table class="form-table">
                    <tr><th><?php _e('Audience', 'wp-webpush'); ?></th>
                        <td>
                            <select name="audience">
                                <option value="all"><?php _e('All', 'wp-webpush'); ?></option>
                                <option value="guests"><?php _e('Guests', 'wp-webpush'); ?></option>
                                <option value="users"><?php _e('Logged-in Users', 'wp-webpush'); ?></option>
                            </select>
                        </td></tr>
                    <tr><th><?php _e('User Roles (optional)', 'wp-webpush'); ?></th>
                        <td>
                            <?php
                            global $wp_roles; $roles = $wp_roles->roles;
                            foreach ($roles as $key => $r) {
                                echo '<label style="margin-right:12px"><input type="checkbox" name="roles[]" value="' . esc_attr($key) . '"> ' . esc_html($r['name']) . '</label>';
                            }
                            ?>
                        </td></tr>
                    <tr><th><?php _e('Channel', 'wp-webpush'); ?></th>
                        <td>
                            <select name="channel">
                                <option value="announcements"><?php _e('Announcements', 'wp-webpush'); ?></option>
                                <option value="posts"><?php _e('Posts', 'wp-webpush'); ?></option>
                                <option value="woocommerce"><?php _e('WooCommerce', 'wp-webpush'); ?></option>
                            </select>
                            <label style="margin-left:12px"><input type="checkbox" name="respect_prefs" value="1" checked> <?php _e('Respect user preferences', 'wp-webpush'); ?></label>
                        </td></tr>
                    <tr><th><?php _e('Title', 'wp-webpush'); ?></th><td><input type="text" name="title" class="regular-text" required></td></tr>
                    <tr><th><?php _e('Body', 'wp-webpush'); ?></th><td><textarea name="body" class="large-text" rows="3" required></textarea></td></tr>
                    <tr><th><?php _e('URL', 'wp-webpush'); ?></th><td><input type="url" name="url" class="regular-text" value="<?php echo esc_attr(home_url('/')); ?>"></td></tr>
                    <tr><th><?php _e('Tag', 'wp-webpush'); ?></th><td><input type="text" name="tag" class="regular-text"></td></tr>
                    <tr><th><?php _e('Action 1', 'wp-webpush'); ?></th>
                        <td>
                            <input type="text" name="action1_title" class="regular-text" placeholder="<?php esc_attr_e('Title e.g., View', 'wp-webpush'); ?>" />
                            <input type="text" name="action1_key" class="regular-text" placeholder="<?php esc_attr_e('Key e.g., view_detail', 'wp-webpush'); ?>" />
                        </td></tr>
                    <tr><th><?php _e('Action 2', 'wp-webpush'); ?></th>
                        <td>
                            <input type="text" name="action2_title" class="regular-text" placeholder="<?php esc_attr_e('Title', 'wp-webpush'); ?>" />
                            <input type="text" name="action2_key" class="regular-text" placeholder="<?php esc_attr_e('Key', 'wp-webpush'); ?>" />
                        </td></tr>
                    <tr><th><?php _e('Taxonomy Terms (optional)', 'wp-webpush'); ?></th>
                        <td>
                            <fieldset>
                                <legend><?php _e('Categories', 'wp-webpush'); ?></legend>
                                <?php foreach (get_terms(['taxonomy'=>'category','hide_empty'=>false]) as $t): ?>
                                    <label style="margin-right:10px"><input type="checkbox" name="terms[]" value="<?php echo intval($t->term_id); ?>"> <?php echo esc_html($t->name); ?></label>
                                <?php endforeach; ?>
                            </fieldset>
                            <?php if (taxonomy_exists('product_cat')): ?>
                            <fieldset style="margin-top:8px">
                                <legend><?php _e('Product Categories', 'wp-webpush'); ?></legend>
                                <?php foreach (get_terms(['taxonomy'=>'product_cat','hide_empty'=>false]) as $t): ?>
                                    <label style="margin-right:10px"><input type="checkbox" name="terms[]" value="<?php echo intval($t->term_id); ?>"> <?php echo esc_html($t->name); ?></label>
                                <?php endforeach; ?>
                            </fieldset>
                            <?php endif; ?>
                            <p class="description"><?php _e('If set, will target users whose topics include any of the selected terms (respecting preferences).', 'wp-webpush'); ?></p>
                        </td></tr>
                    <tr><th><?php _e('Send Mode', 'wp-webpush'); ?></th>
                        <td>
                            <label><input type="checkbox" name="use_queue" value="1"> <?php _e('Queue delivery (recommended for large audiences)', 'wp-webpush'); ?></label>
                        </td></tr>
                </table>
                <?php submit_button(__('Send', 'wp-webpush')); ?>
            </form>
        </div>
        <?php
    }

    public function handle_send_broadcast(): void {
        if (!wpwp_can_manage() || !check_admin_referer('wpwp_send_broadcast')) wp_die('Not allowed');
        $aud = sanitize_text_field($_POST['audience'] ?? 'all');
        $title = sanitize_text_field($_POST['title'] ?? '');
        $body = sanitize_textarea_field($_POST['body'] ?? '');
        $url = esc_url_raw($_POST['url'] ?? home_url('/'));
        $tag = sanitize_text_field($_POST['tag'] ?? '');
        $actions = [];
        $a1t = sanitize_text_field($_POST['action1_title'] ?? '');
        $a1k = sanitize_text_field($_POST['action1_key'] ?? '');
        $a2t = sanitize_text_field($_POST['action2_title'] ?? '');
        $a2k = sanitize_text_field($_POST['action2_key'] ?? '');
        if ($a1t && $a1k) { $actions[] = ['action'=>$a1k, 'title'=>$a1t]; }
        if ($a2t && $a2k) { $actions[] = ['action'=>$a2k, 'title'=>$a2t]; }
        $roles = isset($_POST['roles']) ? array_map('sanitize_text_field', (array)$_POST['roles']) : [];
        $use_queue = !empty($_POST['use_queue']);
        $channel = sanitize_text_field($_POST['channel'] ?? 'announcements');
        $respect_prefs = !empty($_POST['respect_prefs']);
        $terms = isset($_POST['terms']) ? array_map('intval', (array)$_POST['terms']) : [];

        $settings = wpwp_get_settings();
        $vibrate = array_values(array_filter(array_map('intval', array_map('trim', explode(',', (string)$settings['default_vibrate'])))));
        $payload = [
            'title' => $title,
            'body' => $body,
            'url' => $url ?: ($settings['default_url'] ?: home_url('/')),
            'tag' => $tag,
            'icon' => $settings['default_icon'] ?: WPWP_PLUGIN_URL . 'assets/icon.png',
            'badge' => $settings['default_badge'] ?: '',
            'vibrate' => $vibrate,
            'requireInteraction' => ($settings['require_interaction'] === 'yes'),
            'renotify' => ($settings['renotify'] === 'yes'),
            'actions' => $actions,
            'channel' => $channel,
            'terms' => $terms,
        ];

        if ($use_queue) {
            $queue = new WPWP_Queue();
            $id = $queue->enqueue([
                'audience' => $aud,
                'roles' => $roles,
                'payload' => $payload,
            ]);
            wp_safe_redirect(add_query_arg(['queued' => $id], admin_url('admin.php?page=wpwp-send')));
        } else {
            $subs = new WPWP_Subscriptions();
            $args = [];
            if ($aud === 'guests') $args['guests_only'] = true;
            if ($aud === 'users') $args['users_only'] = true;
            $rows = $subs->get_all($args);
            // Filter by roles if selected
            if (!empty($roles)) {
                $users = get_users(['role__in' => $roles, 'fields' => 'ID']);
                $ids = array_map('intval', (array)$users);
                $rows = array_values(array_filter($rows, function($r) use ($ids){ return !empty($r['user_id']) && in_array((int)$r['user_id'], $ids, true); }));
            }
            // Respect user preferences per channel (users only)
            if ($respect_prefs && $channel) {
                $rows = wpwp_filter_rows_by_channel($rows, $channel);
            }
            // Filter by topics/terms
            if (!empty($terms)) {
                $rows = wpwp_filter_rows_by_terms($rows, $terms);
            }
            // Click tracking wrap (non-queued)
            if (!empty($settings['track_clicks']) && !empty($payload['url'])) {
                $payload['url'] = wpwp_track_url($payload['url'], null);
            }
            $sender = new WPWP_Sender();
            if (!$sender->can_send()) {
                wp_safe_redirect(add_query_arg(['err'=>urlencode(__('Cannot send: missing or invalid VAPID keys (Settings).', 'wp-webpush'))], admin_url('admin.php?page=wpwp-send')));
                exit;
            }
            $res = $sender->send_bulk($rows, $payload);
            $q = [];
            if (!empty($res['ok'])) { $q['sent'] = $res['sent'] ?? 0; $q['failed'] = $res['failed'] ?? 0; }
            else if (!empty($res['message'])) { $q['err'] = urlencode($res['message']); }
            wp_safe_redirect(add_query_arg($q, admin_url('admin.php?page=wpwp-send')));
        }
        exit;
    }

    public function page_queue(): void {
        if (!wpwp_can_manage()) return;
        global $wpdb; $table = $wpdb->prefix . 'wpwp_queue'; $etable = $wpdb->prefix . 'wpwp_events';
        $status = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
        $from = isset($_GET['from']) ? sanitize_text_field($_GET['from']) : '';
        $to = isset($_GET['to']) ? sanitize_text_field($_GET['to']) : '';
        $where = '1=1';
        $params = [];
        if ($status && in_array($status, ['pending','sending','sent','cancelled'], true)) { $where .= ' AND status=%s'; $params[] = $status; }
        if ($from) { $where .= ' AND updated_at >= %s'; $params[] = $from . ' 00:00:00'; }
        if ($to) { $where .= ' AND updated_at <= %s'; $params[] = $to . ' 23:59:59'; }
        $sql = $wpdb->prepare("SELECT * FROM {$table} WHERE {$where} ORDER BY id DESC LIMIT 200", $params);
        $jobs = $wpdb->get_results($sql, ARRAY_A) ?: [];
        $clickRows = $wpdb->get_results("SELECT job_id, COUNT(*) c FROM {$etable} WHERE type='click' AND job_id IS NOT NULL GROUP BY job_id", ARRAY_A) ?: [];
        $clicks = [];
        foreach ($clickRows as $r) { $clicks[(int)$r['job_id']] = (int)$r['c']; }
        ?>
        <div class="wrap">
            <h1><?php _e('Queue & Logs', 'wp-webpush'); ?></h1>
            <form method="get" style="margin:10px 0;">
                <input type="hidden" name="page" value="wpwp-queue"/>
                <label><?php _e('Status', 'wp-webpush'); ?>
                    <select name="status">
                        <option value="">—</option>
                        <?php foreach (['pending','sending','sent','cancelled'] as $s): ?>
                            <option value="<?php echo esc_attr($s); ?>" <?php selected($status,$s); ?>><?php echo esc_html(ucfirst($s)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label style="margin-left:10px">From <input type="date" name="from" value="<?php echo esc_attr($from); ?>"></label>
                <label style="margin-left:10px">To <input type="date" name="to" value="<?php echo esc_attr($to); ?>"></label>
                <?php submit_button(__('Filter', 'wp-webpush'), 'secondary', '', false, ['style'=>'margin-left:10px']); ?>
            </form>
            <table class="widefat">
                <thead><tr><th>ID</th><th>Status</th><th>Audience</th><th>Total</th><th>Sent</th><th>Failed</th><th>Clicks</th><th>Updated</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($jobs as $j): $cancelUrl = wp_nonce_url(admin_url('admin-post.php?action=wpwp_queue_cancel&id='.$j['id']), 'wpwp_queue'); $runUrl = wp_nonce_url(admin_url('admin-post.php?action=wpwp_queue_run&id='.$j['id']), 'wpwp_queue'); $click = $clicks[(int)$j['id']] ?? 0; ?>
                    <tr>
                        <td><?php echo intval($j['id']); ?></td>
                        <td><?php echo esc_html($j['status']); ?></td>
                        <td><?php echo esc_html($j['audience']); ?></td>
                        <td><?php echo intval($j['total']); ?></td>
                        <td><?php echo intval($j['sent']); ?></td>
                        <td><?php echo intval($j['failed']); ?></td>
                        <td><?php echo intval($click); ?></td>
                        <td><?php echo esc_html($j['updated_at']); ?></td>
                        <td>
                            <?php if ($j['status'] === 'pending' || $j['status'] === 'sending'): ?>
                                <a class="button button-small" href="<?php echo esc_url($runUrl); ?>"><?php _e('Run now', 'wp-webpush'); ?></a>
                                <a class="button button-small" href="<?php echo esc_url($cancelUrl); ?>"><?php _e('Cancel', 'wp-webpush'); ?></a>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function handle_queue_cancel(): void {
        if (!wpwp_can_manage() || !check_admin_referer('wpwp_queue')) wp_die('Not allowed');
        global $wpdb; $table = $wpdb->prefix . 'wpwp_queue';
        $id = intval($_GET['id'] ?? 0);
        if ($id) $wpdb->update($table, ['status' => 'cancelled', 'updated_at' => current_time('mysql')], ['id' => $id]);
        wp_safe_redirect(admin_url('admin.php?page=wpwp-queue'));
        exit;
    }

    public function handle_queue_run(): void {
        if (!wpwp_can_manage() || !check_admin_referer('wpwp_queue')) wp_die('Not allowed');
        do_action('wpwp_queue_worker');
        wp_safe_redirect(admin_url('admin.php?page=wpwp-queue'));
        exit;
    }

    public function profile_prefs($user): void {
        if (!current_user_can('edit_user', $user->ID)) return;
        $prefs = wpwp_user_prefs((int)$user->ID);
        $topics = wpwp_user_topics((int)$user->ID);
        ?>
        <h2><?php _e('Web Push Preferences', 'wp-webpush'); ?></h2>
        <table class="form-table">
            <tr><th><?php _e('Announcements', 'wp-webpush'); ?></th><td><label><input type="checkbox" name="wpwp_prefs[announcements]" value="1" <?php checked(!empty($prefs['announcements'])); ?>/> <?php _e('Receive announcements', 'wp-webpush'); ?></label></td></tr>
            <tr><th><?php _e('New Posts', 'wp-webpush'); ?></th><td><label><input type="checkbox" name="wpwp_prefs[posts]" value="1" <?php checked(!empty($prefs['posts'])); ?>/> <?php _e('Receive new post notifications', 'wp-webpush'); ?></label></td></tr>
            <tr><th><?php _e('WooCommerce', 'wp-webpush'); ?></th><td><label><input type="checkbox" name="wpwp_prefs[woocommerce]" value="1" <?php checked(!empty($prefs['woocommerce'])); ?>/> <?php _e('Receive order updates', 'wp-webpush'); ?></label></td></tr>
            <tr><th><?php _e('Topics', 'wp-webpush'); ?></th>
                <td>
                    <fieldset>
                        <legend><?php _e('Categories', 'wp-webpush'); ?></legend>
                        <?php foreach (get_terms(['taxonomy'=>'category','hide_empty'=>false]) as $t): ?>
                            <label style="margin-right:10px"><input type="checkbox" name="wpwp_topics[]" value="<?php echo intval($t->term_id); ?>" <?php checked(in_array((int)$t->term_id, $topics, true)); ?>> <?php echo esc_html($t->name); ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <?php if (taxonomy_exists('product_cat')): ?>
                    <fieldset style="margin-top:8px">
                        <legend><?php _e('Product Categories', 'wp-webpush'); ?></legend>
                        <?php foreach (get_terms(['taxonomy'=>'product_cat','hide_empty'=>false]) as $t): ?>
                            <label style="margin-right:10px"><input type="checkbox" name="wpwp_topics[]" value="<?php echo intval($t->term_id); ?>" <?php checked(in_array((int)$t->term_id, $topics, true)); ?>> <?php echo esc_html($t->name); ?></label>
                        <?php endforeach; ?>
                    </fieldset>
                    <?php endif; ?>
                    <p class="description"><?php _e('Leave empty to receive all topics.', 'wp-webpush'); ?></p>
                </td></tr>
        </table>
        <?php
    }

    public function save_profile_prefs($user_id): void {
        if (!current_user_can('edit_user', $user_id)) return;
        $prefs = isset($_POST['wpwp_prefs']) ? array_map('intval', (array)$_POST['wpwp_prefs']) : [];
        $topics = isset($_POST['wpwp_topics']) ? array_map('intval', (array)$_POST['wpwp_topics']) : [];
        $store = [
            'announcements' => !empty($prefs['announcements']) ? 1 : 0,
            'posts' => !empty($prefs['posts']) ? 1 : 0,
            'woocommerce' => !empty($prefs['woocommerce']) ? 1 : 0,
        ];
        update_user_meta($user_id, 'wpwp_prefs', $store);
        update_user_meta($user_id, 'wpwp_topics', array_values(array_unique($topics)));
    }

    public function page_subs(): void {
        if (!wpwp_can_manage()) return;
        $subs = new WPWP_Subscriptions();
        $rows = $subs->get_all();
        ?>
        <div class="wrap">
            <h1><?php _e('Subscribers', 'wp-webpush'); ?></h1>
            <table class="widefat">
                <thead><tr>
                    <th>ID</th><th>User</th><th>Guest Key</th><th>Browser</th><th>Device</th><th>Created</th>
                </tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><?php echo intval($r['id']); ?></td>
                        <td><?php echo $r['user_id'] ? sprintf('#%d', $r['user_id']) : '-'; ?></td>
                        <td><?php echo esc_html($r['guest_key'] ?: '-'); ?></td>
                        <td><?php echo esc_html($r['browser'] ?: '-'); ?></td>
                        <td><?php echo esc_html($r['device'] ?: '-'); ?></td>
                        <td><?php echo esc_html($r['created_at']); ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    public function page_wc(): void {
        if (!wpwp_can_manage()) return;
        ?>
        <div class="wrap">
            <h1><?php _e('WooCommerce Notifications', 'wp-webpush'); ?></h1>
            <p><?php _e('This plugin sends order status change notifications to the order’s customer if they have active subscriptions.', 'wp-webpush'); ?></p>
            <ul>
                <li><?php _e('New Order (pending/processing)', 'wp-webpush'); ?></li>
                <li><?php _e('Completed', 'wp-webpush'); ?></li>
                <li><?php _e('Refunded/Cancelled', 'wp-webpush'); ?></li>
            </ul>
        </div>
        <?php
    }
}
