<?php

/**
 * Admin Page: Manage Sign-ups
 */

namespace FDSUS\Controller\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Controller\TaskTable as TaskTableController;
use FDSUS\Id;
use FDSUS\Lib\Dls\Notice;
use FDSUS\Model\Capabilities;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Signup as SignupModel;
use WP_Post;

class ManageSignups extends PageBase
{
    /** @var string */
    protected $menuSlug = 'fdsus-manage';
    protected $parentMenuSlug = 'edit.php?post_type=' . SheetModel::POST_TYPE;
    protected $hideInParentMenu = true;

    public function __construct()
    {
        parent::__construct();
        add_action('admin_menu', array(&$this, 'menu'));
        add_action('init', array(&$this, 'maybeProcessClear'), 9);
        add_action('fdsus_edit_sheet_quick_info', array(&$this, 'addManageSheetLinkOnEditSheet'), 10, 1);
        add_filter('post_row_actions', array(&$this, 'addPostRowAction'), 10, 2);
    }

    /**
     * Menu
     */
    public function menu()
    {
        $signupCaps = new Capabilities(SignupModel::POST_TYPE);

        add_submenu_page(
            $this->parentMenuSlug,
            esc_html($this->getPageTitle()),
            '',
            $signupCaps->get('edit_posts'),
            $this->menuSlug,
            array(&$this, 'page')
        );
    }

