<?php
/**
 * AJAX Handler
 */
class TEM_Ajax {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Frontend AJAX
        add_action('wp_ajax_tem_create_task', [$this, 'ajax_create_task']);
        add_action('wp_ajax_tem_submit_proof', [$this, 'ajax_submit_proof']);

        // Admin AJAX
        add_action('wp_ajax_tem_review_submission', [$this, 'ajax_review_submission']);
    }

    public function ajax_create_task() {
        check_ajax_referer('tem_frontend_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(__('Please log in.', 'tem'));
        }

        global $wpdb;
        $table = TEM_Database::get_tasks_table();

        $data = [
            'title'           => sanitize_text_field($_POST['title']),
            'description'     => sanitize_textarea_field($_POST['description']),
            'requirements'    => sanitize_textarea_field($_POST['requirements']),
            'reward_points'   => intval($_POST['reward_points']),
            'max_submissions' => intval($_POST['max_submissions']),
            'status'          => 'pending',
            'created_by'      => get_current_user_id(),
        ];

        if (!empty($_POST['deadline'])) {
            $data['deadline'] = sanitize_text_field($_POST['deadline']);
        }

        $wpdb->insert($table, $data, ['%s','%s','%s','%d','%d','%s','%d','%s']);

        if ($wpdb->insert_id) {
            wp_send_json_success(__('Task submitted for approval!', 'tem'));
        } else {
            wp_send_json_error(__('Failed to create task.', 'tem'));
        }
    }

    public function ajax_submit_proof() {
        check_ajax_referer('tem_frontend_nonce', 'nonce');

        if (!is_user_logged_in()) {
            wp_send_json_error(__('Please log in.', 'tem'));
        }

        $task_id = intval($_POST['task_id']);
        $user_id = get_current_user_id();

        global $wpdb;
        $tasks_table = TEM_Database::get_tasks_table();
        $sub_table = TEM_Database::get_submissions_table();

        // Verify task exists and is active
        $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM $tasks_table WHERE id = %d AND status = 'active'", $task_id));
        if (!$task) {
            wp_send_json_error(__('Task not available.', 'tem'));
        }

        // Check if already submitted
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $sub_table WHERE task_id = %d AND user_id = %d",
            $task_id, $user_id
        ));
        if ($existing) {
            wp_send_json_error(__('You have already submitted this task.', 'tem'));
        }

        // Check max submissions
        if ($task->current_submissions >= $task->max_submissions) {
            wp_send_json_error(__('This task is full.', 'tem'));
        }

        // Handle file uploads
        $attachments = [];
        if (!empty($_FILES['proof_files'])) {
            require_once(ABSPATH . 'wp-admin/includes/image.php');
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            require_once(ABSPATH . 'wp-admin/includes/media.php');

            $files = $_FILES['proof_files'];
            foreach ($files['name'] as $key => $value) {
                if ($files['name'][$key]) {
                    $file = [
                        'name'     => $files['name'][$key],
                        'type'     => $files['type'][$key],
                        'tmp_name' => $files['tmp_name'][$key],
                        'error'    => $files['error'][$key],
                        'size'     => $files['size'][$key]
                    ];
                    $_FILES['tem_upload'] = $file;
                    $attach_id = media_handle_upload('tem_upload', 0);
                    if (!is_wp_error($attach_id)) {
                        $attachments[] = $attach_id;
                    }
                }
            }
        }

        $wpdb->insert($sub_table, [
            'task_id'           => $task_id,
            'user_id'           => $user_id,
            'status'            => 'pending',
            'proof_text'        => sanitize_textarea_field($_POST['proof_text']),
            'proof_attachments' => !empty($attachments) ? json_encode($attachments) : null,
        ], ['%d','%d','%s','%s','%s']);

        if ($wpdb->insert_id) {
            // Increment task submission counter
            $wpdb->query($wpdb->prepare(
                "UPDATE $tasks_table SET current_submissions = current_submissions + 1 WHERE id = %d",
                $task_id
            ));

            wp_send_json_success(__('Submission received! Awaiting review.', 'tem'));
        } else {
            wp_send_json_error(__('Failed to submit.', 'tem'));
        }
    }

    public function ajax_review_submission() {
        check_ajax_referer('tem_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Unauthorized.', 'tem'));
        }

        $submission_id = intval($_POST['submission_id']);
        $action = sanitize_text_field($_POST['review_action']);
        $notes = sanitize_textarea_field($_POST['notes']);

        global $wpdb;
        $sub_table = TEM_Database::get_submissions_table();
        $task_table = TEM_Database::get_tasks_table();

        $submission = $wpdb->get_row($wpdb->prepare("SELECT * FROM $sub_table WHERE id = %d", $submission_id));
        if (!$submission) {
            wp_send_json_error(__('Submission not found.', 'tem'));
        }

        $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM $task_table WHERE id = %d", $submission->task_id));

        if ($action === 'approve') {
            // Award points via MyCred
            $mycred = TEM_MyCred::get_instance();
            $result = $mycred->award_points($submission->user_id, $task->reward_points, $task->id, $submission_id);

            if (is_wp_error($result)) {
                wp_send_json_error($result->get_error_message());
            }

            $wpdb->update($sub_table, [
                'status'      => 'approved',
                'reviewed_at' => current_time('mysql'),
                'reviewed_by' => get_current_user_id(),
                'review_notes'=> $notes,
                'points_awarded' => $task->reward_points
            ], ['id' => $submission_id], ['%s','%s','%d','%s','%d'], ['%d']);

            do_action('tem_after_submission_approved', $submission->user_id, $task->reward_points, $task->id);

            wp_send_json_success(__('Submission approved and points awarded.', 'tem'));
        } else {
            $wpdb->update($sub_table, [
                'status'      => 'rejected',
                'reviewed_at' => current_time('mysql'),
                'reviewed_by' => get_current_user_id(),
                'review_notes'=> $notes
            ], ['id' => $submission_id], ['%s','%s','%d','%s'], ['%d']);

            wp_send_json_success(__('Submission rejected.', 'tem'));
        }
    }
}
