<?php

/**
 * Main initialization class
 */

namespace FDSUS;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id as Id;
use FDSUS\Lib\Dls\Notice;
use FDSUS\Model\Data;
use FDSUS\Model\DbUpdate;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use wpdb;

/**
 * Autoloader
 *
 * @param string $className
 */
if (!function_exists('\FDSUS\fdsusAutoloader')) :
    function fdsusAutoloader($className)
    {
        $classesDir = '';
        $classFile = '';

        // Only namespace separators and identifier characters may reach the file path
        if (!preg_match('/^[A-Za-z0-9_\\\\]+$/D', $className)) {
            return;
        }

        if (0 === strpos($className, __NAMESPACE__ . '\\') && !in_array($className, array(__NAMESPACE__ . '\Main'))) {
            $classesDir = realpath(plugin_dir_path(__FILE__)) . DIRECTORY_SEPARATOR;
            $classFile = str_replace(__NAMESPACE__ . '/', '', str_replace('\\', '/', $className)) . '.php';
            $classFile = strtolower(preg_replace('/\B([A-Z])/', '-$1', $classFile)); // add hyphen before uppercase classes then convert to all lowercase

            $fullPath = $classesDir . $classFile;
            // Verify resolved path is contained within plugin directory (rejects parent-directory traversal)
            $resolvedDir = realpath(dirname($fullPath));
            if ($resolvedDir === false || strpos($resolvedDir . DIRECTORY_SEPARATOR, $classesDir) !== 0) {
                error_log('Autoloader rejected out-of-bounds path: ' . $className);
                return;
            }
        }

        if ($classesDir && $classFile) {
            if (!file_exists($classesDir . $classFile)) {
                error_log('Autoloader tried to load a file that did not exist... ' . $classesDir . $classFile);
                return;
            }
            require_once $classesDir . $classFile;
        }
    }

    spl_autoload_register('\FDSUS\fdsusAutoloader');
endif;

if (!function_exists('\FDSUS\fdsusIsFallbackPlugin')) :
    function fdsusIsFallbackPlugin()
    {
        return dirname(__FILE__) !== dirname(WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . Id::getPluginBasename('free'));
    }
endif;

Notice::instance(array('frontendFilter' => Id::PREFIX . '_notices'));
Settings::instance();

