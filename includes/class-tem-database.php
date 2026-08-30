<?php
/**
 * Database Handler
 */
class TEM_Database {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public static function activate() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();

        $tasks_table = $wpdb->prefix . TEM_TABLE_TASKS;
        $submissions_table = $wpdb->prefix . TEM_TABLE_SUBMISSIONS;
        $logs_table = $wpdb->prefix . TEM_TABLE_LOGS;

        $sql_tasks = "CREATE TABLE IF NOT EXISTS $tasks_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            title varchar(255) NOT NULL,
            description longtext,
            reward_points int(11) NOT NULL DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'pending',
            created_by bigint(20) unsigned NOT NULL,
            max_submissions int(11) NOT NULL DEFAULT 1,
            current_submissions int(11) NOT NULL DEFAULT 0,
            deadline datetime DEFAULT NULL,
            requirements text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_by (created_by)
        ) $charset_collate;";

        $sql_submissions = "CREATE TABLE IF NOT EXISTS $submissions_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            task_id bigint(20) unsigned NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            proof_text longtext,
            proof_attachments longtext,
            submitted_at datetime DEFAULT CURRENT_TIMESTAMP,
            reviewed_at datetime DEFAULT NULL,
            reviewed_by bigint(20) unsigned DEFAULT NULL,
            review_notes text,
            points_awarded int(11) DEFAULT 0,
            PRIMARY KEY (id),
            KEY task_id (task_id),
            KEY user_id (user_id),
            KEY status (status)
        ) $charset_collate;";

        $sql_logs = "CREATE TABLE IF NOT EXISTS $logs_table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            action varchar(50) NOT NULL,
            object_id bigint(20) unsigned DEFAULT NULL,
            details text,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY user_id (user_id),
            KEY action (action)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql_tasks);
        dbDelta($sql_submissions);
        dbDelta($sql_logs);

        update_option('tem_db_version', TEM_VERSION);
    }

    public static function deactivate() {
        // Cleanup if needed. Keeping data safe by default.
    }

    public static function get_tasks_table() {
        global $wpdb;
        return $wpdb->prefix . TEM_TABLE_TASKS;
    }

    public static function get_submissions_table() {
        global $wpdb;
        return $wpdb->prefix . TEM_TABLE_SUBMISSIONS;
    }

    public static function get_logs_table() {
        global $wpdb;
        return $wpdb->prefix . TEM_TABLE_LOGS;
    }
}
