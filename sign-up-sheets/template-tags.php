<?php

/**
 * Template Tags
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Controller\Base as BaseController;
use FDSUS\Controller\TaskTable as TaskTableController;
use FDSUS\Id;
use FDSUS\Lib\Dls\Notice;
use FDSUS\Model\Base as BaseModel;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Task as TaskModel;

if (!function_exists('dlssus_get_template_part')) {
    /**
     * Allow custom template parts
     *
     * @param string      $slug main template name (not ending with .php)
     * @param string|null $name suffix appended with a `-` (not ending with .php)
     * @param bool        $load
     * @param array       $args
     *
     * @return string
     */
    function dlssus_get_template_part($slug, $name = null, $load = true, $args = array())
    {
        // Execute code for this part
        do_action('get_template_part_' . $slug, $slug, $name);

        $type = get_post_type();

        // Display signup form instead
        if (get_post_type() == SheetModel::POST_TYPE) {
            if (!empty($_GET['task_id'])) {
                $type = TaskModel::POST_TYPE;
            }
        }

        // Setup possible parts
        $templates = array();
        if (isset($name)) {
            $templates[] = $slug . '-' . $name . '.php';
        }
        $templates[] = $slug . '-' . $type . '.php';
        $templates[] = $slug . '.php';

        /**
         * Allow template parts to be filtered
         *
         * @param array  $templates
         * @param string $slug
         * @param string $name
         *
         * @return array templates
         */
        $templates = apply_filters('fdsus_get_template_part', $templates, $slug, $name);

        // Return the part that is found
        $baseController = new BaseController();
        return $baseController->locateTemplate($templates, $load, false, $args);
    }
}

if (!function_exists('fdsus_notice')) {
    /**
     * Markup for a single, immediate notice using the plugin's standard
     * notice styling (same classes/icons as Notice::add()/display()).
     *
     * Prefer this over calling Notice::add() directly in a template: add()
     * queues a notice for the_content/admin_notices to flush later, which
     * doesn't fit a template that renders once and the request ends right
     * after (e.g. a standalone confirmation/error page).
     *
     * @since 2.4.0
     *
     * @param string $type    'error' | 'warn' | 'info' | 'success'
     * @param string $message already-escaped message HTML
     * @param bool   $echo    true to echo or false to return
     *
     * @return string|void Returns markup if $echo is false, otherwise outputs directly
     */
    function fdsus_notice($type, $message, $echo = true)
    {
        $markup = Notice::renderMarkup($type, $message);

        if ($echo) {
            echo $markup;
            return;
        }

        return $markup;
    }
}

if (!function_exists('fdsus_esc_html')) {
    /**
     * Escape a value for HTML output and encode its square brackets so sign-up data can never be
     * parsed as shortcode syntax by a later filter. Use in place of esc_html() when printing
     * sign-up data in places that may be re-filtered (e.g. page builders running do_shortcode()
     * over final output).
     *
     * @since 2.4.2
     *
     * @param mixed $value
     *
     * @return string
     */
    function fdsus_esc_html($value)
    {
        return Id::encodeShortcodeBrackets(esc_html((string)$value));
    }
}

if (!function_exists('fdsus_esc_url')) {
    /**
     * Escape a URL for an HTML attribute and encode its square brackets so request-derived values
     * can never be parsed as shortcode syntax by a later filter. URL counterpart of fdsus_esc_html().
     * Use in place of esc_url() when printing a URL built from the current request.
     *
     * @since 2.4.3
     *
     * @param mixed $url
     *
     * @return string
     */
    function fdsus_esc_url($url)
    {
        return Id::encodeUrlBrackets(esc_url((string)$url));
    }
}

if (!function_exists('fdsus_request_url')) {
    /**
     * Build a URL from the current request URI, optionally dropping query args
     *
     * The one place request URLs are built for output. The result is cleaned with esc_url_raw() and
     * has all square brackets encoded (a request URI has no host to protect), so it can never be parsed as shortcode syntax. Still escape it
     * with fdsus_esc_url() when printing it in HTML.
     *
     * @param string[] $removeArgs Query arg names to remove
     *
     * @return string|null Null when there is no request URI (e.g. CLI)
     * @since 2.4.3
     */
    function fdsus_request_url(array $removeArgs = array())
    {
        if (!isset($_SERVER['REQUEST_URI']) || !is_string($_SERVER['REQUEST_URI'])) {
            return null;
        }

        $url = wp_unslash($_SERVER['REQUEST_URI']);
        if (!empty($removeArgs)) {
            $url = remove_query_arg($removeArgs, $url);
        }

        return Id::encodeRequestUrlBrackets(esc_url_raw($url));
    }
}

