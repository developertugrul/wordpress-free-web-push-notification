<?php
/**
 * Plugin Name: WP Web Push (VAPID)
 * Description: Web Push notifications for WordPress with guest/user subscriptions, broadcasts, post and WooCommerce events. Uses VAPID via Minishlink/WebPush.
 * Version: 0.1.0
 * Author: Codex Assistant
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Text Domain: wp-webpush
 */

if (!defined('ABSPATH')) { exit; }

define('WPWP_VERSION', '0.1.0');
define('WPWP_PLUGIN_FILE', __FILE__);
define('WPWP_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WPWP_PLUGIN_URL', plugin_dir_url(__FILE__));

// Autoload (Composer) if present
if (file_exists(WPWP_PLUGIN_DIR . 'vendor/autoload.php')) {
    require_once WPWP_PLUGIN_DIR . 'vendor/autoload.php';
}

require_once WPWP_PLUGIN_DIR . 'includes/helpers.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-activator.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-deactivator.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-subscriptions.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-sender.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-queue.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-rest.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-admin.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-woocommerce.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-shortcodes.php';
require_once WPWP_PLUGIN_DIR . 'includes/class-plugin.php';

register_activation_hook(__FILE__, ['WPWP_Activator', 'activate']);
register_deactivation_hook(__FILE__, ['WPWP_Deactivator', 'deactivate']);

function wpwp_run() {
    $plugin = new WPWP_Plugin();
    $plugin->run();
}

wpwp_run();
