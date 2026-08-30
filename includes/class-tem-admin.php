<?php
/**
 * Admin Dashboard Handler
 * FIXED: Uses admin_post hooks for form saves to avoid "headers already sent"
 */
class TEM_Admin {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_menu', [$this, 'register_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);

        // CRITICAL FIX: Dedicated admin_post hooks run BEFORE any HTML output.
        // This allows wp_redirect() to work without "headers already sent" errors.
        add_action('admin_post_tem_save_task', [$this, 'handle_save_task']);
        add_action('admin_post_tem_admin_task_action', [$this, 'handle_task_action']);
        add_action('admin_post_tem_admin_balance_update', [$this, 'handle_balance_update']);
    }

    public function register_menu() {
        add_menu_page(
            __('Task Manager', 'tem'),
            __('Task Manager', 'tem'),
            'manage_options',
            'tem-dashboard',
            [$this, 'render_dashboard'],
            'dashicons-schedule',
            26
        );

        add_submenu_page(
            'tem-dashboard',
            __('All Tasks', 'tem'),
            __('All Tasks', 'tem'),
            'manage_options',
            'tem-tasks',
            [$this, 'render_tasks_page']
        );

        add_submenu_page(
            'tem-dashboard',
            __('Submissions', 'tem'),
            __('Submissions', 'tem'),
            'manage_options',
            'tem-submissions',
            [$this, 'render_submissions_page']
        );

        add_submenu_page(
            'tem-dashboard',
            __('Balance Manager', 'tem'),
            __('Balance Manager', 'tem'),
            'manage_options',
            'tem-balance',
            [$this, 'render_balance_page']
        );
    }

    public function enqueue_assets($hook) {
        if (strpos($hook, 'tem-') === false) return;
        wp_enqueue_style('tem-admin-css', TEM_PLUGIN_URL . 'assets/css/admin.css', [], TEM_VERSION);
        wp_enqueue_script('tem-admin-js', TEM_PLUGIN_URL . 'assets/js/admin.js', ['jquery'], TEM_VERSION, true);
        wp_localize_script('tem-admin-js', 'tem_admin_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('tem_admin_nonce')
        ]);
    }

    public function render_dashboard() {
        global $wpdb;
        $tasks_table = TEM_Database::get_tasks_table();
        $submissions_table = TEM_Database::get_submissions_table();

        $total_tasks = $wpdb->get_var("SELECT COUNT(*) FROM $tasks_table");
        $active_tasks = $wpdb->get_var("SELECT COUNT(*) FROM $tasks_table WHERE status = 'active'");
        $pending_submissions = $wpdb->get_var("SELECT COUNT(*) FROM $submissions_table WHERE status = 'pending'");
        $approved_submissions = $wpdb->get_var("SELECT COUNT(*) FROM $submissions_table WHERE status = 'approved'");
        ?>
        <div class="wrap tem-admin-wrap">
            <h1><?php _e('Task & Earn Manager Dashboard', 'tem'); ?></h1>
            <div class="tem-stats-grid">
                <div class="tem-stat-card">
                    <h3><?php echo esc_html($total_tasks); ?></h3>
                    <p><?php _e('Total Tasks', 'tem'); ?></p>
                </div>
                <div class="tem-stat-card">
                    <h3><?php echo esc_html($active_tasks); ?></h3>
                    <p><?php _e('Active Tasks', 'tem'); ?></p>
                </div>
                <div class="tem-stat-card">
                    <h3><?php echo esc_html($pending_submissions); ?></h3>
                    <p><?php _e('Pending Submissions', 'tem'); ?></p>
                </div>
                <div class="tem-stat-card">
                    <h3><?php echo esc_html($approved_submissions); ?></h3>
                    <p><?php _e('Approved Submissions', 'tem'); ?></p>
                </div>
            </div>
        </div>
        <?php
    }

    /**
     * Display tasks list or add/edit form.
     * NO POST HANDLING HERE — all saves go through admin_post_tem_save_task.
     */
    public function render_tasks_page() {
        global $wpdb;
        $table = TEM_Database::get_tasks_table();

        $action = isset($_GET['action']) ? sanitize_text_field($_GET['action']) : 'list';

        if ($action === 'add') {
            $this->render_task_form();
            return;
        }

        if ($action === 'edit' && isset($_GET['task_id'])) {
            $task_id = intval($_GET['task_id']);
            $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE id = %d", $task_id));
            $this->render_task_form($task);
            return;
        }

        // List tasks
        $status_filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
        $sql = "SELECT * FROM $table WHERE 1=1";
        if ($status_filter) {
            $sql .= $wpdb->prepare(" AND status = %s", $status_filter);
        }
        $sql .= " ORDER BY created_at DESC";
        $tasks = $wpdb->get_results($sql);
        ?>
        <div class="wrap tem-admin-wrap">
            <h1><?php _e('Manage Tasks', 'tem'); ?> <a href="<?php echo admin_url('admin.php?page=tem-tasks&action=add'); ?>" class="page-title-action"><?php _e('Add New', 'tem'); ?></a></h1>

            <ul class="subsubsub">
                <li><a href="<?php echo admin_url('admin.php?page=tem-tasks'); ?>" class="<?php echo $status_filter === '' ? 'current' : ''; ?>"><?php _e('All', 'tem'); ?></a> |</li>
                <li><a href="<?php echo admin_url('admin.php?page=tem-tasks&status=active'); ?>" class="<?php echo $status_filter === 'active' ? 'current' : ''; ?>"><?php _e('Active', 'tem'); ?></a> |</li>
                <li><a href="<?php echo admin_url('admin.php?page=tem-tasks&status=pending'); ?>" class="<?php echo $status_filter === 'pending' ? 'current' : ''; ?>"><?php _e('Pending', 'tem'); ?></a> |</li>
                <li><a href="<?php echo admin_url('admin.php?page=tem-tasks&status=suspended'); ?>" class="<?php echo $status_filter === 'suspended' ? 'current' : ''; ?>"><?php _e('Suspended', 'tem'); ?></a></li>
            </ul>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('ID', 'tem'); ?></th>
                        <th><?php _e('Title', 'tem'); ?></th>
                        <th><?php _e('Reward', 'tem'); ?></th>
                        <th><?php _e('Status', 'tem'); ?></th>
                        <th><?php _e('Submissions', 'tem'); ?></th>
                        <th><?php _e('Deadline', 'tem'); ?></th>
                        <th><?php _e('Actions', 'tem'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tasks as $task): ?>
                    <tr>
                        <td><?php echo esc_html($task->id); ?></td>
                        <td><strong><?php echo esc_html($task->title); ?></strong></td>
                        <td><?php echo esc_html($task->reward_points); ?> pts</td>
                        <td><span class="tem-badge tem-badge-<?php echo esc_attr($task->status); ?>"><?php echo esc_html(ucfirst($task->status)); ?></span></td>
                        <td><?php echo esc_html($task->current_submissions); ?> / <?php echo esc_html($task->max_submissions); ?></td>
                        <td><?php echo $task->deadline ? esc_html($task->deadline) : '—'; ?></td>
                        <td>
                            <a href="<?php echo admin_url('admin.php?page=tem-tasks&action=edit&task_id=' . $task->id); ?>"><?php _e('Edit', 'tem'); ?></a> |
                            <?php if ($task->status !== 'suspended'): ?>
                                <a href="<?php echo wp_nonce_url(admin_url('admin-post.php?action=tem_admin_task_action&task_action=suspend&task_id=' . $task->id), 'tem_task_action'); ?>" class="tem-link-warning"><?php _e('Suspend', 'tem'); ?></a> |
                            <?php else: ?>
                                <a href="<?php echo wp_nonce_url(admin_url('admin-post.php?action=tem_admin_task_action&task_action=activate&task_id=' . $task->id), 'tem_task_action'); ?>" class="tem-link-success"><?php _e('Activate', 'tem'); ?></a> |
                            <?php endif; ?>
                            <a href="<?php echo wp_nonce_url(admin_url('admin-post.php?action=tem_admin_task_action&task_action=delete&task_id=' . $task->id), 'tem_task_action'); ?>" class="tem-link-danger" onclick="return confirm('Are you sure?');"><?php _e('Delete', 'tem'); ?></a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($tasks)): ?>
                        <tr><td colspan="7"><?php _e('No tasks found.', 'tem'); ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    /**
     * Render the Add/Edit task form.
     * The form action points to admin-post.php so saves go through admin_post_tem_save_task.
     */
    private function render_task_form($task = null) {
        $is_edit = $task !== null;
        ?>
        <div class="wrap tem-admin-wrap">
            <h1><?php echo $is_edit ? __('Edit Task', 'tem') : __('Add New Task', 'tem'); ?></h1>
            <!-- CRITICAL FIX: action points to admin-post.php, NOT the current page -->
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="tem-form">
                <input type="hidden" name="action" value="tem_save_task">
                <?php wp_nonce_field('tem_task_action', 'tem_task_nonce'); ?>
                <?php if ($is_edit): ?>
                    <input type="hidden" name="task_id" value="<?php echo esc_attr($task->id); ?>">
                <?php endif; ?>

                <table class="form-table">
                    <tr>
                        <th><label><?php _e('Title', 'tem'); ?></label></th>
                        <td><input type="text" name="title" class="regular-text" value="<?php echo $is_edit ? esc_attr($task->title) : ''; ?>" required></td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Description', 'tem'); ?></label></th>
                        <td><textarea name="description" rows="5" class="large-text"><?php echo $is_edit ? esc_textarea($task->description) : ''; ?></textarea></td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Requirements', 'tem'); ?></label></th>
                        <td><textarea name="requirements" rows="3" class="large-text"><?php echo $is_edit ? esc_textarea($task->requirements) : ''; ?></textarea></td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Reward Points', 'tem'); ?></label></th>
                        <td><input type="number" name="reward_points" value="<?php echo $is_edit ? esc_attr($task->reward_points) : '10'; ?>" min="1" required></td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Max Submissions', 'tem'); ?></label></th>
                        <td><input type="number" name="max_submissions" value="<?php echo $is_edit ? esc_attr($task->max_submissions) : '1'; ?>" min="1" required></td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Deadline', 'tem'); ?></label></th>
                        <td><input type="datetime-local" name="deadline" value="<?php echo $is_edit && $task->deadline ? esc_attr(date('Y-m-d\TH:i', strtotime($task->deadline))) : ''; ?>"></td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Status', 'tem'); ?></label></th>
                        <td>
                            <select name="status">
                                <option value="pending" <?php selected($is_edit && $task->status === 'pending'); ?>><?php _e('Pending', 'tem'); ?></option>
                                <option value="active" <?php selected($is_edit && $task->status === 'active'); ?>><?php _e('Active', 'tem'); ?></option>
                                <option value="suspended" <?php selected($is_edit && $task->status === 'suspended'); ?>><?php _e('Suspended', 'tem'); ?></option>
                            </select>
                        </td>
                    </tr>
                </table>
                <?php submit_button($is_edit ? __('Update Task', 'tem') : __('Create Task', 'tem')); ?>
            </form>
        </div>
        <?php
    }

    /**
     * CRITICAL FIX: This runs on admin_post_tem_save_task — BEFORE any HTML output.
     * Therefore wp_redirect() works without "headers already sent".
     */
    public function handle_save_task() {
        if (!current_user_can('manage_options')) {
            wp_die(__('Unauthorized', 'tem'));
        }

        if (!isset($_POST['tem_task_nonce']) || !wp_verify_nonce($_POST['tem_task_nonce'], 'tem_task_action')) {
            wp_die(__('Security check failed.', 'tem'));
        }

        global $wpdb;
        $table = TEM_Database::get_tasks_table();

        $data = [
            'title'           => sanitize_text_field($_POST['title']),
            'description'     => sanitize_textarea_field($_POST['description']),
            'requirements'    => sanitize_textarea_field($_POST['requirements']),
            'reward_points'   => intval($_POST['reward_points']),
            'max_submissions' => intval($_POST['max_submissions']),
            'status'          => sanitize_text_field($_POST['status']),
        ];

        $formats = [
            'title'           => '%s',
            'description'     => '%s',
            'requirements'    => '%s',
            'reward_points'   => '%d',
            'max_submissions' => '%d',
            'status'          => '%s',
        ];

        if (!empty($_POST['deadline'])) {
            $data['deadline'] = sanitize_text_field($_POST['deadline']);
            $formats['deadline'] = '%s';
        }

        if (!empty($_POST['task_id'])) {
            // UPDATE existing task
            $task_id = intval($_POST['task_id']);
            $wpdb->update(
                $table,
                $data,
                ['id' => $task_id],
                array_values($formats),
                ['%d']
            );
            wp_redirect(admin_url('admin.php?page=tem-tasks&message=updated'));
        } else {
            // INSERT new task
            $data['created_by'] = get_current_user_id();
            $formats['created_by'] = '%d';
            $wpdb->insert($table, $data, array_values($formats));
            wp_redirect(admin_url('admin.php?page=tem-tasks&message=created'));
        }
        exit;
    }

    public function handle_task_action() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_GET['_wpnonce'], 'tem_task_action')) {
            wp_die(__('Unauthorized', 'tem'));
        }

        global $wpdb;
        $table = TEM_Database::get_tasks_table();
        $task_id = intval($_GET['task_id']);
        $action = sanitize_text_field($_GET['task_action']);

        if ($action === 'delete') {
            $wpdb->delete($table, ['id' => $task_id], ['%d']);
        } elseif (in_array($action, ['suspend', 'activate'])) {
            $status = $action === 'suspend' ? 'suspended' : 'active';
            $wpdb->update($table, ['status' => $status], ['id' => $task_id], ['%s'], ['%d']);
        }

        wp_redirect(admin_url('admin.php?page=tem-tasks'));
        exit;
    }

    public function render_submissions_page() {
        global $wpdb;
        $sub_table = TEM_Database::get_submissions_table();
        $task_table = TEM_Database::get_tasks_table();

        $status_filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : 'pending';
        $sql = "SELECT s.*, t.title as task_title, u.display_name as user_name, a.display_name as reviewer_name 
                FROM $sub_table s 
                LEFT JOIN $task_table t ON s.task_id = t.id 
                LEFT JOIN {$wpdb->users} u ON s.user_id = u.ID 
                LEFT JOIN {$wpdb->users} a ON s.reviewed_by = a.ID 
                WHERE s.status = %s 
                ORDER BY s.submitted_at DESC";
        $submissions = $wpdb->get_results($wpdb->prepare($sql, $status_filter));
        ?>
        <div class="wrap tem-admin-wrap">
            <h1><?php _e('Submissions', 'tem'); ?></h1>
            <ul class="subsubsub">
                <li><a href="<?php echo admin_url('admin.php?page=tem-submissions&status=pending'); ?>" class="<?php echo $status_filter === 'pending' ? 'current' : ''; ?>"><?php _e('Pending', 'tem'); ?></a> |</li>
                <li><a href="<?php echo admin_url('admin.php?page=tem-submissions&status=approved'); ?>" class="<?php echo $status_filter === 'approved' ? 'current' : ''; ?>"><?php _e('Approved', 'tem'); ?></a> |</li>
                <li><a href="<?php echo admin_url('admin.php?page=tem-submissions&status=rejected'); ?>" class="<?php echo $status_filter === 'rejected' ? 'current' : ''; ?>"><?php _e('Rejected', 'tem'); ?></a></li>
            </ul>

            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('ID', 'tem'); ?></th>
                        <th><?php _e('Task', 'tem'); ?></th>
                        <th><?php _e('User', 'tem'); ?></th>
                        <th><?php _e('Proof', 'tem'); ?></th>
                        <th><?php _e('Submitted', 'tem'); ?></th>
                        <th><?php _e('Actions', 'tem'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($submissions as $sub): ?>
                    <tr>
                        <td><?php echo esc_html($sub->id); ?></td>
                        <td><?php echo esc_html($sub->task_title); ?></td>
                        <td><?php echo esc_html($sub->user_name); ?></td>
                        <td>
                            <?php echo wp_trim_words(esc_html($sub->proof_text), 10); ?>
                            <?php if ($sub->proof_attachments): 
                                $attachments = json_decode($sub->proof_attachments, true);
                                if ($attachments): ?>
                                    <br><small><?php echo count($attachments); ?> attachment(s)</small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td><?php echo esc_html($sub->submitted_at); ?></td>
                        <td>
                            <?php if ($sub->status === 'pending'): ?>
                                <button class="button button-primary tem-approve-btn" data-id="<?php echo esc_attr($sub->id); ?>"><?php _e('Approve', 'tem'); ?></button>
                                <button class="button tem-reject-btn" data-id="<?php echo esc_attr($sub->id); ?>"><?php _e('Reject', 'tem'); ?></button>
                            <?php else: ?>
                                <span class="tem-badge tem-badge-<?php echo esc_attr($sub->status); ?>"><?php echo esc_html(ucfirst($sub->status)); ?></span>
                                <?php if ($sub->review_notes): ?>
                                    <br><small><?php echo esc_html($sub->review_notes); ?></small>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($submissions)): ?>
                        <tr><td colspan="6"><?php _e('No submissions found.', 'tem'); ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <div id="tem-review-modal" style="display:none;">
                <div class="tem-modal-content">
                    <h3><?php _e('Review Submission', 'tem'); ?></h3>
                    <textarea id="tem-review-notes" placeholder="<?php _e('Add review notes...', 'tem'); ?>" rows="4" class="large-text"></textarea>
                    <p>
                        <button class="button button-primary" id="tem-confirm-action"><?php _e('Confirm', 'tem'); ?></button>
                        <button class="button" id="tem-cancel-action"><?php _e('Cancel', 'tem'); ?></button>
                    </p>
                </div>
            </div>
        </div>
        <?php
    }

    public function render_balance_page() {
        $message = '';
        if (isset($_GET['message']) && $_GET['message'] === 'balance_updated') {
            $message = '<div class="notice notice-success"><p>' . __('Balance updated successfully.', 'tem') . '</p></div>';
        }

        $users = get_users(['number' => 200, 'orderby' => 'display_name']);
        ?>
        <div class="wrap tem-admin-wrap">
            <h1><?php _e('Balance Manager', 'tem'); ?></h1>
            <?php echo $message; ?>
            <form method="post" action="<?php echo admin_url('admin-post.php'); ?>" class="tem-form">
                <input type="hidden" name="action" value="tem_admin_balance_update">
                <?php wp_nonce_field('tem_balance_action', 'tem_balance_nonce'); ?>

                <table class="form-table">
                    <tr>
                        <th><label><?php _e('Select User', 'tem'); ?></label></th>
                        <td>
                            <select name="user_id" required style="min-width: 300px;">
                                <option value=""><?php _e('Choose a user...', 'tem'); ?></option>
                                <?php foreach ($users as $user): 
                                    $balance = function_exists('mycred_get_users_balance') ? mycred_get_users_balance($user->ID) : 'N/A';
                                ?>
                                <option value="<?php echo esc_attr($user->ID); ?>">
                                    <?php echo esc_html($user->display_name . ' (' . $user->user_email . ') - Balance: ' . $balance); ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Action', 'tem'); ?></label></th>
                        <td>
                            <select name="balance_action" required>
                                <option value="add"><?php _e('Add Points', 'tem'); ?></option>
                                <option value="deduct"><?php _e('Deduct Points', 'tem'); ?></option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Amount', 'tem'); ?></label></th>
                        <td><input type="number" name="amount" min="1" required></td>
                    </tr>
                    <tr>
                        <th><label><?php _e('Reason', 'tem'); ?></label></th>
                        <td><textarea name="reason" rows="3" class="large-text" required></textarea></td>
                    </tr>
                </table>
                <?php submit_button(__('Update Balance', 'tem')); ?>
            </form>
        </div>
        <?php
    }

    public function handle_balance_update() {
        if (!current_user_can('manage_options') || !wp_verify_nonce($_POST['tem_balance_nonce'], 'tem_balance_action')) {
            wp_die(__('Unauthorized', 'tem'));
        }

        $user_id = intval($_POST['user_id']);
        $amount = floatval($_POST['amount']);
        $action = sanitize_text_field($_POST['balance_action']);
        $reason = sanitize_textarea_field($_POST['reason']);

        if (!$user_id || $amount <= 0) {
            wp_redirect(admin_url('admin.php?page=tem-balance&error=invalid'));
            exit;
        }

        if (function_exists('mycred_add')) {
            $points = ($action === 'deduct') ? -abs($amount) : abs($amount);
            $result = mycred_add('tem_admin_balance', $user_id, $points, $reason);

            if ($result) {
                global $wpdb;
                $wpdb->insert(TEM_Database::get_logs_table(), [
                    'user_id' => $user_id,
                    'action' => 'balance_' . $action,
                    'details' => $reason . ' | Amount: ' . $points
                ], ['%d', '%s', '%s']);
            }
        }

        wp_redirect(admin_url('admin.php?page=tem-balance&message=balance_updated'));
        exit;
    }
}
