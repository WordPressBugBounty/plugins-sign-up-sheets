<?php

/**
 * Admin Sheet Export
 */

namespace FDSUS\Controller\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Model\Capabilities;
use FDSUS\Model\Data;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\SheetCollection as SheetCollectionModel;
use FDSUS\Model\Signup as SignupModel;
use FDSUS\Model\Task as TaskModel;
use WP_Post;
use WP_Query;
use wpdb;

class Export
{
    private $data;
    private $action = 'fdsus-export';

    /** @var bool */
    private $allsheets;

    public function __construct()
    {
        $this->data = new Data();
        add_action('current_screen', array(&$this, 'maybeProcessExport'));
        add_filter('views_edit-dlssus_sheet', array(&$this, 'addExportAllLink'), 10, 1);
        add_action('fdsus_edit_sheet_quick_info', array(&$this, 'addExportSheetLink'), 20, 1);
        add_action('fdsus_manage_signup_h1_suffix', array(&$this, 'addExportSheetLinkOnManageSignups'), 20, 1);
        add_filter('posts_where', array(&$this, 'modifyCollectionWhere'), 10, 2);
    }

    /**
     * Add export all link
     *
     * @param array $views
     *
     * @return mixed
     */
    public function addExportAllLink($views)
    {
        $views['export_all'] = sprintf(
            '<a href="%s">%s</a>',
            esc_url(admin_url(
                add_query_arg(
                    array(
                        'post_type'     => SheetModel::POST_TYPE,
                        'page'          => 'fdsus-manage',
                        'action'        => $this->action,
                        'export_nonce'  => wp_create_nonce('fdsus-export'),
                    ),
                    'edit.php'
                )
            )),
            esc_html__('Export All as CSV', 'sign-up-sheets')
        );
        return $views;
    }

    /**
     * @param $post
     *
     * @return string|null
     */
    public function getExportUrl($post)
    {
        return add_query_arg(
            array(
                'action'       => $this->action,
                'export_nonce' => wp_create_nonce('fdsus-export'),
            ),
            Settings::getManageSignupsPageUrl($post->ID)
        );
    }

    /**
     * Add export sheet link
     *
     * @param WP_Post $post
     */
    public function addExportSheetLink($post)
    {

        $html = $this->getExportDropdownHtml($post);
        echo apply_filters('fdsus_export_sheet_link_html', $html, $post);
    }

    /**
     * Add export sheet link on manage signups page
     *
     * @param SheetModel $sheet
     */
    public function addExportSheetLinkOnManageSignups($sheet)
    {

        $html = $this->getExportDropdownHtml($sheet);
        echo apply_filters('fdsus_manage_signups_export_link_html', $html, $sheet);
    }

    /**
     * Generate HTML for the export dropdown menu.
     *
     * Creates a dropdown menu with export options that can be filtered by other plugins.
     * The menu includes "Export as CSV" and conditionally "Copy Contacts" (Pro feature).
     *
     * @since 2.3.0
     *
     * @param WP_Post|SheetModel|int $sheet Sheet object, post object, or sheet ID.
     * @return string HTML markup for the export dropdown.
     */
    protected function getExportDropdownHtml($sheet)
    {
        $exportUrl = $this->getExportUrl($sheet);

        // Define base menu items
        $menu_items = array(
            'export_csv' => array(
                'label' => esc_html__('Export as CSV', 'sign-up-sheets'),
                'url' => $exportUrl,
                'icon' => 'dashicons-media-spreadsheet',
                'class' => '',
                'disabled' => false,
                'badge' => '',
                'data' => array(),
            ),
            'copy_contacts' => array(
                'label' => esc_html__('Copy Contacts', 'sign-up-sheets'),
                'url' => '',
                'icon' => 'dashicons-admin-users',
                'class' => 'fdsus-disabled-item fdsus-pro-setting',
                'disabled' => true,
                'badge' => '<span class="dls-sus-pro" title="' . esc_attr__('Pro Feature', 'sign-up-sheets') . '">' . esc_html__('Pro', 'sign-up-sheets') . '</span>',
                'data' => array(),
            ),
        );

        /**
         * Filters the export dropdown menu items.
         *
         * Allows plugins to modify, add, or remove items from the export dropdown menu.
         * Pro version uses this filter to enable the "Copy Contacts" functionality.
         *
         * @since 2.3.0
         *
         * @param array                $menu_items Array of menu item configurations.
         * @param WP_Post|SheetModel|int $sheet      Sheet object, post object, or sheet ID.
         */
        $menu_items = apply_filters('fdsus_export_dropdown_menu_items', $menu_items, $sheet);

        // Load template
        ob_start();
        include FDSUS_FREE_PLUGIN_DIR_PATH . 'templates/export-dropdown.php';
        return ob_get_clean();
    }

