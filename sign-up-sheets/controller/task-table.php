<?php

/**
 * Tasks Table Controller
 */

namespace FDSUS\Controller;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Model\Capabilities;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Signup as SignupModel;
use FDSUS\Model\Task as TaskModel;
use FDSUS\Model\TaskTable as TaskTableModel;

class TaskTable extends Base
{
    /** @var SheetModel */
    public $sheet;

    /** @var TaskModel[] */
    public $tasks;

    /** @var array */
    public $config = array(
        'showSignupLink'                => false,
        'isFullCompact'                 => false,
        'displayAll'                    => false,
        'customFields'                  => array(),
        'displayCustomExtraFieldsCount' => 0,
        'lastRowKey'                    => 0,
        'spotIndex'                     => 1, // index of current spot
        'openSpots'                     => 0,
        'emptySignupColspan'            => 1,
        'showEmptySpotSignupLink'       => true,
    );

    /** @var TaskTableModel */
    public $table;

    /** @var Capabilities */
    protected $signupCaps;

    /** @var int number of table forms given an ID during this request */
    protected static $formCount = 0;

    /** @var string|null */
    protected $formId;

    /**
     * TaskTable constructor.
     *
     * @param SheetModel $sheet
     * @param array      $atts
     */
    public function __construct($sheet, $atts = array())
    {
        $this->sheet = $sheet;
        $this->signupCaps = new Capabilities(SignupModel::POST_TYPE);

        extract(shortcode_atts(array(
            'showSignupLink' => false,
            'emailSimplified' => false,
        ), $atts));

        /**
         * Variables extracted from shortcode attributes above:
         * @var string|false $showSignupLink
         * @var string|false $emailSimplified
         */
        $this->config['showSignupLink'] = $showSignupLink;
        $this->config['emailSimplified'] = $emailSimplified;

        $this->tasks = $this->sheet->getTasks();
        $this->table = new TaskTableModel($sheet, $this->config);

        $this->setVariables($atts);

        parent::__construct();
    }

    /**
     * Set variables
     */
    private function setVariables($excludedAtts = array())
    {
        $isAuthorizedAdminContext = is_admin() && current_user_can('edit_dlssus_sheets');
        $this->config['isFullCompact'] = $this->sheet->isFullCompact() && !$isAuthorizedAdminContext && !$this->config['emailSimplified'];
        $this->config['displayAll'] = Settings::isDisplayAllSignupDataEnabled() || $isAuthorizedAdminContext || $this->config['emailSimplified'];

        /**
         * Filters task table configs at the beginning of the process
         *
         * @param array      $config
         * @param SheetModel $sheet
         *
         * @return TaskTableModel
         * @since 2.2
         */
        $this->config = apply_filters('fdsus_tasktable-config-init', $this->config, $this->sheet);
    }

    /**
     * Build header output
     *
     * @return string
     */
    private function buildHeader()
    {
        $out = '';
        foreach ($this->table->header as $headerCell) {
            $out .= sprintf(
                '<th scope="col" class="%s %s">%s</th>',
                Id::PREFIX . '-tasktable-col-' . esc_attr($headerCell['slug']),
                esc_attr((string)$headerCell['class']),
                $headerCell['value']
            );
        }

        return '<tr>' . $out . '</tr>';
    }

    /**
     * Build Body
     *
     * @return string
     */
    private function buildbody()
    {
        $out = '';
        foreach ($this->table->rows as $row) {
            $out .= sprintf(
                '<tr class="%s" %s>',
                esc_attr((string)$row->class),
                $this->config['emailSimplified'] ? 'valign="top" align="left"' : ''
            );
            foreach ($row->cells as $cell) {
                $scope = '';
                if ($cell['element'] === 'th') {
                    $scope = ' scope="' . ($cell['rowspan'] > 1 ? 'rowgroup' : 'row') . '"';
                }
                $out .= sprintf(
                    '<%s class="%s %s"%s%s%s>%s</%s>',
                    $cell['element'] === 'th' ? 'th' : 'td',
                    Id::PREFIX . '-tasktable-col-' . esc_attr($cell['slug']),
                    esc_attr((string)$cell['class']),
                    $cell['colspan'] > 1 ? ' colspan="' . ((int)$cell['colspan']) . '"' : '',
                    $cell['rowspan'] > 1 ? ' rowspan="' . ((int)$cell['rowspan']) . '"' : '',
                    $scope,
                    $cell['value'],
                    $cell['element'] === 'th' ? 'th' : 'td'
                );
            }
            $out .= '</tr>';
        }

        return $out;
    }

