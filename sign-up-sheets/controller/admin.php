<?php

/**
 * Admin Class
 */

namespace FDSUS\Controller;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Controller\Migrate as Migrate;
use FDSUS\Id;
use FDSUS\Lib\Dls\Notice;
use FDSUS\Model\Capabilities;
use FDSUS\Model\Data;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Signup as SignupModel;
use FDSUS\Model\SignupCollection as SignupCollection;
use FDSUS\Model\Task as TaskModel;
use WP_Query;

class Admin
{
    private $data;
    public $table;

    /**
     * Admin constructor
     */
    public function __construct()
    {
        $this->data = new Data();

        if (Id::DEBUG_DISPLAY || get_option('dls_sus_detailed_errors') === 'true') {
            $this->data->detailed_errors = true;
        }

        add_action('admin_head', array(&$this, 'head'));
        if (
            isset($_GET['page'])
            && (strpos($_GET['page'], 'fdsus')) !== false
        ) {
            add_action('admin_footer', array(&$this, 'footer'));
        }
        add_action('admin_init', array(&$this, 'maybeProcessSheetCopy'), 11);
        add_action('admin_enqueue_scripts', array(&$this, 'add_scripts'), 999);
        add_action('admin_notices', array(&$this, 'admin_notices'), 99999);
        add_action('deleted_post', array(&$this, 'cleanupSheetDeletion'), 10, 2);
        add_action('manage_' . SheetModel::POST_TYPE . '_posts_custom_column', array(&$this, 'addSheetsColumns'), 10, 2);
        add_action('admin_init', array(&$this, 'checkMigrateStatus'), 0);
        add_action('pre_get_posts', array(&$this, 'orderbyTaskDate'));
        add_filter('plugin_action_links_' . Id::getPluginBasename(), array(&$this, 'settingsLink'));
        add_action('in_admin_footer', array(&$this, 'admin_footer_text'), 100);
        add_filter('post_row_actions', array(&$this, 'post_row_actions'), 10, 2);
        add_filter('manage_edit-' . SheetModel::POST_TYPE . '_columns', array(&$this, 'addSheetsColumnHeader'));
        add_filter('manage_edit-' . SheetModel::POST_TYPE . '_sortable_columns', array(&$this, 'addSheetsSortableColumns'));
    }

    /**
     * Order by meta value in case of task date sort
     *
     * @param WP_Query $query
     */
    public function orderbyTaskDate($query)
    {
        if (!is_admin()) {
            return;
        }

        $orderby = $query->get('orderby');

        if ('task_date' == $orderby) {
            $query->set('meta_key', 'dlssus_date');
            $query->set('orderby', 'meta_value');
        }
    }

    /**
     * Initial check migrate status on page load
     */
    public function checkMigrateStatus()
    {
        if (FDSUS_DISABLE_MIGRATE_2_0_to_2_1) {
            return;
        }

        // if migrate is running add notice;
        $migrate = new Migrate();
        $status = $migrate->getStatus();
        if (!in_array($status['state'], array('running', 'rerun'))) {
            return;
        }
        Notice::add('info', esc_html__('Sign-up sheets database upgrade is processing.', 'sign-up-sheets'), false, Id::PREFIX . '-migrate-status');
    }

    /**
     * Add sheets column header
     *
     * @param array $columns
     * @return array
     */
    public function addSheetsColumnHeader($columns)
    {
        unset($columns['date']);
        return array_merge(
            $columns,
            array(
            'task_date' => esc_html__('Sheet Date', 'sign-up-sheets'),
            'total_tasks' => esc_html__('# of Tasks', 'sign-up-sheets'),
            'total_spots' => esc_html__('Total Spots', 'sign-up-sheets'),
            'filled_spots' => esc_html__('Filled Spots', 'sign-up-sheets'))
        );
    }

    /**
     * Add sheets sortable columns.
     *
     * @param $sortable_columns
     *
     * @return mixed
     */
    public function addSheetsSortableColumns($sortable_columns)
    {
        $sortable_columns['task_date'] = 'task_date';
        return $sortable_columns;
    }