    /**
     * Page
     */
    public function page()
    {
        $sheetCaps = new Capabilities(SheetModel::POST_TYPE);

        if (empty($_GET['sheet_id']) || !is_numeric($_GET['sheet_id'])) {
            wp_die(esc_html__('Missing or invalid sheet ID.', 'sign-up-sheets'));
        }

        $sheet = new SheetModel((int)$_GET['sheet_id']);
        if (!is_object($sheet) || !$sheet->isValid()) {
            wp_die(esc_html__('No sign-up sheet found.', 'sign-up-sheets'));
        }

        if (!current_user_can($sheetCaps->get('edit_post'), $sheet->ID)) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'sign-up-sheets'));
        }
        ?>

        <div class="wrap dls_sus">
            <h1>
                <?php echo esc_html($this->getPageTitle()); ?>
                <span class="fdsus-manage-h1-suffix">
                    <a href="<?php echo esc_attr(get_permalink($sheet->getData())); ?>" class="add-new-h2 page-title-action"><?php esc_html_e('View Sheet', 'sign-up-sheets'); ?></a>
                    <?php if (current_user_can($sheetCaps->get('edit_others_posts'))) : ?>
                        <a href="<?php echo esc_attr(get_edit_post_link($sheet->getData())); ?>" class="add-new-h2 page-title-action"><?php esc_html_e('Edit Sheet', 'sign-up-sheets'); ?></a>
                    <?php endif; ?>
                    <?php do_action('fdsus_manage_signup_h1_suffix', $sheet); ?>
                </span>
            </h1>

            <h3><?php echo wp_kses_post($sheet->post_title); ?></h3>
            <p>
                <?php esc_html_e('Date', 'sign-up-sheets'); ?>:
                <?php echo(empty($sheet->dlssus_date)
                    ? esc_html__('N/A', 'sign-up-sheets')
                    : date(get_option('date_format'), strtotime($sheet->dlssus_date))
                ); ?>
            </p>

            <div class="dls-sus-sheet-details"><?php echo nl2br(wp_kses_post($sheet->post_content)); ?></div>

            <?php $taskTableController = new TaskTableController($sheet); ?>
            <h4 style="display:flex; justify-content:space-between; align-items:center;">
                <?php esc_html_e('Sign-ups', 'sign-up-sheets'); ?>
                <?php echo $taskTableController->getClearSelectedButton(); ?>
            </h4>

            <?php $taskTableController->output();
            ?>

        </div><!-- .wrap -->

        <?php
    }

    /**
     * Process clearing of spots if it needs to be
     */
    public function maybeProcessClear()
    {
        if (empty($_REQUEST['clear'])) {
            return;
        }

        $idsToClear = array();
        if (!empty($_POST['clear']) && is_array($_POST['clear'])) {
            $idsToClear = $_POST['clear'];
        } elseif (!empty($_GET['clear'])) {
            $idsToClear = (int)$_GET['clear'];
        }

        $sheetId = isset($_GET['sheet_id']) ? absint($_GET['sheet_id']) : 0;

        if (empty($idsToClear) || empty($sheetId)) {
            return;
        }

        if (
            (
                is_array($idsToClear)
                && (
                    !isset($_POST['manage_signup_nonce'])
                    || !wp_verify_nonce($_POST['manage_signup_nonce'], 'clear-multiple-signups_' . $sheetId)
                )
            )
            || (
                !is_array($idsToClear)
                && (
                    !isset($_GET['manage_signup_nonce'])
                    || !wp_verify_nonce($_GET['manage_signup_nonce'], 'clear-signup_' . $idsToClear)
                )
            )
        ) {
            Notice::add(
                'error',
                esc_html__('Manage sign-up sheet nonce not valid', 'sign-up-sheets'),
                false,
                Id::PREFIX . '-manage-signup-nonce-invalid'
            );
            return;
        }

        $sheet = new SheetModel($sheetId);
        if (!$sheet->isValid() || $sheet->post_type !== SheetModel::POST_TYPE) {
            Notice::add('error', esc_html__('Invalid Sheet', 'sign-up-sheets'), false, 'fdsus-sheet-invalid');
            return;
        }

        // Same sheet-level gate as page(); deleteSignups() still checks each sign-up
        $sheetCaps = new Capabilities(SheetModel::POST_TYPE);
        if (!current_user_can($sheetCaps->get('edit_post'), $sheet->ID)) {
            Notice::add(
                'error',
                esc_html__('You do not have sufficient permissions to access this page.', 'sign-up-sheets'),
                false,
                'fdsus-clear-not-permitted'
            );
            return;
        }

        $result = $sheet->deleteSignups($idsToClear);

        if (is_wp_error($result)) {
            Notice::add('error', $result->get_error_message(), false, 'fdsus-clear-error');
            return;
        }

        Notice::add('success', esc_html__('Spot(s) cleared.', 'sign-up-sheets'), false, 'fdsus-clear-success');
    }

    /**
     * Add manage sheet link on edit sheet page
     *
     * @param WP_Post $post
     */
    public function addManageSheetLinkOnEditSheet($post)
    {
        echo sprintf(
            '<a href="%s" id="dls-sus-manage-signups" class="quick-info-item">%s</a>',
            esc_url(admin_url(
                add_query_arg(
                    array(
                        'post_type' => SheetModel::POST_TYPE,
                        'page'      => $this->menuSlug,
                        'sheet_id'  => (int)$post->ID,
                    ),
                    'edit.php'
                )
            )),
            esc_html($this->getPageTitle())
        );
    }

    /**
     * Add post row action item.
     *
     * @param array  $actions
     * @param object $post
     *
     * @return mixed
     */
    public function addPostRowAction($actions, $post)
    {
        if ($post->post_type !== SheetModel::POST_TYPE || $post->post_status === 'trash') {
            return $actions;
        }

        $actions['fdsus-manage'] = sprintf(
            '<a href="%s" title="" rel="permalink">%s</a>',
            esc_url(Settings::getManageSignupsPageUrl($post->ID)),
            esc_html($this->getPageTitle())
        );

        return $actions;
    }

    /**
     * Get the page title.
     *
     * @return string|null
     */
    protected function getPageTitle()
    {
        $pageTitle = __('View Sign-ups', 'sign-up-sheets');
        $sheetCaps = new Capabilities(SheetModel::POST_TYPE);
        if (current_user_can($sheetCaps->get('edit_others_posts'))) {
            $pageTitle = __('Manage Sign-ups', 'sign-up-sheets');
        }

        return $pageTitle;
    }
}
