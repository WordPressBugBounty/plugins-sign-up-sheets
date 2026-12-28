<?php

/**
 * [sign_up_sheet] Shortcode Controller
 */

namespace FDSUS\Controller\Scode;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Controller\Base;
use FDSUS\Id;
use FDSUS\Lib\Dls\Notice;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\SheetCollection;
use FDSUS\Model\Task as TaskModel;

class SignUpSheet extends Base
{
    /** @var int  */
    public $shortcodeCount = 0;

    public function __construct()
    {
        parent::__construct();
        add_shortcode('sign_up_sheet', array(&$this, 'shortcode'));
    }

    /**
     * Enqueue plugin css and js files
     */
    public function addCssAndJsToSignUp()
    {
        wp_enqueue_script('jquery');
        wp_enqueue_style(Id::PREFIX . '-style');
        if (Settings::isEmailValidationEnabled()) {
            wp_enqueue_script(Id::PREFIX . '-mailcheck');
        }
        wp_enqueue_script('dlssus-js');
    }

    /**
     * Resolve `$_GET['task_id']` to only the task ids whose parent sheet is
     * actually visible on the frontend, so an id smuggled alongside a
     * legitimate one cannot ride past the sheet-level visibility guard above.
     *
     * @return int[]
     */
    protected function getAuthorizedTaskIds()
    {
        $taskIds = isset($_GET['task_id']) ? (array) $_GET['task_id'] : array();

        $authorizedTaskIds = array();
        foreach ($taskIds as $taskId) {
            $taskId = (int) $taskId;
            if ($taskId < 1) {
                continue;
            }

            $task = new TaskModel($taskId);
            $taskSheet = $task->getSheet();
            if (empty($taskSheet) || !$taskSheet->isPubliclyAccessible()) {
                continue;
            }

            $authorizedTaskIds[] = $taskId;
        }

        return $authorizedTaskIds;
    }

    /**
     * Main shortcode
     *
     * @param array $atts attributes from shortcode call
     *
     * @return string shortcode output
     */
    public function shortcode($atts)
    {
        /**
         * Filter sign_up_sheet shortcode attributes
         *
         * @param array $atts
         *
         * @return array
         * @since 2.2
         */
        $atts = apply_filters('fdsus_scode_sign_up_sheet_attributes', $atts);

        extract(
            shortcode_atts(
                array(
                    'id'                     => false,
                    'list_title'             => esc_html__('Current Sign-up Sheets', 'sign-up-sheets'),
                    'category_id'            => false, // Pro only - deprecated as of v2.1
                    'category_slug'          => false, // Pro only - allows comma-separated string
                    'list_title_is_category' => false, // Pro only
                ),
                $atts
            )
        );

        /**
         * Variables extracted from shortcode attributes above:
         * @var string|false $id
         * @var string|false $category_slug
         * @var string|false $category_id
         * @deprecated 2.1.0 Use $category_slug instead
         */        // Prevent shortcode from working if migration didn't finish
        $dbVersion = get_option('dls_sus_db_version');
        if (strpos($dbVersion, '1.0') === 0 || strpos($dbVersion, '2.0') === 0) {
            Notice::add('info', esc_html__('No sheet found, please contact the webmaster.', 'sign-up-sheets'), true);
        }

        $this->addCssAndJsToSignUp();

        /**
         * Fires before the [sign_up_sheet] shortcode, also used by the Sign-up Sheet block, builds its output
         *
         * @since 2.4.3
         */
        do_action('fdsus_before_sheet_shortcode_output');

        $args = array(
            'show_backlink' => false,
            'list_title'    => $list_title,
            'sheets'        => array(),
            'above_title'   => '',
        );

        ob_start();

        $forceOneSheet = false;
        if (!empty($_GET['sheet_id'])) {
            $id = (int)$_GET['sheet_id']; // ID overrides shortcode id if defined
        }
        if (!empty($_GET['sheet_id']) || !empty($_GET['task_id'])) {
            $args['show_backlink'] = true;
            $forceOneSheet = true;
        }
        $this->shortcodeCount++;

        // Get sheet id from task id
        if (!empty($_GET['task_id'])) {
            $firstTaskId = intval((is_array($_GET['task_id'])) ? current($_GET['task_id']) : $_GET['task_id']);
            $task = new TaskModel($firstTaskId);
            $id = $task->post_parent;
        }

        // Display individual sheet
        if ($id !== false || $forceOneSheet !== false) {
            if ($forceOneSheet && $this->shortcodeCount > 1) {
                return null;
            } // Do not process multiple short codes on one page

            global $post;
            $originalPost = $post;
            $sheet = new SheetModel($id, true);
            if (empty($sheet) || (is_a($sheet, 'FDSUS\Model\Sheet') && !$sheet->isVisibleOnFrontend())) {
                $this->locateTemplate('fdsus/sheet-none.php', true, false);
                return ob_get_clean();
            }

            // Gate password-protected sheets here instead of relying on later template and content filters
            if (is_a($sheet, 'FDSUS\Model\Sheet') && post_password_required($sheet->getData())) {
                echo get_the_password_form($sheet->getData());
                return ob_get_clean();
            }
            $post = is_a($sheet, 'FDSUS\Model\Sheet') ? $sheet->getData() : $sheet;
            setup_postdata($post);

            $args['authorized_task_ids'] = $this->getAuthorizedTaskIds();

            $this->locateTemplate('fdsus/sheet.php', true, false, $args);

            $post = $originalPost;
            setup_postdata($post);
            return ob_get_clean();
        }

        // Get all active
        $collectionArgs = array();

        /**
         * Filter for sheet collection arguments
         *
         * @param array $collectionArgs arguments for sheet collection query
         * @param array $atts           shortcode attributes
         *
         * @return array
         * @since 2.2.14
         */
        $collectionArgs = apply_filters('fdsus_scode_sign_up_sheet_collection_args', $collectionArgs, $atts);

        $sheetCollection = new SheetCollection();
        $sheets = $sheetCollection->get($collectionArgs);

        if (!empty($sheets)) {
            $args['sheets'] = $sheets;
        }
        ?>

        <?php
        // Add content above title (like removal message)
        $args['above_title'] = apply_filters(Id::PREFIX . '_above_listtitle', '');

        /**
         * Filter template arguments for sheet listing
         *
         * @param array        $args template arguments
         * @param SheetModel[] $sheets
         * @param array        $atts shortcode attributes
         *
         * @return array
         * @since 2.2
         */
        $args = apply_filters('fdsus_scode_sign_up_sheet_template_args', $args, $sheets, $atts);

        $this->locateTemplate('fdsus/sheet-list.php', true, false, $args);

        return ob_get_clean();
    }
}
