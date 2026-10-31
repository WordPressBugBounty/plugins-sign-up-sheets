<?php

/**
 * Admin Page: Settings
 */

namespace FDSUS\Controller\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use Exception;
use FDSUS\Controller\Admin\MetaBox as AdminMetaBoxController;
use FDSUS\Controller\Migrate;
use FDSUS\Id;
use FDSUS\Lib\Dls\Notice;
use FDSUS\Model\Settings as SettingsModel;
use FDSUS\Model\SettingsMetaBoxes;
use FDSUS\Model\Sheet as SheetModel;
use WP_Screen;

class Settings extends PageBase
{
    /** @var string  */
    protected $menuSlug = SettingsModel::MENU_SLUG_LEGACY;

    /** @var bool */
    protected $hideInParentMenu = true;

    /** @var string */
    protected $parentMenuSlug = 'edit.php?post_type=dlssus_sheet';

    public function __construct()
    {
        add_action('current_screen', array(&$this, 'migrateNotice'));
        add_action('admin_init', array(&$this, 'maybeShowSavedNotice'));
        add_action('admin_init', array(&$this, 'maybeShowResetNotice'));
        add_action('admin_init', array(&$this, 'maybeProcessReset'));
        add_action('admin_init', array(&$this, 'maybeProcessSave'));
        add_action('admin_menu', array(&$this, 'menu'));

        if (
            isset($_POST['mode'])
            && $_POST['mode'] == 'submitted'
            && isset($_POST['return_path'])
            && $_POST['return_path'] == 'true'
        ) {
            add_action('phpmailer_init', array($this, 'fixReturnPath'));
        }

        parent::__construct();
    }

    /**
     * Menu
     */
    public function menu()
    {
        add_submenu_page(
            'edit.php?post_type=' . SheetModel::POST_TYPE,
            esc_html__('Sign-up Sheets Settings (Legacy)', 'sign-up-sheets'),
            esc_html__('Settings (Legacy)', 'sign-up-sheets'),
            'manage_options',
            $this->menuSlug,
            array(&$this, 'page')
        );
    }