    /**
     * Build Header Data
     */
    private function buildHeaderData()
    {
        // Remaining empty spots
        if ($this->config['displayAll'] && !$this->config['isFullCompact']) {
            if ($this->sheet->showEmail()) {
                $this->config['emptySignupColspan']++;
            }
            if ($this->sheet->showPhone()) {
                $this->config['emptySignupColspan']++;
            }
            if ($this->sheet->showAddress()) {
                $this->config['emptySignupColspan'] = $this->config['emptySignupColspan'] + 4;
            }
            if (is_admin()) {
                $this->config['emptySignupColspan']++;
            }
        }
        $this->config['emptySignupColspan'] += $this->config['displayCustomExtraFieldsCount'];

        /**
         * Filters task table model during header data after task title
         *
         * @param TaskTableModel $table
         * @param SheetModel     $sheet
         * @param array          $config
         *
         * @return TaskTableModel
         * @since 2.2
         */
        $this->table = apply_filters('fdsus_tasktable-table-before_header_data', $this->table, $this->sheet, $this->config);

        $this->table->addHeaderCell('task_title', esc_html(Settings::$text['task_title_label']['value']));

        /**
         * Filters task table model during header data after task title
         *
         * @param TaskTableModel $table
         * @param SheetModel     $sheet
         * @param array          $config
         *
         * @return TaskTableModel
         * @since 2.2
         */
        $this->table = apply_filters('fdsus_tasktable-table-header_data_after_task_title', $this->table, $this->sheet, $this->config);

        $this->table->addHeaderCell('name', esc_html__('Name', 'sign-up-sheets'));

        if ($this->config['displayAll']) {
            if ($this->sheet->showEmail()) {
                $this->table->addHeaderCell('email', esc_html__('E-mail', 'sign-up-sheets'));
            }
            if ($this->sheet->showPhone()) {
                $this->table->addHeaderCell('phone', esc_html__('Phone', 'sign-up-sheets'));
            }
            if ($this->sheet->showAddress()) {
                $this->table->addHeaderCell('address', esc_html__('Address', 'sign-up-sheets'));
                $this->table->addHeaderCell('city', esc_html__('City', 'sign-up-sheets'));
                $this->table->addHeaderCell('state', esc_html__('State', 'sign-up-sheets'));
                $this->table->addHeaderCell('zip', esc_html__('Zip', 'sign-up-sheets'));
            }
        }

        /**
         * Filters task table model during header data after core signup info
         *
         * @param TaskTableModel $table
         * @param SheetModel     $sheet
         * @param array          $config
         *
         * @return TaskTableModel
         * @since 2.2
         */
        $this->table = apply_filters('fdsus_tasktable-table-header_data_after_core_signup_info', $this->table, $this->sheet, $this->config);

        if ($this->config['displayAll'] && is_admin()) {
            $bulkActionsHtml = '';
            if (current_user_can($this->signupCaps->get('delete_others_posts'))) {
                $bulkActionsHtml = '<label>
                    <span class="screen-reader-text">' . esc_html__('Select all spots', 'sign-up-sheets') . '</span>
                    <input type="checkbox" value="" id="select-all-clear">
                </label>';
            }

            $this->table->addHeaderCell(
                'clear-checkbox',
                $bulkActionsHtml,
                'fdsus-col-clear'
            );
        }
    }