    /**
     * Maybe Process Export
     */
    public function maybeProcessExport()
    {
        if (!function_exists('\get_current_screen')) {
            return;
        }

        $screen = \get_current_screen();

        if (
            !isset($_GET['action']) || $_GET['action'] != $this->action
            || !is_a($screen, 'WP_Screen')
            || $screen->base != Id::PREFIX . '_sheet_page_fdsus-manage'
        ) {
            return;
        }

        if (!isset($_GET['export_nonce']) || !wp_verify_nonce($_GET['export_nonce'], 'fdsus-export')) {
            wp_die(esc_html__('Nonce verification failed.', 'sign-up-sheets'));
        }

        $sheetCaps = new Capabilities(SheetModel::POST_TYPE);

        if (isset($_GET['sheet_id'])) {
            if (!is_numeric($_GET['sheet_id'])) {
                wp_die(esc_html__('Invalid sheet ID.', 'sign-up-sheets'));
            }

            $sheet = new SheetModel((int)$_GET['sheet_id']);
            if (!is_object($sheet) || !$sheet->isValid()) {
                wp_die(esc_html__('No sign-up sheet found.', 'sign-up-sheets'));
            }

            if (!Capabilities::currentUserCanViewSignups($sheet->ID)) {
                wp_die(esc_html__('You do not have sufficient permissions to export this sheet.', 'sign-up-sheets'));
            }
        } elseif (
            !current_user_can($sheetCaps->get('edit_others_posts'))
            && !Capabilities::currentUserCanViewAllSignups()
        ) {
            wp_die(esc_html__('You do not have sufficient permissions to export all sheets.', 'sign-up-sheets'));
        }

        // Process Export
        $this->create();
    }

    /**
     * Get sheet row array
     *
     * @param SheetModel $sheet
     *
     * @return array
     */
    private function getSheetRowArray($sheet)
    {
        $row[] = $sheet->ID;
        $row[] = Id::toPlainText($sheet->post_title);
        $row[] = !$sheet->dlssus_use_task_dates && !empty($sheet->dlssus_start_date)
                ? date('Y-m-d', strtotime($sheet->dlssus_start_date)) : null;

        /**
         * Filter for row data after sheet title
         *
         * @param array      $row
         * @param SheetModel $sheet
         *
         * @return array
         * @since 2.2
         */
        $row = apply_filters('fdsus_export_row_after_sheet', $row, $sheet);

        return $row;
    }

    /**
     * Get task row array
     *
     * @param TaskModel  $task
     * @param SheetModel $sheet
     *
     * @return array
     */
    private function getTaskRowArray($task, $sheet)
    {
        $row = array();
        $row[] = $task->ID;
        $row[] = Id::toPlainText($task->post_title);

        /**
         * Filter for headers after task title
         *
         * @param array      $row
         * @param TaskModel  $task
         * @param SheetModel $sheet
         * @param bool       $isAllSheets
         *
         * @return array
         * @since 2.2
         */
        $row = apply_filters('fdsus_export_row_after_task', $row, $task, $sheet, $this->allsheets);

        return $row;
    }

    /**
     * Get signup row array
     *
     * @param SignupModel|int $signup
     * @param TaskModel       $task
     * @param SheetModel      $sheet
     *
     * @return array
     */
    public function getSignupRowArray($signup, $task, $sheet)
    {
        $row = array();

        if (!empty($signup)) {
            $row[] = $signup->ID;
            $row[] = $signup->dlssus_firstname;
            $row[] = $signup->dlssus_lastname;
            $row[] = $signup->dlssus_phone;
            $row[] = $signup->dlssus_email;
            $row[] = $signup->dlssus_address;
            $row[] = $signup->dlssus_city;
            $row[] = $signup->dlssus_state;
            $row[] = $signup->dlssus_zip;
            $row[] = !empty($signup->dlssus_user_id) ? $signup->dlssus_user_id : '';
        } else {
            $row = array('', '', '', '', '', '', '', '', '', '');
        }

        /**
         * Filter for headers after signup
         *
         * @param array       $row
         * @param SignupModel $signup
         * @param TaskModel   $task
         * @param SheetModel  $sheet
         * @param bool        $isAllSheets
         *
         * @return array
         * @since 2.2
         */
        $row = apply_filters('fdsus_export_row_after_signup', $row, $signup, $task, $sheet, $this->allsheets);

        return $row;
    }