if (!function_exists('fdsus_nonce_field')) {
    /**
     * Nonce field markup for front-end forms, with the referer field bracket encoded
     *
     * wp_nonce_field() prints the raw request URI in its referer field, which a later filter could
     * parse as shortcode syntax. Echo the return value.
     *
     * @since 2.4.3
     *
     * @param string $action Nonce action
     * @param string $name   Nonce field name
     *
     * @return string
     */
    function fdsus_nonce_field($action, $name)
    {
        return Id::encodeShortcodeBrackets(wp_nonce_field($action, $name, true, false));
    }
}

if (!function_exists('dlssus_has_sheet_date')) {
    /**
     * Does sheet have a sheet date set?
     *
     * @global WP_Post          $post
     *
     * @return bool|string
     */
    function dlssus_has_sheet_date()
    {
        global $post;
        $sheet = new SheetModel($post);
        if (!empty($sheet->dlssus_date) && !$sheet->dlssus_use_task_dates) {
            return true;
        }

        return false;
    }
}

if (!function_exists('dlssus_field')) {
    /**
     * @param  string            $slug
     *
     * @return bool|string
     *
     * @global WP_Post          $post
     */
    function dlssus_field($slug)
    {
        global $post;

        $value = get_post_meta(
            $post->ID,
            Id::PREFIX . '_' . $slug,
            true
        );

        if (
            $post->post_type == SheetModel::POST_TYPE
            && $slug == 'date'
            && !empty($value)
        ) {
            return date(get_option('date_format'), strtotime($value));
        }

        return $value;
    }
}

if (!function_exists('dlssus_the_tasks_table')) {
    /**
     * Output the tasks table
     *
     * @global WP_Post $post
     */
    function dlssus_the_tasks_table()
    {
        global $post;
        $sheet = new SheetModel($post);

        $taskTableController = new TaskTableController(
            $sheet,
            array('showSignupLink' => true)
        );
        $taskTableController->output();
    }
}

if (!function_exists('fdsus_the_signup_form_response')) {
    /**
     * Output the signup form response
     *
     * @param int|string|null $sheetId deprecated as of version 2.1.5.2
     */
    function fdsus_the_signup_form_response($sheetId = null)
    {
        // Use Notice's own allow-list (not wp_kses_post()'s stricter 'post' context)
        // so confirmation forms like the double-signup prompt survive sanitization.
        echo wp_kses(apply_filters(Id::PREFIX . '_notices', null), Notice::allowedNoticeHtml());
    }
}

if (!function_exists('fdsus_output_wrapper')) {
    /**
     * Output wrappers
     *
     * @param string $type ex: "start", "end", "content-start", "content-end"
     *
     * @since 2.1.4
     */
    function fdsus_output_wrapper($type)
    {
        dlssus_get_template_part('fdsus-global/wrapper', $type);
    }
}

if (!function_exists('fdsus_content_header_class')) {
    /**
     * Displays the class names for the entry header element.
     *
     * @since 2.1.4
     *
     * @param string|string[] $class Space-separated string or array of class names to add to the class list.
     */
    function fdsus_content_header_class($class = '')
    {
        $classes = array();

        if (is_archive()) {
            $classes[] = 'archive-header page-header';
        } else {
            $classes[] = 'entry-header';
        }

        if (!is_array($class)) {
            $class = explode(' ', $class);
        }

        // Theme support
        $template = strtolower(get_option('template'));
        switch ($template) {
            case 'twentytwenty':
                $class[] = 'has-text-align-center';
                if (is_singular()) {
                    $class[] = ' header-footer-group';
                }
                break;
            case 'virtue':
                $class[] = 'page-header';
                break;
        }

        $classes = array_merge($classes, $class);
        $classes = array_map('esc_attr', $classes);
        $classes = array_unique($classes);
        // Separates class names with a single space, collates class names for body element.
        echo 'class="' . join(' ', $classes) . '"';
    }
}