if (
    (
        empty(Id::version('pro'))
        || fdsusIsFallbackPlugin()
        || (
            !empty(Id::version('free')) && !empty(Id::version('pro'))
            && version_compare(Id::version('free'), Id::version('pro'), '==')
            && !class_exists('\FDSUS\Main')
        )
    )
    && !class_exists('\FDSUS\Main')
) :

    class Main
    {
        /** @var wpdb */
        public $wpdb;

        /** @var Data */
        public $data;

        /** @var DbUpdate */
        private $dbUpdate;

        public $prefix;
        public $detailed_errors = false;

        public function __construct()
        {
            /**
             * Disable 2.0 to 2.1 migration
             *
             * @api
             * @since 2.2.7
             */
            // phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ConstantNotUpperCase
            if (!defined('FDSUS_DISABLE_MIGRATE_2_0_to_2_1')) {
                // phpcs:ignore Generic.NamingConventions.UpperCaseConstantName.ConstantNotUpperCase
                define('FDSUS_DISABLE_MIGRATE_2_0_to_2_1', false);
            }

            global $wpdb;
            $this->wpdb = $wpdb;
            $this->data = new Data();
            $this->dbUpdate = new DbUpdate();
            new \FDSUS\Controller\Sheet();
            new \FDSUS\Controller\Task();
            new \FDSUS\Controller\Signup();
            new \FDSUS\Controller\Capabilities();
            new \FDSUS\Controller\Privacy();
            new \FDSUS\Controller\Ajax();
            new \FDSUS\Controller\Block(__DIR__);
            new \FDSUS\Controller\MailCustomization();
            new \FDSUS\Controller\Cache();
            new \FDSUS\Controller\Captcha();
            if (is_admin() || defined('FD_UNIT_TEST')) { // TODO keep?  or move all non-admin specific things like save actions into proper controller
                new \FDSUS\Controller\Admin();
                new \FDSUS\Controller\Admin\Dashboard();
                new \FDSUS\Controller\Admin\Settings();
                new \FDSUS\Controller\Admin\SettingsModern();
                new \FDSUS\Controller\Admin\Help();
                new \FDSUS\Controller\Admin\ManageSignups();
                new \FDSUS\Controller\Admin\EditSheet();
                new \FDSUS\Controller\Admin\EditSignupPage();
                new \FDSUS\Controller\Admin\Export();
                new \FDSUS\Controller\Admin\SiteHealth();
            } else {
                new \FDSUS\Controller\Scode\SignUpForm();
                new \FDSUS\Controller\Scode\SignUpSheet();
                new \FDSUS\Controller\Scode\UserSignUps();
                new \FDSUS\Controller\Scode\SignUpSpotCount();
            }
            $this->prefix = Id::PREFIX;

            if (Id::DEBUG_DISPLAY || get_option('dls_sus_detailed_errors') === 'true') {
                $this->detailed_errors = true;
                $this->data->detailed_errors = true;
            }

            register_activation_hook(Id::getPluginBasename('free'), array(&$this, 'activate'));
            register_deactivation_hook(Id::getPluginBasename('free'), array(&$this, 'deactivate'));

            add_action('wp_enqueue_scripts', array(&$this, 'add_css_and_js_to_frontend'));
            if (is_admin()) {
                add_action('admin_enqueue_scripts', array(&$this, 'enqueueAdminScripts'), 10);
            }
            add_action('init', array(&$this, 'setDefaultOptions'), 0);
            add_action('init', array(&$this, 'flushIfNeeded'), 0);

            add_filter('rewrite_rules_array', array(&$this, 'add_rewrite_rules'));
            add_filter('get_the_archive_title', array(&$this, 'modify_archive_title'));

            if (Id::IS_LOCAL) {
                add_filter('edd_sl_api_request_verify_ssl', '__return_false');
            }
        }

        /**
         * Set default option values
         */
        public function setDefaultOptions()
        {
            if (get_option('dls_sus_sheet_slug') === false) {
                update_option('dls_sus_sheet_slug', SheetModel::getBaseSlug());
            }

            $sheetSlug = get_option('dls_sus_sheet_slug');
            if (empty($sheetSlug)) {
                add_option('dls_sus_sheet_slug', 'sheet', null, 'yes');
            }

            if (get_option('dls_sus_hide_address') === false) {
                add_option('dls_sus_hide_address', 'true', null, 'yes');
            }

            /**
             * Action that runs during setDefaultOptions()
             */
            do_action('fdsus_set_default_options');
        }

        /**
         * Register plugin css and js files
         */
        public function add_css_and_js_to_frontend()
        {
            // Pull pro or free
            $pluginPath = WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . (Id::getPluginBasename());

            wp_enqueue_script('jquery');

            if (Settings::isEmailValidationEnabled()) {
                wp_register_script(
                    Id::PREFIX . '-mailcheck',
                    plugins_url('js/mailcheck.min.js', __FILE__),
                    array(),
                    '1.1.2'
                );
            }

            wp_register_style(
                Id::PREFIX . '-style',
                plugins_url($path = 'css/style.css', $pluginPath),
                array(),
                Id::assetVersion($path)
            );

            $mainSusDeps = array();

            if (Settings::isEmailValidationEnabled()) {
                $mainSusDeps[] = 'dlssus-mailcheck';
            }

            wp_register_script(
                'dlssus-js',
                plugins_url($path = 'js/dist/main.min.js', $pluginPath),
                $mainSusDeps,
                Id::assetVersion($path)
            );

            $inlineScriptArray = array(
                'dlssus_validate_email' => array('disable' => !Settings::isEmailValidationEnabled()),
                'dls_sus_recaptcha_version' => esc_js(Settings::getRecaptchaVersion()), // TODO CAPTCHA - move to Captcha class
            );

            /**
             * Filter for wp_add_inline_script FDSUS constant array value
             *
             * @param array $inlineScriptArray
             * @since 2.2.12
             */
            $inlineScriptArray = apply_filters('fdsus_add_inline_script_array', $inlineScriptArray);

            wp_add_inline_script(
                'dlssus-js',
                'const FDSUS = ' . json_encode($inlineScriptArray),
                'before'
            );

            // Enqueue to sheet page
            if (get_post_type() == SheetModel::POST_TYPE) {
                wp_enqueue_script('jquery');
                wp_enqueue_style(Id::PREFIX . '-style');
                if (Settings::isEmailValidationEnabled()) {
                    wp_enqueue_script(Id::PREFIX . '-mailcheck');
                }
                wp_enqueue_script('dlssus-js');
            }
        }

        /**
         * Add rewrite for new query vars
         *
         * @param array $aRules
         *
         * @return array
         */
        public function add_rewrite_rules($aRules)
        {
            $sheetSlug = SheetModel::getBaseSlug();
            $new1       = array($sheetSlug . '/(.+?)/(.+?)/?$' => 'index.php?dlssus_sheet=$matches[1]&dlssus_task=$matches[2]');
            $aRules     = $new1 + $aRules;

            return $aRules;
        }

        /**
         * Modify archive title
         *
         * @param $title
         *
         * @return mixed|string
         */
        public function modify_archive_title($title)
        {
            if (get_post_type() == SheetModel::POST_TYPE) {
                $title = str_replace('Archives: ', '', $title);
            }

            return $title;
        }

        /**
         * Check if we need to flush rewrites (like if slug was changed in Settings)
         */
        public function flushIfNeeded()
        {
            if (get_transient(Id::PREFIX . '_flush_rewrite_rules')) {
                flush_rewrite_rules();
                delete_transient(Id::PREFIX . '_flush_rewrite_rules');
            }
        }

        /**
         * Activate the plugin
         */
        public function activate()
        {
            $this->dbUpdate->check();
            set_transient(Id::PREFIX . '_flush_rewrite_rules', true);

            /**
             * Action that runs on plugin activation
             */
            do_action('fdsus_activate');
        }

        /**
         * Deactivate the plugin
         */
        public function deactivate()
        {
            set_transient(Id::PREFIX . '_flush_rewrite_rules', true);

            // Crons
            wp_clear_scheduled_hook('fdsus_dbupdate_action');

            /**
             * Action that runs on plugin deactivation
             */
            do_action('fdsus_deactivate');
        }

        /**
         * Enqueue admin scripts and styles
         */
        public function enqueueAdminScripts(): void
        {
            // Register stylesheet
            wp_register_style(
                'fdsus-admin',
                plugins_url($path = 'css/admin.css', __FILE__),
                array(),
                Id::assetVersion($path, Id::version('free'))
            );
        }
    }

    $fdsus = new Main();
    require_once dirname(__FILE__) . DIRECTORY_SEPARATOR . 'template-tags.php';

    if (defined('WP_CLI') && WP_CLI) {
        \WP_CLI::add_command('sus', \FDSUS\Controller\Cli::class);
    }
endif;