    /**
     * Build body data
     */
    private function buildBodyData()
    {
        $taskIndex = 0;
        foreach ($this->tasks as $task) {
            if (!Id::isPro() && $task->dlssus_task_row_type === 'header') {
                continue;
            }

            $taskIndex++;
            $continue = false;
            $this->config['taskRowCount'] = $task->dlssus_qty;
            $this->config['spotIndex'] = 1; // index at which to start displaying open spots
            $class['task_index'] = 'dlssus-task-' . $taskIndex;
            $class['last_task'] = (end($this->tasks) === $task) ? 'dls-sus-last-task' : null;
            $class['task_closed'] = ($this->sheet->isClosedForSignups() || $task->isClosedForSignups()) ? 'dls-sus-task-expired' : null;

            /**
             * Filters task table configs at the beginning of the task loop
             *
             * @param array      $config
             * @param SheetModel $sheet
             * @param TaskModel  $task
             *
             * @return TaskTableModel
             * @since 2.2
             */
            $this->config = apply_filters('fdsus_tasktable-config-task_loop_start', $this->config, $this->sheet, $task);

            /**
             * Filters task table model at the start of the task loop
             *
             * @param TaskTableModel $table
             * @param SheetModel     $sheet
             * @param TaskModel      $task
             * @param array          $config
             *
             * @return TaskTableModel
             * @since 2.2
             */
            $this->table = apply_filters('fdsus_tasktable-table-body_data_task_loop_start', $this->table, $this->sheet, $task, $this->config);

            /**
             * Filter continue flag at the start of the task loop
             *
             * @param bool      $continue
             * @param TaskModel $task
             *
             * @return bool
             * @since 2.2
             */
            $continue = apply_filters('fdsus_tasktable-continue-body_data_task_loop_start', $continue, $task);
            if ($continue) {
                continue;
            }

            $signups = $task->getSignups();
            $this->config['openSpots'] = $task->getOpenSpotCount();

            $signupIndex = 0;
            if (!$this->config['isFullCompact'] || $this->config['emailSimplified']) {
                if (!empty($signups) && is_array($signups)) {
                    foreach ($signups as $signup) {
                        $signupIndex++;
                        $class['task_first_row'] = $signupIndex === 1 ? 'fdsus-task-first-row' : null;
                        $class['last_spot'] = ($this->config['spotIndex'] == $task->dlssus_qty) ? 'fdsus-task-last-row' : null;
                        $rowClass = 'dls-sus-row dls-sus-filled ' . implode(' ', $class) . ' dls-sus-spot-' . ((int)$this->config['spotIndex']);
                        $this->config['lastRowKey'] = $this->table->addRow($signup->ID, $task->ID, $rowClass);

                        /**
                         * Filters task table model at the start of the signup loop
                         *
                         * @param TaskTableModel $table
                         * @param SheetModel     $sheet
                         * @param TaskModel      $task
                         * @param SignupModel    $signup
                         * @param array          $config
                         *
                         * @return TaskTableModel
                         * @since 2.2
                         */
                        $this->table = apply_filters(
                            'fdsus_tasktable-table-body_data_signup_loop_start',
                            $this->table,
                            $this->sheet,
                            $task,
                            $signup,
                            $this->config
                        );

                        // Task Title (if at least one spot is filled)
                        if (($this->config['spotIndex'] === 1)) {
                            $this->table->addRowCell(
                                'auto',
                                'task_title',
                                wp_kses_post($task->post_title),
                                '',
                                1,
                                $this->config['taskRowCount'],
                                'th'
                            );
                        }

                        /**
                         * Filters task table model in the signup loop after the task title
                         *
                         * @param TaskTableModel $table
                         * @param SheetModel     $sheet
                         * @param TaskModel      $task
                         * @param SignupModel    $signup
                         * @param array          $config
                         *
                         * @return TaskTableModel
                         * @since 2.2
                         */
                        $this->table = apply_filters(
                            'fdsus_tasktable-table-body_data_signup_loop_after_task_title',
                            $this->table,
                            $this->sheet,
                            $task,
                            $signup,
                            $this->config
                        );

                        // Spot Number and Name
                        if ($this->config['displayAll']) {
                            $name = fdsus_esc_html($signup->dlssus_firstname . ' ' . $signup->dlssus_lastname);
                        } else {
                            $name = fdsus_esc_html($signup->dlssus_firstname . ' ' . substr($signup->dlssus_lastname, 0, 1)) . '.';
                        }

                        // Wrap name in span
                        $name = '<span class="fdsus-name">' . $name . '</span>';

                        /**
                         * Filter for signup name
                         *
                         * The incoming name is already escaped, and it is not escaped again after this filter runs.
                         * Callbacks that print sign-up data (e.g. from $signup fields or its user) must escape it
                         * with fdsus_esc_html(), which also encodes square brackets, since the output can be
                         * rescanned for shortcodes (e.g. block embeds, page builders). Apply it to the data only,
                         * not to the whole returned markup, so intentional brackets in callback markup are kept.
                         *
                         * @param string      $name
                         * @param SheetModel  $sheet
                         * @param TaskModel   $task
                         * @param SignupModel $signup
                         * @param array       $config
                         *
                         * @return string
                         * @since 2.2
                         */
                        $name = apply_filters('fdsus_tasktable_signup_name', $name, $this->sheet, $task, $signup, $this->config);

                        $cellValue = sprintf(
                            '<span class="dls-sus-spot-num">%s</span> <span>%s</span>',
                            /* translators: %d is replaced with the spot number */
                            sprintf(esc_html__('#%d:', 'sign-up-sheets'), (int)$this->config['spotIndex']),
                            $name
                        );
                        $this->table->addRowCell('auto', 'name', $cellValue);

                        if ($this->config['displayAll']) {
                            $detailCells = array();
                            if ($this->sheet->showEmail()) {
                                $detailCells['email'] = $signup->dlssus_email;
                            }
                            if ($this->sheet->showPhone()) {
                                $detailCells['phone'] = $signup->dlssus_phone;
                            }
                            if ($this->sheet->showAddress()) {
                                $detailCells['address'] = $signup->dlssus_address;
                                $detailCells['city'] = $signup->dlssus_city;
                                $detailCells['state'] = $signup->dlssus_state;
                                $detailCells['zip'] = $signup->dlssus_zip;
                            }
                            foreach ($detailCells as $cellKey => $detailValue) {
                                $this->table->addRowCell('auto', $cellKey, fdsus_esc_html($detailValue));
                            }
                        }

                        /**
                         * Filters task table model at the start of the task loop
                         *
                         * @param TaskTableModel $table
                         * @param SheetModel     $sheet
                         * @param TaskModel      $task
                         * @param SignupModel    $signup
                         * @param array          $config
                         *
                         * @return TaskTableModel
                         * @since 2.2
                         */
                        $this->table = apply_filters('fdsus_tasktable-table-body_data_signup_loop_after_core_signup_info', $this->table, $this->sheet, $task, $signup, $this->config);

                        // Clear Checkbox
                        if ($this->config['displayAll'] && is_admin()) {
                            $clear_url = wp_nonce_url(
                                '?post_type=' . SheetModel::POST_TYPE . '&amp;action=clear&amp;page=fdsus-manage&amp;sheet_id=' . (int)$_GET['sheet_id'] . '&amp;clear=' . (int)$signup->ID,
                                'clear-signup_' . (int)$signup->ID,
                                'manage_signup_nonce'
                            );
                            $userDisplay = '(not logged in)';
                            if ($user = get_userdata($signup->dlssus_user_id)) {
                                $userDisplay = '<a href="' . esc_url(get_edit_profile_url($user->ID)) . '">' . esc_html($user->user_login) . '</a>';
                            }

                            $cellValue = '';

                            // Delete sign-up control
                            $cellValue .= '<span class="delete">';
                            if (current_user_can($this->signupCaps->get('delete_others_posts'))) {
                                $cellValue .= sprintf(
                                    '<label>
                                        <span class="screen-reader-text">%s</span>
                                        <input type="checkbox" name="clear[]" value="' . (int)$signup->ID . '" class="clear-checkbox">
                                    </label>',
                                    esc_html(sprintf(
                                        /* translators: %s is replaced with the index of the spot within the current task */
                                        __('Select spot #%s to clear', 'sign-up-sheets'),
                                        (int)$this->config['spotIndex']
                                    ))
                                );
                            }
                            if ($signup->currentUserCanDelete()) {
                                $cellValue .= sprintf(
                                    '<a href="' . esc_attr($clear_url) . '" aria-label="%1$s" title="%1$s" %2$s>
                                            <i class="dashicons dashicons-trash" aria-hidden="true"></i>
                                        </a>',
                                    esc_html__('Clear Spot Now', 'sign-up-sheets'),
                                    'onclick="return confirm(\'' . esc_html__('This will permanently remove this sign-up.', 'sign-up-sheets') . '\');"'
                                );
                            }
                            $cellValue .= '</span>';

                            // Edit sign-up control
                            if ($signup->currentUserCanEdit()) {
                                $cellValue .= '<a href="' . esc_url(Settings::getAdminEditSignupPageUrl($signup->ID, (int)$_GET['sheet_id'])) . '">
                                    <span class="screen-reader-text">' . esc_html__('Edit', 'sign-up-sheets') . '</span>
                                    <i class="dashicons dashicons-edit" aria-hidden="true"></i>
                                </a>';
                            }

                            // Info toggletip
                            $cellValue .= sprintf(
                                '
                                <div class="fdsus-toggletip">
                                    <a href="#/" aria-expanded="false"
                                        id="fdsus-signup-metadata-control-' . (int)$signup->ID . '"
                                        aria-controls="fdsus-signup-metadata-detail-' . (int)$signup->ID . '">
                                        <span class="screen-reader-text">' . esc_html__('Additional Details', 'sign-up-sheets') . '</span>
                                        <i class="dashicons dashicons-info" aria-hidden="true"></i>
                                    </a>
                                    <div role="region" hidden=""
                                        id="fdsus-signup-metadata-detail-' . (int)$signup->ID . '"
                                        aria-labelledby="fdsus-signup-metadata-control-' . (int)$signup->ID . '">
                                        <ul class="fdsus-signup-metadata">
                                            <li>' . esc_html__('Added', 'sign-up-sheets') . ': %1$s</li>
                                            <li>' . esc_html__('Updated', 'sign-up-sheets') . ': %2$s</li>
                                            <li>' . esc_html__('Linked user', 'sign-up-sheets') . ':  %3$s</li>
                                        </ul>
                                    </div>
                                </div>
                                ',
                                date('Y-m-d ' . get_option('time_format'), strtotime($signup->post_date)),
                                date('Y-m-d ' . get_option('time_format'), strtotime($signup->post_modified)),
                                $userDisplay
                            );
                            $this->table->addRowCell('auto', 'clear-checkbox', $cellValue, 'fdsus-col-clear');
                        }

                        $this->config['spotIndex']++;
                    }
                }
            }

            // Remaining empty spots
            for ($i = $this->config['spotIndex']; $i <= $this->config['taskRowCount']; $i++) {
                $this->config['spotIndex'] = $i;

                // Add a row (if a cell will be added later)
                if ($i === 1 || $this->config['showEmptySpotSignupLink']) {
                    $class['task_first_row'] = $this->config['spotIndex'] === 1 ? 'fdsus-task-first-row' : null;
                    $class['last_spot'] = ($i == $task->dlssus_qty) ? 'fdsus-task-last-row' : null;

                    $rowClass = 'dls-sus-row dls-sus-empty ' . implode(' ', $class) . ' dls-sus-spot-' . $i;
                    $this->config['lastRowKey'] = $this->table->addRow(0, $task->ID, $rowClass);
                }

                /**
                 * Filters task table model body empty fields at the start
                 *
                 * @param TaskTableModel $table
                 * @param SheetModel     $sheet
                 * @param TaskModel      $task
                 * @param array          $config
                 *
                 * @return TaskTableModel
                 * @since 2.2
                 */
                $this->table = apply_filters(
                    'fdsus_tasktable-table-body_data_empty_start',
                    $this->table,
                    $this->sheet,
                    $task,
                    $this->config
                );

                if ($i === 1) {
                    // Task title (if all spots are empty)
                    $this->table->addRowCell(
                        'auto',
                        'task_title',
                        wp_kses_post($task->post_title),
                        '',
                        1,
                        $this->config['taskRowCount'],
                        'th'
                    );
                }

                /**
                 * Filters task table model body empty fields after task title
                 *
                 * @param TaskTableModel $table
                 * @param SheetModel     $sheet
                 * @param TaskModel      $task
                 * @param array          $config
                 *
                 * @return TaskTableModel
                 * @since 2.2
                 */
                $this->table = apply_filters(
                    'fdsus_tasktable-table-body_data_empty_after_task_title',
                    $this->table,
                    $this->sheet,
                    $task,
                    $this->config
                );

                if ($this->config['showEmptySpotSignupLink']) {
                    // Set signup link
                    if ($this->config['showSignupLink'] && !$this->sheet->isClosedForSignups() && !$task->isClosedForSignups()) {
                        $signupLink = $task->getSignupLink();
                    } else {
                        $signupLink = esc_html__('(empty)', 'sign-up-sheets');
                        if (is_admin() && current_user_can($this->signupCaps->get('create_posts'))) {
                            $signupLink .= '
                                <a href="' . esc_url(Settings::getAdminEditSignupPageUrl($task->ID, (int)$_GET['sheet_id'], 'add')) . '">
                                    <span class="screen-reader-text">' . esc_html__('Add Sign-up', 'sign-up-sheets') . '</span>
                                    <i class="dashicons dashicons-plus" aria-hidden="true"></i>
                                </a>';
                        }
                    }
                    if ($this->sheet->isClosedForSignups() || $task->isClosedForSignups()) {
                        $signupLink .= esc_html__(' - sign-ups closed', 'sign-up-sheets');
                    }

                    /**
                     * Filters sign-up link
                     *
                     * @param string     $signupLink
                     * @param SheetModel $sheet
                     * @param TaskModel  $task
                     * @param int        $spotIndex
                     *
                     * @return string
                     * @since 2.2
                     */
                    $signupLink = apply_filters('fdsus_signup_link', $signupLink, $this->sheet, $task, $i);
                    $signupLink = wp_kses_post($signupLink);

                    // Spot Number and Name
                    $cellValue = '<span class="dls-sus-spot-num">#' . $i . ':</span>' . ' ' . $signupLink;
                    $this->table->addRowCell('auto', 'name', $cellValue, '', $this->config['emptySignupColspan']);
                }
            }
        }
        reset($this->tasks);
    }