if (!function_exists('fdsus_h1_class')) {
    /**
     * Displays the class names for the entry header element.
     *
     * @since 2.1.4
     *
     * @param string|string[] $class Space-separated string or array of class names to add to the class list.
     * @param bool $echo true to echo or false to return
     *
     * @return string|void Returns class string if $echo is false, otherwise outputs directly
     */
    function fdsus_h1_class($class = '', $echo = true)
    {
        if (!is_array($class)) {
            $class = explode(' ', $class);
        }

        // Theme support
        $template = strtolower(get_option('template'));
        switch ($template) {
            case 'divi':
                $class[] = 'main_title';
                break;
        }

        $class = array_map('esc_attr', $class);
        $class = array_unique($class);
        // Separates class names with a single space, collates class names for body element.
        $return = 'class="' . join(' ', $class) . '"';
        if ($echo) {
            echo $return;
        } else {
            return $return;
        }
    }
}

if (!function_exists('fdsus_back_to_sheet_url')) {
    /**
     * Get the URL to go back to the sheet from a task signup page
     *
     * Cleaned with esc_url_raw() and bracket encoded. Still escape it with fdsus_esc_url() when
     * printing it in HTML.
     *
     * @param int $taskId
     *
     * @return string
     * @since 2.2
     */
    function fdsus_back_to_sheet_url($taskId)
    {
        $url = (string)fdsus_request_url(array('task_id', 'signup_id', 'redirect_to'));

        /**
         * Filter Back to Sheet URL
         *
         * @param string $url
         * @param int    $taskId
         */
        $url = apply_filters('fdsus_back_to_sheet_url', $url, $taskId);

        // Encode last so a filter (e.g. Pro's add_query_arg) cannot reintroduce raw brackets
        return Id::encodeUrlBrackets($url);
    }
}

if (!function_exists('fdsus_current_url')) {
    /**
     * Current URL
     *
     * Cleaned with esc_url_raw() and bracket encoded. Still escape it with fdsus_esc_url() when
     * printing it in HTML.
     *
     * @return string|null
     * @since 2.2
     */
    function fdsus_current_url()
    {
        $baseModel = new BaseModel();

        return $baseModel->getCurrentUrl();
    }
}

if (!function_exists('fdsus_the_signup_form_additional_fields')) {
    /**
     * Output additional fields in the sign-up form
     *
     * @param SheetModel $sheet
     * @param array      $initial
     *
     * @since 2.2
     */
    function fdsus_the_signup_form_additional_fields($sheet, $initial)
    {
        /**
         * Action run to add additional fields to the sign-up form
         *
         * @param SheetModel $sheet
         * @param array      $initial
         */
        do_action('fdsus_signup_form_additional_fields', $sheet, $initial);
    }
}

if (!function_exists('fdsus_the_signup_form_last_fields')) {
    /**
     * Output additional fields in the sign-up form at the end (by default this will be right before the submit)
     *
     * @param SheetModel $sheet
     *
     * @since 2.2
     */
    function fdsus_the_signup_form_last_fields($sheet, $args)
    {
        /**
         * Action run to add additional fields to the sign-up form
         *
         * @param SheetModel $sheet
         * @param array      $args
         */
        do_action('fdsus_signup_form_last_fields', $sheet, $args);
    }
}

if (!function_exists('fdsus_is_honeypot_disabled')) {
    /**
     * Is honeypot disabled?
     *
     * @return bool
     * @since 2.2
     *
     */
    function fdsus_is_honeypot_disabled()
    {
        return Settings::isHoneypotDisabled();
    }
}

if (!function_exists('fdsus_is_all_captcha_disabled')) {
    /**
     * Is all captcha disabled?
     *
     * @return bool
     * @since 2.2
     */
    function fdsus_is_all_captcha_disabled()
    {
        $return = is_admin() || Settings::isAllCaptchaDisabled();

        /**
         * Filter return value for template tag fdsus_is_all_captcha_disabled()
         *
         * @param bool $return
         *
         * @since 2.2.11
         */
        return apply_filters('fdsus_is_all_captcha_disabled', $return);
    }
}

if (!function_exists('fdsus_is_recaptcha_enabled')) {
    /**
     * Is all captcha disabled?
     *
     * @return bool
     * @since 2.2
     */
    function fdsus_is_recaptcha_enabled()
    {
        return Settings::isRecaptchaEnabled();
    }
}

