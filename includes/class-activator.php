<?php
if (!defined('ABSPATH')) { exit; }

class WPWP_Activator {
    public static function activate(): void {
        global $wpdb;
        $table = $wpdb->prefix . 'wpwp_subscriptions';
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE IF NOT EXISTS $table (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT UNSIGNED NULL,
            guest_key VARCHAR(64) NULL,
            endpoint TEXT NOT NULL,
            p256dh VARCHAR(255) NOT NULL,
            auth VARCHAR(255) NOT NULL,
            content_encoding VARCHAR(20) DEFAULT 'aesgcm',
            browser VARCHAR(50) NULL,
            device VARCHAR(100) NULL,
            status TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY endpoint_idx (endpoint(191)),
            KEY user_idx (user_id),
            KEY guest_idx (guest_key)
        ) $charset;";
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        // Queue table
        $qtable = $wpdb->prefix . 'wpwp_queue';
        $qsql = "CREATE TABLE IF NOT EXISTS $qtable (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            audience VARCHAR(50) NOT NULL DEFAULT 'all',
            roles TEXT NULL,
            user_ids LONGTEXT NULL,
            payload LONGTEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            total INT NOT NULL DEFAULT 0,
            sent INT NOT NULL DEFAULT 0,
            failed INT NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY status_idx (status)
        ) $charset;";
        dbDelta($qsql);

        // Events table (clicks)
        $etable = $wpdb->prefix . 'wpwp_events';
        $esql = "CREATE TABLE IF NOT EXISTS $etable (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_id BIGINT UNSIGNED NULL,
            type VARCHAR(20) NOT NULL,
            target_url TEXT NULL,
            user_id BIGINT UNSIGNED NULL,
            ua TEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY job_idx (job_id),
            KEY type_idx (type)
        ) $charset;";
        dbDelta($esql);

        // Rewrite for service worker
        add_option('wpwp_flush_rewrite', 1);

    }
}
