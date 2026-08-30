<?php
/**
 * Plugin Name: Task & Earn Manager
 * Description: A complete task management system integrated with MyCred for WordPress.
 * Version: 1.0.0
 * Author: Task Manager Team
 * Text Domain: tem
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

define('TEM_VERSION', '1.0.0');
define('TEM_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('TEM_PLUGIN_URL', plugin_dir_url(__FILE__));
define('TEM_TABLE_TASKS', 'tem_tasks');
define('TEM_TABLE_SUBMISSIONS', 'tem_submissions');
define('TEM_TABLE_LOGS', 'tem_logs');

/**
 * Class Task_Earn_Manager
 * Main plugin class.
 */
class Task_Earn_Manager {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->includes();
        $this->init_hooks();
    }

    private function includes() {
        require_once TEM_PLUGIN_DIR . 'includes/class-tem-database.php';
        require_once TEM_PLUGIN_DIR . 'includes/class-tem-admin.php';
        require_once TEM_PLUGIN_DIR . 'includes/class-tem-frontend.php';
        require_once TEM_PLUGIN_DIR . 'includes/class-tem-mycred.php';
        require_once TEM_PLUGIN_DIR . 'includes/class-tem-ajax.php';
    }

    private function init_hooks() {
        register_activation_hook(__FILE__, ['TEM_Database', 'activate']);
        register_deactivation_hook(__FILE__, ['TEM_Database', 'deactivate']);

        add_action('init', [$this, 'load_plugin']);
        add_action('admin_notices', [$this, 'mycred_missing_notice']);
    }

    public function load_plugin() {
        TEM_Database::get_instance();
        TEM_Admin::get_instance();
        TEM_Frontend::get_instance();
        TEM_MyCred::get_instance();
        TEM_Ajax::get_instance();
    }

    public function mycred_missing_notice() {
        if (!function_exists('mycred_add')) {
            echo '<div class="notice notice-warning"><p><strong>Task & Earn Manager:</strong> MyCred plugin is not active. Please install and activate MyCred for full functionality.</p></div>';
        }
    }
}

Task_Earn_Manager::get_instance();
