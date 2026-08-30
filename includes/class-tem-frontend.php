<?php
/**
 * Frontend Handler
 */
class TEM_Frontend {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_shortcode('tem_tasks', [$this, 'shortcode_tasks']);
        add_shortcode('tem_create_task', [$this, 'shortcode_create_task']);
        add_shortcode('tem_submit_task', [$this, 'shortcode_submit_task']);
        add_shortcode('tem_my_submissions', [$this, 'shortcode_my_submissions']);
    }

    public function enqueue_assets() {
        wp_enqueue_style('tem-frontend-css', TEM_PLUGIN_URL . 'assets/css/frontend.css', [], TEM_VERSION);
        wp_enqueue_script('tem-frontend-js', TEM_PLUGIN_URL . 'assets/js/frontend.js', ['jquery'], TEM_VERSION, true);
        wp_localize_script('tem-frontend-js', 'tem_ajax', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce'    => wp_create_nonce('tem_frontend_nonce')
        ]);
    }

    public function shortcode_tasks($atts) {
        if (!is_user_logged_in()) {
            return '<div class="tem-alert tem-alert-error">' . __('Please log in to view tasks.', 'tem') . '</div>';
        }

        global $wpdb;
        $table = TEM_Database::get_tasks_table();
        $tasks = $wpdb->get_results("SELECT * FROM $table WHERE status = 'active' ORDER BY created_at DESC");

        ob_start();
        ?>
        <div class="tem-container">
            <div class="tem-header">
                <h2><?php _e('Available Tasks', 'tem'); ?></h2>
                <a href="<?php echo esc_url(get_permalink(get_page_by_path('create-task'))); ?>" class="tem-btn tem-btn-primary"><?php _e('Create Task', 'tem'); ?></a>
            </div>
            <div class="tem-task-grid">
                <?php foreach ($tasks as $task): 
                    $has_submitted = $wpdb->get_var($wpdb->prepare(
                        "SELECT COUNT(*) FROM " . TEM_Database::get_submissions_table() . " WHERE task_id = %d AND user_id = %d",
                        $task->id, get_current_user_id()
                    ));
                ?>
                <div class="tem-task-card">
                    <div class="tem-task-reward">🏆 <?php echo esc_html($task->reward_points); ?> pts</div>
                    <h3 class="tem-task-title"><?php echo esc_html($task->title); ?></h3>
                    <p class="tem-task-desc"><?php echo wp_trim_words(esc_html($task->description), 20); ?></p>
                    <div class="tem-task-meta">
                        <?php if ($task->deadline): ?>
                            <span>⏰ <?php echo esc_html($task->deadline); ?></span>
                        <?php endif; ?>
                        <span>👥 <?php echo esc_html($task->current_submissions); ?>/<?php echo esc_html($task->max_submissions); ?></span>
                    </div>
                    <?php if ($has_submitted): ?>
                        <span class="tem-btn tem-btn-disabled"><?php _e('Already Submitted', 'tem'); ?></span>
                    <?php elseif ($task->current_submissions >= $task->max_submissions): ?>
                        <span class="tem-btn tem-btn-disabled"><?php _e('Full', 'tem'); ?></span>
                    <?php else: ?>
                        <a href="<?php echo esc_url(add_query_arg('task_id', $task->id, get_permalink(get_page_by_path('submit-task')))); ?>" class="tem-btn tem-btn-primary"><?php _e('Start Task', 'tem'); ?></a>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
                <?php if (empty($tasks)): ?>
                    <p class="tem-empty"><?php _e('No tasks available right now.', 'tem'); ?></p>
                <?php endif; ?>
            </div>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_create_task($atts) {
        if (!is_user_logged_in()) {
            return '<div class="tem-alert tem-alert-error">' . __('Please log in to create tasks.', 'tem') . '</div>';
        }

        ob_start();
        ?>
        <div class="tem-container">
            <h2><?php _e('Create New Task', 'tem'); ?></h2>
            <div class="tem-notice">
                <?php _e('Tasks created here will be sent for admin approval. They will only appear on the Tasks page once an admin activates them.', 'tem'); ?>
            </div>
            <form id="tem-create-task-form" class="tem-form">
                <?php wp_nonce_field('tem_frontend_nonce', 'tem_nonce'); ?>
                <div class="tem-form-group">
                    <label><?php _e('Task Title', 'tem'); ?></label>
                    <input type="text" name="title" class="tem-form-control" required>
                </div>
                <div class="tem-form-group">
                    <label><?php _e('Description', 'tem'); ?></label>
                    <textarea name="description" class="tem-form-control" rows="5" required></textarea>
                </div>
                <div class="tem-form-group">
                    <label><?php _e('Requirements', 'tem'); ?></label>
                    <textarea name="requirements" class="tem-form-control" rows="3" placeholder="What should the worker do?"></textarea>
                </div>
                <div class="tem-form-row">
                    <div class="tem-form-group">
                        <label><?php _e('Reward Points', 'tem'); ?></label>
                        <input type="number" name="reward_points" class="tem-form-control" min="1" value="10" required>
                    </div>
                    <div class="tem-form-group">
                        <label><?php _e('Max Submissions', 'tem'); ?></label>
                        <input type="number" name="max_submissions" class="tem-form-control" min="1" value="5" required>
                    </div>
                </div>
                <div class="tem-form-group">
                    <label><?php _e('Deadline', 'tem'); ?></label>
                    <input type="datetime-local" name="deadline" class="tem-form-control">
                </div>
                <button type="submit" class="tem-btn tem-btn-primary"><?php _e('Submit Task', 'tem'); ?></button>
                <div class="tem-form-message"></div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_submit_task($atts) {
        if (!is_user_logged_in()) {
            return '<div class="tem-alert tem-alert-error">' . __('Please log in to submit tasks.', 'tem') . '</div>';
        }

        $task_id = isset($_GET['task_id']) ? intval($_GET['task_id']) : 0;
        if (!$task_id) {
            return '<div class="tem-alert tem-alert-error">' . __('No task selected.', 'tem') . '</div>';
        }

        global $wpdb;
        $task = $wpdb->get_row($wpdb->prepare("SELECT * FROM " . TEM_Database::get_tasks_table() . " WHERE id = %d", $task_id));
        if (!$task) {
            return '<div class="tem-alert tem-alert-error">' . __('Task not found.', 'tem') . '</div>';
        }

        ob_start();
        ?>
        <div class="tem-container">
            <div class="tem-task-detail">
                <h2><?php echo esc_html($task->title); ?></h2>
                <div class="tem-task-reward">🏆 <?php echo esc_html($task->reward_points); ?> pts</div>
                <div class="tem-task-desc"><?php echo nl2br(esc_html($task->description)); ?></div>
                <?php if ($task->requirements): ?>
                    <div class="tem-requirements">
                        <h4><?php _e('Requirements:', 'tem'); ?></h4>
                        <p><?php echo nl2br(esc_html($task->requirements)); ?></p>
                    </div>
                <?php endif; ?>
            </div>

            <h3><?php _e('Submit Your Work', 'tem'); ?></h3>
            <form id="tem-submit-proof-form" class="tem-form">
                <?php wp_nonce_field('tem_frontend_nonce', 'tem_nonce'); ?>
                <input type="hidden" name="task_id" value="<?php echo esc_attr($task_id); ?>">
                <div class="tem-form-group">
                    <label><?php _e('Proof / Description', 'tem'); ?></label>
                    <textarea name="proof_text" class="tem-form-control" rows="6" placeholder="Describe what you did, paste links, etc." required></textarea>
                </div>
                <div class="tem-form-group">
                    <label><?php _e('Attachments (optional)', 'tem'); ?></label>
                    <input type="file" name="proof_files[]" class="tem-form-control" multiple>
                    <small><?php _e('You can upload images or documents.', 'tem'); ?></small>
                </div>
                <button type="submit" class="tem-btn tem-btn-primary"><?php _e('Submit for Review', 'tem'); ?></button>
                <div class="tem-form-message"></div>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    public function shortcode_my_submissions($atts) {
        if (!is_user_logged_in()) {
            return '<div class="tem-alert tem-alert-error">' . __('Please log in.', 'tem') . '</div>';
        }

        global $wpdb;
        $sub_table = TEM_Database::get_submissions_table();
        $task_table = TEM_Database::get_tasks_table();
        $user_id = get_current_user_id();

        $submissions = $wpdb->get_results($wpdb->prepare(
            "SELECT s.*, t.title as task_title FROM $sub_table s 
             LEFT JOIN $task_table t ON s.task_id = t.id 
             WHERE s.user_id = %d ORDER BY s.submitted_at DESC",
            $user_id
        ));

        ob_start();
        ?>
        <div class="tem-container">
            <h2><?php _e('My Submissions', 'tem'); ?></h2>
            <table class="tem-table">
                <thead>
                    <tr>
                        <th><?php _e('Task', 'tem'); ?></th>
                        <th><?php _e('Status', 'tem'); ?></th>
                        <th><?php _e('Points', 'tem'); ?></th>
                        <th><?php _e('Submitted', 'tem'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($submissions as $sub): ?>
                    <tr>
                        <td><?php echo esc_html($sub->task_title); ?></td>
                        <td><span class="tem-badge tem-badge-<?php echo esc_attr($sub->status); ?>"><?php echo esc_html(ucfirst($sub->status)); ?></span></td>
                        <td><?php echo $sub->points_awarded ? esc_html($sub->points_awarded) : '—'; ?></td>
                        <td><?php echo esc_html($sub->submitted_at); ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($submissions)): ?>
                        <tr><td colspan="4"><?php _e('No submissions yet.', 'tem'); ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
        return ob_get_clean();
    }
}