    /**
     * Get this table's form ID, unique per page
     *
     * The first form keeps the plain "sus_form" so existing custom CSS/JS still matches it.
     *
     * @return string
     */
    public function getFormId()
    {
        // Head and excerpt renders (SEO plugins, etc) are not displayed, so they must not use up an ID
        if (doing_action('wp_head') || doing_filter('get_the_excerpt')) {
            return 'sus_form';
        }

        if ($this->formId === null) {
            self::$formCount++;
            $this->formId = self::$formCount === 1 ? 'sus_form' : 'sus_form-' . self::$formCount;
        }

        return $this->formId;
    }

    /**
     * Get "Clear Selected" button HTML (links to the task table form via form attribute)
     *
     * @return string
     */
    public function getClearSelectedButton()
    {
        if (!is_admin() || !current_user_can($this->signupCaps->get('delete_others_posts'))) {
            return '';
        }
        return '<button type="submit" form="' . esc_attr($this->getFormId()) . '" name="action" value="clear" class="button">'
            . esc_html__('Clear Selected', 'sign-up-sheets')
            . '</button>';
    }

    /**
     * Get display code for tasks table (back and front-end)
     *
     * @param bool $echo
     * @param bool $emailSimplified
     *
     * @return string|void
     */
    public function output($echo = true, $emailSimplified = false)
    {
        ob_start();

        if (empty($this->tasks)) : ?>
            <p><?php esc_html_e('No tasks were found.', 'sign-up-sheets'); ?></p>
            <?php
            if ($echo) {
                echo ob_get_clean();
                return;
            }
            return ob_get_clean();
        endif;

        // Header
        $this->buildHeaderData();
        $header = $this->buildHeader();

        // Body
        $this->buildBodyData();
        $body = $this->buildBody();

        // Form URL
        $formUrl = add_query_arg(
            array('task_id' => $this->tasks[key($this->tasks)]->ID),
            (string)fdsus_request_url(array('action', 'status', 'tasks', 'signups', 'notice'))
        );

        // Build Table
        ?>
        <?php $clearSelectedBtn = $this->getClearSelectedButton(); ?>
        <?php if (!$emailSimplified) :
            ?><form action="<?php echo fdsus_esc_url($formUrl); ?>" method="<?php echo is_admin() ? 'post' : 'get' ?>" id="<?php echo esc_attr($this->getFormId()) ?>" class="fdsus-form"><?php
        endif; ?>
            <table class="dls-sus-tasks <?php echo is_admin() ? 'wp-list-table widefat' : null; ?>" <?php if ($emailSimplified) :
                ?>cellspacing="0" cellpadding="5" border="1"<?php
                                        endif; ?>>
                <thead><?php echo $header; ?></thead>
                <?php if (!$emailSimplified) :
                    ?><tfoot><?php echo $header; ?></tfoot><?php
                endif; ?>
                <tbody><?php echo $body; ?></tbody>
            </table>
            <input type="hidden" name="task_id" value="<?php echo esc_attr($this->tasks[key($this->tasks)]->ID) ?>"/>
            <?php
            /**
             * Action that runs after the Task Table <table> is output
             *
             * @param SheetModel $sheet
             * @param array      $config
             *
             * @since 2.2
             */
            do_action('fdsus_tasktable_after_table', $this->sheet, $this->config);

            if (is_admin()) {
                wp_nonce_field('clear-multiple-signups_' . (int)$this->sheet->ID, 'manage_signup_nonce');
            }
            echo $clearSelectedBtn;
            ?>
        <?php if (!$emailSimplified) :
            ?></form><?php
        endif; ?>
        <?php

        if (is_admin() && current_user_can($this->signupCaps->get('delete_others_posts'))) {
            ?>
            <script type="text/javascript">
            document.addEventListener('DOMContentLoaded', function() {
                const form = document.getElementById('<?php echo esc_js($this->getFormId()); ?>');
                const selectAllCheckbox = document.getElementById('select-all-clear');
                const checkboxes = document.querySelectorAll('.clear-checkbox');

                if (!form) {
                    return;
                }

                // Update select-all checkbox behavior
                if (selectAllCheckbox) {
                    selectAllCheckbox.addEventListener('change', function() {
                        checkboxes.forEach(checkbox => {
                            checkbox.checked = this.checked;
                        });
                    });

                    checkboxes.forEach(checkbox => {
                        checkbox.addEventListener('change', function() {
                            selectAllCheckbox.checked = Array.from(checkboxes).every(cb => cb.checked);
                        });
                    });
                }

                // Handle form submission
                form.addEventListener('submit', function(e) {
                    const selectedCheckboxes = Array.from(checkboxes).filter(cb => cb.checked);

                    if (selectedCheckboxes.length === 0) {
                        e.preventDefault();
                        alert('<?php echo esc_js(__('Please select at least one sign-up', 'sign-up-sheets')); ?>');
                        return false;
                    }

                    const confirmMessage = '<?php echo esc_js(__('This will permanently remove all selected sign-ups.', 'sign-up-sheets')); ?>';
                    if (!confirm(confirmMessage)) {
                        e.preventDefault();
                        return false;
                    }
                });
            });
            </script>
            <?php
        }
        ?>

        <?php if ($echo) {
            echo ob_get_clean();
            return;
        }
        return ob_get_clean();
    }
}