    /**
     * Page
     */
    public function page()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'sign-up-sheets'));
        }
        $modernUrl = admin_url(add_query_arg(
            ['post_type' => SheetModel::POST_TYPE, 'page' => 'fdsus-settings'],
            'edit.php'
        ));
        $revampNotice = sprintf(
            /* translators: %s: URL to modern settings page */
            __('This is the legacy Settings page. <a href="%s">Switch to the new Settings page</a>.', 'sign-up-sheets'),
            esc_url($modernUrl)
        );
        ?>
        <div class="wrap dls_sus metabox-holder">
            <div class="fdsus-settings-page-header">
                <h1>
                    <?php esc_html_e('Sign-up Sheets', 'sign-up-sheets'); ?>
                    <?php if (Id::isPro()) :
                        ?><sup class="dls-sus-pro">Pro</sup><?php
                    endif; ?>
                    <?php esc_html_e('Settings', 'sign-up-sheets'); ?>
                </h1>
                <span class="fdsus-settings-revamp-notice"><span class="dashicons dashicons-lightbulb" aria-hidden="true"></span><span><?php echo wp_kses_post($revampNotice); ?></span></span>
            </div>
            <hr class="wp-header-end">
            <p style="text-align: right;"><a href="#" class="dls-sus-expand-all-postbox"><?php esc_html_e('+ Expand All', 'sign-up-sheets'); ?></a></p>
            <form name="dls-sus-form" class="dls-sus-settings" method="post" action="<?php echo esc_url($this->data->getSettingsUrl()) ?>">

                <?php
                $screen = get_current_screen();
                $metabox = new AdminMetaBoxController($screen->id);
                $settingsMetaBoxModel = new SettingsMetaBoxes();
                foreach ($settingsMetaBoxModel->getData() as $metaBoxData) {
                    $metabox->add($metaBoxData);
                }
                $metabox->output();
                ?>
                <hr />
                <p class="submit">
                    <?php
                    wp_nonce_field('fdsus-settings-update', '_fdsus-nonce');
                    wp_nonce_field('meta-box-order', 'meta-box-order-nonce', false);
                    wp_nonce_field('closedpostboxes', 'closedpostboxesnonce', false);
                    ?>
                    <input type="hidden" name="<?php echo esc_attr($this->hiddenFieldName); ?>" value="<?php echo esc_attr($this->hiddenFieldValue) ?>">
                    <input type="submit" name="Submit" class="button-primary" value="<?php esc_attr_e('Save Changes', 'sign-up-sheets'); ?>" />
                </p>

            </form>
        </div><!-- .wrap -->
        <?php
    }

    /**
     * Maybe display migrate notice
     *
     * @param WP_Screen $currentScreen Current WP_Screen object.
     *
     * @return void
     */
    public function migrateNotice($currentScreen)
    {
        if (!$this->isCurrentScreen($currentScreen)) {
            return;
        }

        if (!empty($_GET['migrate']) && $_GET['migrate'] == 'rerun-2.1') {
            // Verify nonce for CSRF protection
            if (!isset($_GET['_fdsus-migrate-nonce']) || !wp_verify_nonce($_GET['_fdsus-migrate-nonce'], 'fdsus-migrate-rerun')) {
                wp_die(esc_html__('Invalid request.', 'sign-up-sheets'));
            }

            if (!current_user_can('manage_options')) {
                wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'sign-up-sheets'));
            }

            if (FDSUS_DISABLE_MIGRATE_2_0_to_2_1) {
                Notice::add(
                    'warning',
                    esc_html__('Sorry, I cannot rerun migration.  The migration logic is currently disabled with the FDSUS_DISABLE_MIGRATE_2_0_to_2_1 configuration.', 'sign-up-sheets'),
                    false,
                    'dlssus-migrate-disabled'
                );
                return;
            }

            $migrate = new Migrate();
            delete_transient('dlssus_migration_running');
            delete_transient('dlssus_migration_timeout_rerun_count');
            $migrate->run(true);

            Notice::add(
                'info',
                esc_html__('Sign-up Sheets database upgrade has been triggered.', 'sign-up-sheets'),
                false,
                'dlssus-migrate-status'
            );
        }
    }

    /**
     * Maybe process reset of all settings
     *
     * @throws Exception
     */
    public function maybeProcessReset(): void
    {
        static $processed = false;
        if ($processed || empty($_GET['fdsus-reset']) || $_GET['fdsus-reset'] !== 'all') {
            return;
        }
        if (empty($_GET['page']) || $_GET['page'] !== $this->menuSlug) {
            return;
        }
        $processed = true;

        if (!isset($_GET['_fdsus-nonce']) || !wp_verify_nonce($_GET['_fdsus-nonce'], 'fdsus-settings-reset')) {
            wp_die(esc_html__('Invalid request.', 'sign-up-sheets'));
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'sign-up-sheets'));
        }

        $this->performReset();

        wp_safe_redirect(add_query_arg('fdsus-settings-reset', '1', $this->getPageUrl()));
        exit;
    }

    /**
     * Reset all plugin settings to defaults.
     *
     * Deletes every option registered in SettingsMetaBoxes (including any
     * options added by the Pro plugin via the fdsus_settings_page_options
     * filter), fires the before/after reset hooks, flushes rewrite rules,
     * and resets the user meta-box order.
     *
     * @return int Number of options deleted.
     * @throws Exception
     */
    public function performReset(): int
    {
        $numberDeleted = 0;
        $settingsMetaBoxModel = new SettingsMetaBoxes();

        foreach ($settingsMetaBoxModel->getData() as $metaBoxData) {
            foreach ($metaBoxData['options'] as $o) {
                $optionName  = $this->getOptionArrayValueByKey('name', $o);
                $optionValue = get_option($optionName);

                /**
                 * Action that runs before the settings page reset event for each option.
                 *
                 * @param string     $optionName  The option key being reset.
                 * @param mixed|null $optionValue The current option value before deletion.
                 *
                 * @since 2.2
                 */
                do_action('fdsus_settings_page_before_reset', $optionName, $optionValue);

                delete_option($optionName);
                $numberDeleted++;

                /**
                 * Action that runs after an option has been deleted during reset.
                 *
                 * @param string     $optionName    The option key that was reset.
                 * @param mixed|null $optionValue   The option value before deletion.
                 * @param int        $numberDeleted Running count of deleted options.
                 *
                 * @since 2.2
                 */
                do_action('fdsus_settings_page_after_reset', $optionName, $optionValue, $numberDeleted);
            }
        }

        set_transient('dlssus_flush_rewrite_rules', true);
        SettingsModel::resetUserMetaBoxOrder();

        return $numberDeleted;
    }

    protected function getPageUrl(): string
    {
        return admin_url(add_query_arg(
            ['post_type' => SheetModel::POST_TYPE, 'page' => $this->menuSlug],
            'edit.php'
        ));
    }

    public function maybeShowSavedNotice(): void
    {
        if (empty($_GET['page']) || $_GET['page'] !== $this->menuSlug) {
            return;
        }
        if (!empty($_GET['fdsus-settings-saved'])) {
            Notice::add('success', esc_html__('Settings saved.', 'sign-up-sheets'));
        }
    }

    public function maybeShowResetNotice(): void
    {
        if (empty($_GET['page']) || $_GET['page'] !== $this->menuSlug) {
            return;
        }
        if (!empty($_GET['fdsus-settings-reset'])) {
            Notice::add(
                'success',
                esc_html__('Sign-up Sheet settings have been successfully reset to default values.', 'sign-up-sheets')
            );
        }
    }

    public function maybeProcessSave()
    {
        if (!isset($_POST[$this->hiddenFieldName]) || $_POST[$this->hiddenFieldName] !== $this->hiddenFieldValue) {
            return;
        }

        if (!isset($_POST['_fdsus-nonce']) || !wp_verify_nonce($_POST['_fdsus-nonce'], 'fdsus-settings-update')) {
            wp_die(esc_html__('Invalid request.', 'sign-up-sheets'));
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'sign-up-sheets'));
        }

        $numberSaved = 0;
        $settingsMetaBoxModel = new SettingsMetaBoxes();
        foreach ($settingsMetaBoxModel->getData() as $metaBoxData) {
            foreach ($metaBoxData['options'] as $o) {
                $optionName = $this->getOptionArrayValueByKey('name', $o);
                ;
                $optionValue = (isset($_POST[$optionName])) ? stripslashes_deep($_POST[$optionName]) : null;

                if ($optionValue !== null) {
                    $fieldType   = $this->getOptionArrayValueByKey('type', $o) ?: 'text';
                    $optionValue = $this->sanitizeOptionValue($fieldType, $optionValue, $o);
                }

                /**
                 * Action that runs before the settings page save event
                 *
                 * @param string $optionName
                 * @param array  $optionValue
                 *
                 * @since 2.2
                 */
                do_action('fdsus_settings_page_before_save', $optionName, $optionValue);

                /**
                 * Filters the optionValue prior to saving
                 *
                 * @param array  $optionValue
                 * @param string $optionName
                 *
                 * @since 2.2
                 */
                $optionValue = apply_filters('fdsus_settings_page_option_value_before_save', $optionValue, $optionName);

                $previousValue = get_option($optionName);
                $updated = update_option($optionName, $optionValue);
                $numberSaved++;

                // Set flag to flush rewrite on next page load
                if (($optionName === 'dls_sus_sheet_slug' || $optionName === 'fdsus_disable_archive') && $updated) {
                    set_transient('dlssus_flush_rewrite_rules', true);
                }

                /**
                 * Action that runs after an option is saved
                 *
                 * @param string $optionName
                 * @param array  $optionValue
                 * @param int    $numberSaved
                 * @param bool   $updated
                 * @param mixed  $previousValue The option's value prior to this save, for callbacks that need to diff/revoke against it.
                 *
                 * @since 2.2
                 */
                do_action('fdsus_settings_page_after_save', $optionName, $optionValue, $numberSaved, $updated, $previousValue);
            }
        }

        wp_safe_redirect(add_query_arg('fdsus-settings-saved', '1', $this->getPageUrl()));
        exit;
    }

    /**
     * Sanitize a submitted option value according to its declared field type.
     *
     * Field defs already carry the type (and, for dropdown/radio/checkboxes/multiselect,
     * the allowed value set) needed to validate what actually gets written to the DB —
     * this closes the gap where a crafted POST could otherwise write an arbitrary string
     * into a constrained field.
     *
     * @param string $type  Field type (text, number, checkbox, checkboxes, radio, textarea, dropdown, multiselect, repeater).
     * @param mixed  $value Raw (stripslashed) submitted value.
     * @param array  $field Field definition, as returned by SettingsMetaBoxes::getData().
     *
     * @return mixed
     */
    protected function sanitizeOptionValue($type, $value, array $field)
    {
        switch ($type) {
            case 'checkbox':
                return $value === 'true' ? 'true' : '';

            case 'number':
                return is_numeric($value) ? $value + 0 : 0;

            case 'radio':
            case 'dropdown':
                $options = $this->getOptionArrayValueByKey('options', $field) ?: array();
                return array_key_exists($value, $options) ? $value : null;

            case 'checkboxes':
            case 'multiselect':
                $options = $this->getOptionArrayValueByKey('options', $field) ?: array();
                if (!is_array($value)) {
                    return array();
                }
                return array_values(array_filter($value, function ($v) use ($options) {
                    return array_key_exists($v, $options);
                }));

            case 'textarea':
                return is_array($value)
                    ? array_map(array($this, 'sanitizeTextareaValue'), $value)
                    : $this->sanitizeTextareaValue($value ?? '');

            case 'repeater':
                return $this->sanitizeRepeaterValue($value, $field);

            case 'text':
            default:
                return is_array($value)
                    ? array_map('sanitize_text_field', $value)
                    : sanitize_text_field($value ?? '');
        }
    }

    /**
     * Sanitize a submitted textarea value without stripping literal "<...>" runs.
     *
     * sanitize_textarea_field() treats any "<...>" run as an HTML tag and strips it,
     * which destroys the "<{removal_link}>" placeholder in the plain-text email
     * message templates (angle brackets around a URL are a plain-text-email
     * convention, not markup). These fields are only ever used as plain-text email
     * bodies and are escaped with esc_html() when redisplayed in the admin UI, so
     * tag-stripping isn't needed here.
     *
     * @param string $value Raw (stripslashed) submitted value.
     *
     * @return string
     */
    protected function sanitizeTextareaValue($value)
    {
        $value = wp_check_invalid_utf8((string) $value);
        $value = str_replace("\r\n", "\n", $value);
        $value = str_replace("\r", "\n", $value);

        return trim($value);
    }

    /**
     * Sanitize a repeater field's submitted rows, per-column, using the same
     * type-based rules as sanitizeOptionValue().
     *
     * @param mixed $value Raw submitted repeater rows, keyed by row index.
     * @param array $field Repeater field definition; 'options' holds the column defs.
     *
     * @return array
     */
    protected function sanitizeRepeaterValue($value, array $field)
    {
        if (!is_array($value)) {
            return array();
        }

        $cols      = $this->getOptionArrayValueByKey('options', $field) ?: array();
        $sanitized = array();

        foreach ($value as $rowKey => $row) {
            if (!is_array($row)) {
                continue;
            }

            $sanitizedRow = array();
            foreach ($cols as $col) {
                $colName  = $col['name'];
                $colType  = $col['type'] ?? 'text';
                $colValue = $row[$colName] ?? null;
                if ($colValue === null) {
                    continue;
                }
                $sanitizedRow[$colName] = $this->sanitizeOptionValue($colType, $colValue, $col);
            }
            $sanitized[(int) $rowKey] = $sanitizedRow;
        }

        return $sanitized;
    }

    /**
     * Get option array value by key
     * Includes backward compatibility for older options not specified in an associative array
     *
     * @param string $key
     * @param array  $option
     *
     * @return mixed|null
     */
    public function getOptionArrayValueByKey($key, $option)
    {
        $keyIndexes = array('label', 'name', 'type', 'note', 'options', 'order', 'class', 'disabled');
        $optionFallbackKey = array_search($key, $keyIndexes);
        if (!isset($option[$key])) {
            return isset($option[$optionFallbackKey]) ? $option[$optionFallbackKey] : null;
        }

        return $option[$key];
    }

    /**
     * Sets proper email for bouncebacks
     *
     * @param $phpmailer
     */
    public function fixReturnPath($phpmailer)
    {
        $phpmailer->Sender = $phpmailer->From; // use the from email
    }
}
