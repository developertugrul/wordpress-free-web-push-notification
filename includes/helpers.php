<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Get plugin option array
 * @return array
 */
function wpwp_get_settings(): array {
    $defaults = [
        'vapid_public' => '',
        'vapid_private' => '',
        'default_icon' => '',
        'default_badge' => '',
        'default_url' => '',
        'default_vibrate' => '100,50,100',
        'require_interaction' => 'no',
        'renotify' => 'no',
        'track_clicks' => 'no',
        'auto_post' => 'yes',
        'prompt_auto' => 'yes', // attempt to prompt automatically
        'enabled' => 'yes',
        'wc_enabled' => 'yes',
    ];
    return wp_parse_args(get_option('wpwp_settings', []), $defaults);
}

/**
 * Update settings
 */
function wpwp_update_settings(array $settings): void {
    update_option('wpwp_settings', $settings);
}

/**
 * Generate a random guest key and set cookie
 */
function wpwp_get_or_set_guest_key(): string {
    $cookie = 'wpwp_guest';
    if (!empty($_COOKIE[$cookie])) {
        return sanitize_text_field($_COOKIE[$cookie]);
    }
    $key = wp_generate_uuid4();
    // 1 year
    setcookie($cookie, $key, time() + 31536000, COOKIEPATH, COOKIE_DOMAIN);
    $_COOKIE[$cookie] = $key;
    return $key;
}

/**
 * Check if Minishlink WebPush is available
 */
function wpwp_webpush_available(): bool {
    return class_exists('Minishlink\\WebPush\\WebPush');
}

/**
 * Simple capability wrapper
 */
function wpwp_can_manage(): bool {
    return current_user_can('manage_options');
}

function wpwp_has_openssl_ec(): bool {
    if (!function_exists('openssl_pkey_new')) return false;
    $res = @openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    if (!$res) return false;
    $ok = openssl_pkey_export($res, $pem);
    return (bool)$ok;
}

function wpwp_b64url_to_bin(string $s): string {
    $s = strtr($s, '-_', '+/');
    $pad = strlen($s) % 4; if ($pad) { $s .= str_repeat('=', 4 - $pad); }
    $bin = base64_decode($s, true);
    return $bin === false ? '' : $bin;
}

function wpwp_valid_vapid_keys(string $pub, string $priv): bool {
    $pb = wpwp_b64url_to_bin(trim($pub));
    $pr = wpwp_b64url_to_bin(trim($priv));
    return (strlen($pb) === 65 && strlen($pr) === 32);
}

/**
 * Notification channels helper
 */
function wpwp_channel_keys(): array {
    return ['announcements','posts','woocommerce'];
}

/**
 * Get user preferences; defaults enabled for all channels
 */
function wpwp_user_prefs(int $user_id): array {
    $prefs = get_user_meta($user_id, 'wpwp_prefs', true);
    if (!is_array($prefs)) $prefs = [];
    $out = [];
    foreach (wpwp_channel_keys() as $key) {
        $out[$key] = array_key_exists($key, $prefs) ? (int)!empty($prefs[$key]) : 1;
    }
    return $out;
}

/**
 * Check if user allows a channel
 */
function wpwp_user_pref_allows(int $user_id, string $channel): bool {
    $prefs = wpwp_user_prefs($user_id);
    return !empty($prefs[$channel]);
}

/**
 * Filter subscription rows by channel preferences
 */
function wpwp_filter_rows_by_channel(array $rows, string $channel): array {
    return array_values(array_filter($rows, function($r) use ($channel){
        if (empty($r['user_id'])) return true; // guests allowed by default
        return wpwp_user_pref_allows((int)$r['user_id'], $channel);
    }));
}

/** Topics (taxonomy terms) **/
function wpwp_user_topics(int $user_id): array {
    $topics = get_user_meta($user_id, 'wpwp_topics', true);
    if (!is_array($topics)) $topics = [];
    return array_values(array_unique(array_map('intval', $topics)));
}

function wpwp_user_allows_terms(int $user_id, array $term_ids): bool {
    $user_terms = wpwp_user_topics($user_id);
    if (empty($user_terms)) return true; // no selection means all
    foreach ($term_ids as $tid) { if (in_array((int)$tid, $user_terms, true)) return true; }
    return false;
}

function wpwp_filter_rows_by_terms(array $rows, array $term_ids): array {
    $term_ids = array_values(array_unique(array_map('intval', $term_ids)));
    if (empty($term_ids)) return $rows;
    return array_values(array_filter($rows, function($r) use ($term_ids){
        if (empty($r['user_id'])) return true; // guests allowed by default
        return wpwp_user_allows_terms((int)$r['user_id'], $term_ids);
    }));
}

/** Click tracking URL wrapper **/
function wpwp_track_url(string $target_url, ?int $job_id = null): string {
    $u = add_query_arg([
        'wpwp_click' => 1,
        'to' => rawurlencode($target_url),
        'job' => $job_id ? (int)$job_id : 0,
    ], home_url('/'));
    return $u;
}
