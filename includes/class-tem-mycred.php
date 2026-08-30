<?php
/**
 * MyCred Integration Handler
 */
class TEM_MyCred {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('tem_after_submission_approved', [$this, 'award_points'], 10, 3);
    }

    /**
     * Award MyCred points to a user
     *
     * @param int $user_id User to award
     * @param int $points Amount of points
     * @param int $task_id Related task ID
     * @param int $submission_id Related submission ID
     * @return bool|WP_Error
     */
    public function award_points($user_id, $points, $task_id, $submission_id = 0) {
        if (!function_exists('mycred_add')) {
            return new WP_Error('mycred_missing', __('MyCred is not active.', 'tem'));
        }

        $task = $this->get_task($task_id);
        $task_title = $task ? $task->title : __('Unknown Task', 'tem');

        $entry = sprintf(__('Completed task: %s', 'tem'), $task_title);

        $result = mycred_add(
            'tem_task_completion',
            $user_id,
            absint($points),
            $entry,
            $submission_id,
            '',
            'mycred_default'
        );

        if ($result) {
            $this->log_activity($user_id, 'points_awarded', $submission_id, sprintf(
                __('Awarded %d points for task "%s"', 'tem'),
                $points,
                $task_title
            ));
        }

        return $result;
    }

    /**
     * Deduct points from a user
     */
    public function deduct_points($user_id, $points, $reason = '') {
        if (!function_exists('mycred_add')) {
            return new WP_Error('mycred_missing', __('MyCred is not active.', 'tem'));
        }

        $result = mycred_add(
            'tem_deduction',
            $user_id,
            -absint($points),
            $reason ?: __('Points deducted by admin', 'tem'),
            0,
            '',
            'mycred_default'
        );

        return $result;
    }

    /**
     * Get user balance
     */
    public function get_balance($user_id = null) {
        if (!function_exists('mycred_get_users_balance')) {
            return 0;
        }
        $user_id = $user_id ?: get_current_user_id();
        return mycred_get_users_balance($user_id);
    }

    private function get_task($task_id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM " . TEM_Database::get_tasks_table() . " WHERE id = %d",
            $task_id
        ));
    }

    private function log_activity($user_id, $action, $object_id, $details) {
        global $wpdb;
        $wpdb->insert(TEM_Database::get_logs_table(), [
            'user_id'   => $user_id,
            'action'    => $action,
            'object_id' => $object_id,
            'details'   => $details
        ], ['%d', '%s', '%d', '%s']);
    }
}
