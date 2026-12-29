<?php
/**
 * Record of every visit: who opened which member, when, and what was stopped.
 */
if (!defined('ABSPATH')) {
    exit;
}

class DCU_CV_Log {
    const DB_VERSION = '1';

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'dcu_client_view_log';
    }

    public static function maybe_install() {
        if (get_option('dcu_cv_db_version') !== self::DB_VERSION) {
            self::install();
        }
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::table() . " (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            staff_id bigint(20) unsigned NOT NULL,
            member_id bigint(20) unsigned NOT NULL,
            event varchar(20) NOT NULL,
            detail varchar(190) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            PRIMARY KEY  (id),
            KEY staff_id (staff_id),
            KEY member_id (member_id)
        ) " . $wpdb->get_charset_collate() . ';');
        update_option('dcu_cv_db_version', self::DB_VERSION);
    }

    /** @return bool False when the row could not be saved. */
    public static function add($staff_id, $member_id, $event, $detail = '') {
        global $wpdb;
        return (bool) $wpdb->insert(self::table(), [
            'staff_id'   => (int) $staff_id,
            'member_id'  => (int) $member_id,
            'event'      => $event,
            'detail'     => mb_substr($detail, 0, 190),
            'created_at' => current_time('mysql', true),
        ], ['%d', '%d', '%s', '%s', '%s']);
    }

    public static function recent_members($staff_id, $limit) {
        global $wpdb;
        return $wpdb->get_col($wpdb->prepare(
            'SELECT member_id FROM ' . self::table() . " WHERE staff_id = %d AND event = 'start'
             GROUP BY member_id ORDER BY MAX(id) DESC LIMIT %d",
            $staff_id,
            $limit
        ));
    }

    public static function latest($limit = 200) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT %d', $limit));
    }
}