    /**
     * Add sheets columns
     *
     * @param string $column
     * @param int $post_id
     */
    public function addSheetsColumns($column, $post_id)
    {
        $sheet = $this->getSheetModelForColumns($post_id);

        switch ($column) {
            case 'task_date':
                if (!empty($sheet->dlssus_date)) {
                    echo date('Y-m-d', strtotime($sheet->dlssus_date));
                }
                break;
            case 'total_tasks':
                echo $sheet->dlssus_task_count;
                break;
            case 'total_spots':
                echo $sheet->getTotalSpots();
                break;
            case 'filled_spots':
                echo $sheet->getSignupCount();
                break;
        }
    }

    /**
     * Get (and cache for the duration of the request) the SheetModel used to
     * render the list-table columns for a given row. WP core calls
     * addSheetsColumns() once per custom column, so without this cache the
     * same post's SheetModel (and its uncached queries) would be rebuilt
     * once per column instead of once per row.
     *
     * @param int $post_id
     * @return SheetModel
     */
    private function getSheetModelForColumns($post_id)
    {
        static $sheets = array();

        if (!isset($sheets[$post_id])) {
            $sheets[$post_id] = new SheetModel($post_id);
        }

        return $sheets[$post_id];
    }

    /**
     * Maybe process sheet copy
     */
    public function maybeProcessSheetCopy()
    {
        if (empty($_GET['action']) || $_GET['action'] !== 'fdsus-copysheet') {
            return;
        }

        $sheetId = isset($_GET['sheet_id']) ? absint($_GET['sheet_id']) : 0;
        if (empty($sheetId)) {
            wp_die(esc_html__('No sheet ID found.', 'sign-up-sheets'));
        }

        $nonce = isset($_GET['_fdsus-nonce']) ? sanitize_text_field(wp_unslash($_GET['_fdsus-nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'fdsus-copysheet-' . $sheetId)) {
            wp_die(esc_html__('Copy action failed.  Please try again.', 'sign-up-sheets'));
        }

        // Creating the copy needs create_posts; reading the source needs edit rights on that specific sheet
        $sheetCaps = new Capabilities(SheetModel::POST_TYPE);
        if (
            !current_user_can($sheetCaps->get('create_posts'))
            || get_post_type($sheetId) !== SheetModel::POST_TYPE
            || !current_user_can('edit_post', $sheetId)
        ) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'sign-up-sheets'));
        }