if (!function_exists('fdsus_recaptcha')) {
    /**
     * reCAPTCHA v2 HTML
     *
     * @param string $tagAttributes
     *
     * @return string
     * @since 2.2
     */
    function fdsus_recaptcha($tagAttributes = '')
    {
        if (!Settings::isRecaptchaEnabled() || Settings::getRecaptchaVersion() !== 'v2-checkbox') {
            return '';
        }

        /**
         * Filter reCAPTCHA tag attributes
         *
         * @param string $tagAttributes
         *
         * @return string
         */
        $tagAttributes = apply_filters('fdsus_recaptcha_tag_attributes', $tagAttributes);

        return '<p class="g-recaptcha" ' . esc_html($tagAttributes) . '
            data-sitekey="' . esc_attr(get_option('dls_sus_recaptcha_public_key')) . '"></p>';
    }
}

if (!function_exists('fdsus_captcha')) {
    /**
     * Captcha markup if applicable
     *
     * @since 2.2.11
     */
    function fdsus_captcha()
    {
        if (fdsus_is_all_captcha_disabled()) {
            return;
        }

        if (Settings::isRecaptchaEnabled()) {
            /**
             * Filter reCAPTCHA tag attributes
             *
             * @param string $tagAttributes
             *
             * @return string
             */
            $tagAttributes = apply_filters('fdsus_recaptcha_tag_attributes', '');
            echo fdsus_recaptcha($tagAttributes);
            return;
        }

        dlssus_get_template_part('fdsus/parts/captcha-simple');
    }
}

if (!function_exists('fdsus_signup_form_button_attributes')) {
    /**
     * Sign-up Form Button attributes (used for things like reCAPTCHA v3)
     *
     * @param string $tagAttributes
     *
     * @return string
     * @since 2.2
     */
    function fdsus_signup_form_button_attributes($tagAttributes = '')
    {
        $defaultReturn = 'class="button-primary wp-block-button__link wp-element-button"';

        if (!Settings::isRecaptchaEnabled()) {
            return $defaultReturn;
        }

        switch (Settings::getRecaptchaVersion()) {
            case 'v2-invisible':
                return 'class="button-primary wp-block-button__link wp-element-button g-recaptcha"
                    data-callback="fdsusSignupFormSubmit"
                    data-sitekey="' . esc_attr(get_option('dls_sus_recaptcha_public_key')) . '"';
            case 'v3':
                return 'class="button-primary wp-block-button__link wp-element-button g-recaptcha"
                    data-callback="fdsusSignupFormSubmit"
                    data-sitekey="' . esc_attr(get_option('dls_sus_recaptcha_public_key')) . '"
                    data-submit="submit"';
        }

        return $defaultReturn;
    }
}

if (!function_exists('fdsus_scode_user_sign_ups_actions')) {
    /**
     * Call do_action for customizing the user sign-ups after the additional fields output
     *
     * @param array $row
     *
     * @return void
     */
    function fdsus_scode_user_sign_ups_actions($row)
    {
        /**
         * [user_sign_ups] shortcode - after signup name is output
         *
         * @param SheetModel  $sheet
         * @param TaskModel   $task
         * @param SignupModel $signup
         *
         * @since 2.2.11
         */
        do_action('fdsus_scode_user_sign_ups_actions', $row['sheet'], $row['task'], $row['signup']);
    }
}

if (!function_exists('fdsus_template_classes_sign_up_sheet')) {
    /**
     * Get string of CSS classes for the sign-up sheet wrapper element
     *
     * @return string
     * @since 2.2.14
     */
    function fdsus_template_classes_sign_up_sheet()
    {
        $classes = array('dls-sus-sheet');

        // Workaround for Divi Smooth Scroll bug
        if (Settings::isSignUpLinkHashEnabled() && wp_script_is('divi-custom-script')) {
            $classes[] = 'et_smooth_scroll_disabled';
        }

        /**
         * Array of CSS classes to output on the sign-up sheet wrapper element
         *
         * @param array $classes
         *
         * @return array
         * @since 2.2.14
         */
        $classes = apply_filters('fdsus_template_classes_sign_up_sheet', $classes);

        return implode(' ', $classes);
    }
}

if (!function_exists('fdsus_is_pro')) {
    /**
     * Is the pro version of the plugin being used?
     *
     * @return bool true = pro version, false = free version
     */
    function fdsus_is_pro()
    {
        return Id::isPro();
    }
}