    /**
     * Create export file with data
     */
    public function create()
    {
        if (isset($_GET['sheet_id'])) {
            $sheetId = (int)$_GET['sheet_id'];
            $sheets = array(new SheetModel($sheetId));
            $this->allsheets = false;
        } else {
            $sheetCollection = new SheetCollectionModel();
            $sheets = $sheetCollection->get();
            $this->allsheets = true;
        }

        header("Content-type: text/csv");
        header("Content-Disposition: attachment; filename=sign-up-sheets-" . date('Ymd-His') . ".csv");
        header("Pragma: no-cache");
        header("Expires: 0");

        $headersArray = array();
        $headersArray[] = esc_html__('Sheet ID', 'sign-up-sheets');
        $headersArray[] = esc_html__('Sheet Title', 'sign-up-sheets');
        $headersArray[] = esc_html__('Sheet Date', 'sign-up-sheets');

        /**
         * Filter for headers after sheet headers
         *
         * @param array        $headersArray
         * @param SheetModel[] $sheets
         *
         * @return array
         * @since 2.2
         */
        $headersArray = apply_filters('fdsus_export_headers_after_sheet', $headersArray, $sheets);

        $headersArray[] = esc_html__('Task ID', 'sign-up-sheets');
        $headersArray[] = esc_html__('Task Title', 'sign-up-sheets');

        /**
         * Filter for headers after task title
         *
         * @param array        $headersArray
         * @param SheetModel[] $sheets
         *
         * @return array
         * @since 2.2
         */
        $headersArray = apply_filters('fdsus_export_headers_after_task', $headersArray, $sheets);

        $headersArray[] = esc_html__('Sign-up ID', 'sign-up-sheets');
        $headersArray[] = esc_html__('Sign-up First Name', 'sign-up-sheets');
        $headersArray[] = esc_html__('Sign-up Last Name', 'sign-up-sheets');
        $headersArray[] = esc_html__('Sign-up Phone', 'sign-up-sheets');
        $headersArray[] = esc_html__('Sign-up Email', 'sign-up-sheets');
        $headersArray[] = esc_html__('Address', 'sign-up-sheets');
        $headersArray[] = esc_html__('City', 'sign-up-sheets');
        $headersArray[] = esc_html__('State', 'sign-up-sheets');
        $headersArray[] = esc_html__('Zip', 'sign-up-sheets');
        $headersArray[] = esc_html__('User ID', 'sign-up-sheets');

        /**
         * Filter for headers after core signup info
         *
         * @param array        $headersArray
         * @param SheetModel[] $sheets
         *
         * @return array
         * @since 2.2
         */
        $headersArray = apply_filters('fdsus_export_headers_core_signup_info', $headersArray, $sheets);

        $csv = $this->convertArrayToCsvRow($headersArray);

        // Build Body
        foreach ($sheets as $sheet) {
            if ($sheet instanceof WP_Post) {
                $sheet = new SheetModel($sheet);
            }
            $tasks = $sheet->getTasks();
            if (!empty($tasks)) {
                foreach ($tasks as $task) {
                    $signups = $task->getSignups();

                    for ($i = 0; $i < $task->dlssus_qty; $i++) {
                        /** @var SignupModel|int $signup */
                        $signup = !empty($signups[$i]) ? $signups[$i] : 0;
                        $rowArray = $this->getSheetRowArray($sheet);
                        $rowArray = array_merge($rowArray, $this->getTaskRowArray($task, $sheet));
                        $rowArray = array_merge($rowArray, $this->getSignupRowArray($signup, $task, $sheet));
                        $csv .= $this->convertArrayToCsvRow($rowArray);
                    }
                }
            }
        }
        echo $csv;
        exit;
    }

    /**
     * Convert array to CSV Row
     *
     * @param $array
     *
     * @return string
     */
    private function convertArrayToCsvRow($array)
    {
        $array = array_map(array(&$this, 'cleanCsv'), $array);
        return '"' . implode('","', $array) . '"' . PHP_EOL;
    }

    /**
     * Clean, escape and sanitize CSV values
     *
     * @param mixed $value input value, cast to string (arrays are joined with commas)
     *
     * @return string cleaned value
     */
    private function cleanCsv($value)
    {
        if (is_array($value)) {
            $value = implode(', ', array_filter($value, 'is_scalar'));
        } elseif (is_scalar($value) || (is_object($value) && method_exists($value, '__toString'))) {
            $value = (string)$value;
        } else {
            $value = '';
        }

        if ($value === '') {
            return $value;
        }

        // Prevent CSV Injection: prefix ' when the value starts with a formula trigger character
        if (strpbrk($value[0], "=@+-\"\t\r") !== false) {
            $value = "'" . $value;
        }

        // Escape double quotes
        $value = str_replace('"', '""', $value);

        return $value;
    }

    /**
     * Modify collection where for export
     *
     * @param string   $where   String containing where clauses
     * @param WP_Query $wpQuery Object
     *
     * @return string
     * @global wpdb    $wpdb
     */
    public function modifyCollectionWhere($where, $wpQuery)
    {
        if (!function_exists('\get_current_screen')) {
            return $where;
        }

        $screen = \get_current_screen();

        if (
            !isset($_GET['action']) || $_GET['action'] != $this->action
            || !is_a($screen, 'WP_Screen')
            || $screen->base != Id::PREFIX . '_page_fdsus-manage'
            || !is_admin()
            || is_single()
        ) {
            return $where;
        }

        global $wpdb;

        // Exclude sheets that have no tasks
        $where .= "AND {$wpdb->posts}.ID IN
            (SELECT DISTINCT {$wpdb->posts}.post_parent FROM {$wpdb->posts}
                WHERE {$wpdb->posts}.post_parent > 0
                AND {$wpdb->posts}.post_type = '" . TaskModel::POST_TYPE . "'
                AND {$wpdb->posts}.post_status = 'publish'
            )";

        return $where;
    }
}