        $sheet = new SheetModel($sheetId);
        $newSheetId = $sheet->copy();
        if (!is_wp_error($newSheetId)) {
            $newSheetLink = htmlspecialchars_decode(get_edit_post_link($newSheetId), ENT_COMPAT);
            header('Location: ' . $newSheetLink);
            exit;
        }
    }

    /**
     * Enqueue plugin css and js files
     */
    public function head()
    {
        // Pull pro or free
        $pluginPath = WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . Id::getPluginBasename('free');

        // Dequeue meta library scripts for now
        if (wp_script_is('dlsmb-main')) {
            wp_dequeue_script('dlsmb-main');
        }
        if (wp_style_is('dlsmb-style')) {
            wp_dequeue_style('dlsmb-style');
        }

        global $post_type;
        $page = isset($_GET['page']) ? $_GET['page'] : '';
        $currentScreen = get_current_screen();
        $isSusPage = 'dlssus_sheet' == $post_type
            || strpos($page, 'dlssus') === 0
            || strpos($page, 'fdsus') === 0;

        if ($isSusPage || $currentScreen->id === 'dashboard') {
            wp_enqueue_style(
                Id::PREFIX . '-admin',
                plugins_url($path = 'css/admin.css', $pluginPath),
                array(),
                Id::assetVersion($path)
            );
        }

        if ($isSusPage) {
            // Add back scripts
            wp_enqueue_script(
                'metabox-main-js',
                plugins_url($path = 'lib/dls/meta-boxes/assets/admin.js', dirname(__FILE__)),
                array(),
                Id::assetVersion($path)
            );
            wp_enqueue_style(
                'metabox-main-style',
                plugins_url($path = 'lib/dls/meta-boxes/assets/style.css', dirname(__FILE__)),
                array(),
                Id::assetVersion($path)
            );

            wp_enqueue_script(
                Id::PREFIX . '-admin',
                plugins_url($path = 'js/admin.js', dirname(__FILE__)),
                array(
                    'jquery',
                    'post',
                    Id::PREFIX . '-jquery-comments',
                    'metabox-main-js',
                    'wp-i18n',
                ),
                Id::assetVersion($path),
                true
            );
            wp_set_script_translations(Id::PREFIX . '-admin', 'sign-up-sheets');
            if (current_user_can('manage_options')) {
                wp_localize_script(Id::PREFIX . '-admin', 'fdsusAdminMigrate', array(
                    'nonce' => wp_create_nonce('fdsus-migrate-status'),
                ));
            }

            wp_enqueue_script('post');

            wp_enqueue_script(
                Id::PREFIX . '-jquery-comments',
                plugins_url($path = 'js/jquery.comments.js', dirname(__FILE__)),
                array( 'jquery' ),
                Id::assetVersion($path),
                true
            );
        }
    }

    /**
     * Add to admin footer
     */
    public function footer()
    {
    }

    /**
     * Enqueue admin scripts and conditionally enqueue styles
     */
    public function add_scripts()
    {
        // Dequeue meta library scripts for now
        if (wp_script_is('dlsmb-main')) {
            wp_dequeue_script('dlsmb-main');
        }
        if (wp_style_is('dlsmb-style')) {
            wp_dequeue_style('dlsmb-style');
        }
        if (wp_style_is('dlsmb-jquery-ui')) {
            wp_dequeue_style('dlsmb-jquery-ui');
        }

        // Enqueue on SUS admin pages
        $current_screen = get_current_screen();
        $is_sus_page = (
            (isset($_GET['post_type']) && $_GET['post_type'] == SheetModel::POST_TYPE) ||
            ($current_screen && $current_screen->post_type == SheetModel::POST_TYPE) ||
            get_post_type() == SheetModel::POST_TYPE
        );

        if ($is_sus_page) {
            wp_enqueue_script('jquery-ui-datepicker');
            wp_enqueue_script('jquery-ui-sortable');
            wp_enqueue_style('dlsmb-jquery-ui');
            wp_enqueue_style('fdsus-admin');
        }
    }

    /**
     * Customize post row actions for sheets
     *
     * @param array $actions
     * @param object $post
     *
     * @return mixed
     */
    public function post_row_actions($actions, $post)
    {
        if ($post->post_type == SheetModel::POST_TYPE) {
            if ($post->post_status != 'trash') {
                $actions['fdsus-manage'] = sprintf(
                    '<a href="%s" title="" rel="permalink">%s</a>',
                    esc_url(Settings::getManageSignupsPageUrl($post->ID)),
                    esc_html__('Manage Sign-ups', 'sign-up-sheets')
                );

                $sheetCaps = new Capabilities(SheetModel::POST_TYPE);
                if (current_user_can($sheetCaps->get('create_posts'))) {
                    $actions['fdsus-copysheet'] = sprintf(
                        '<a href="%s" title="" rel="permalink">%s</a>',
                        esc_url(wp_nonce_url(
                            add_query_arg(
                                array(
                                    'post_type' => SheetModel::POST_TYPE,
                                    'action' => 'fdsus-copysheet',
                                    'sheet_id' => $post->ID,
                                ),
                                Settings::getManageSignupsPageUrl($post->ID)
                            ),
                            'fdsus-copysheet-' . $post->ID,
                            '_fdsus-nonce'
                        )),
                        esc_html__('Copy', 'sign-up-sheets')
                    );
                }
            }

            // Add ID to the beginning
            $id = array('fdsus-id' => sprintf(
                '<span class="fdsus-id-value">' . esc_html__('ID', 'sign-up-sheets') . ': %s</span>',
                $post->ID
            ));
            $actions = $id + $actions;
        }

        return $actions;
    }

    /**
     * Include custom footer
     */
    public function admin_footer_text()
    {
        $showFooterText = false;
        if (
            (
                isset($_REQUEST['page'])
                && (
                    strpos($_REQUEST['page'], 'dls-sus-') === 0
                    || strpos($_REQUEST['page'], Id::PREFIX) === 0
                    || strpos($_REQUEST['page'], 'fdsus') === 0
                )
            )
            || (
                get_post_type() == SheetModel::POST_TYPE
                || get_post_type() == TaskModel::POST_TYPE
                || get_post_type() == SignupModel::POST_TYPE
            )
        ) {
            $showFooterText = true;
        }

        /**
         * Filter to show footer text in the admin
         *
         * @param bool $showFooterText
         *
         * @return bool
         * @since 2.2
         */
        $showFooterText = apply_filters('fdsus_show_admin_footer_text', $showFooterText);

        if (!$showFooterText) {
            return;
        }

        $supportUrl = Id::isPro()
            ? 'https://www.fetchdesigns.com/sign-up-sheets-wordpress-plugin/support/'
            : 'https://wordpress.org/support/plugin/sign-up-sheets/';
        ?>
        <div class="fdsus-footer">
            <p>
                <?php esc_html_e('Made by', 'sign-up-sheets'); ?> Fetch Designs
                <span class="fdsus-footer-getpro"></span>
                <?php if (!Id::isPro()) : ?>
                    <a href="https://www.fetchdesigns.com/sign-up-sheets-wordpress-plugin/"><?php esc_html_e('Get Pro', 'sign-up-sheets'); ?></a>
                    &nbsp;&nbsp;|&nbsp;&nbsp;
                <?php endif; ?>
                <a href="<?php echo esc_url($supportUrl); ?>">
                    <span><?php esc_html_e('Need help? Get Support &raquo;', 'sign-up-sheets'); ?></span>
                </a>
            </p>
            <hr>
        </div>
        <?php
    }

    /**
     * Add settings link on plugin page
     *
     * @param array $links
     *
     * @return array
     */
    public function settingsLink($links)
    {
        $settingsLink = sprintf(
            '<a href="%s">%s</a>',
            esc_url($this->data->getSettingsUrl()),
            esc_html__('Settings', 'sign-up-sheets')
        );
        array_unshift($links, $settingsLink);

        return $links;
    }

    /**
     * Cleanup orphaned signups and tasks after permanently deleting a sheet
     *
     * @param $postId
     */
    public function cleanupSheetDeletion($postId, $post)
    {
        global $post_type;

        switch ($post_type) {
            case SheetModel::POST_TYPE:
                $sheet = new SheetModel($post);
                $tasks = $sheet->getTasks();
                if (!empty($tasks)) {
                    // Fetch signups for all of this sheet's tasks in one
                    // query instead of one query per task.
                    $signupCollection = new SignupCollection();
                    $signups = $signupCollection->getByTasks($tasks);
                    foreach ($signups as $signup) {
                        $signup->delete(0, false);
                    }
                    foreach ($tasks as $task) {
                        $task->delete();
                    }
                }
                break;

            case TaskModel::POST_TYPE:
                $signupCollection = new SignupCollection();
                $signups = $signupCollection->getByTask($postId);
                foreach ($signups as $signup) {
                    $signup->delete(0, false);
                }
                $taskModel = new TaskModel();
                $taskModel->delete($postId);
                break;
        }
    }

    /**
     * Display admin notices queued by Sheet::addAdminNotice()
     *
     * Messages are stored as plain text and escaped here.
     */
    public function admin_notices()
    {
        $transientKey = self::getAdminNoticesTransientKey();
        $notices = get_transient($transientKey);
        if (empty($notices)) {
            return;
        }
        foreach ($notices as $type => $messages) {
            foreach ($messages as $message) {
                ?>
                <div class="<?php echo esc_attr($type); ?>">
                    <p><?php echo esc_html($message); ?></p>
                </div>
                <?php
            }
        }
        delete_transient($transientKey);
    }

    /**
     * Get the admin notices transient key, scoped to the current user so
     * notices are only shown to (and consumed by) the user who queued them
     *
     * @return string
     */
    public static function getAdminNoticesTransientKey()
    {
        return Id::PREFIX . '_admin_notices_' . get_current_user_id();
    }
}
