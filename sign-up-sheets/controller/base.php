<?php

/**
 * Base class for all controllers
 */

namespace FDSUS\Controller;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;

class Base
{
    /** @var string  */
    protected $themeFilesDir = 'theme-files'; // Sub directory in plugin to put all your template files

    /**
     * PostTypeBase constructor
     */
    public function __construct()
    {
    }

    /**
     * Retrieve the name of the highest priority template file that exists.
     *
     * Searches in the STYLESHEETPATH before TEMPLATEPATH so that themes which
     * inherit from a parent theme can just overload one file.
     *
     * Modified from core WP code to check plugin directory last
     *
     * @param string|array $templateNames Template file(s) to search for, in order.
     * @param bool         $load          If true the template file will be loaded if it is found.
     * @param bool         $requireOnce   Whether to require_once or require. Default true. Has no effect if $load is false.
     * @param array        $args          Arguments to pass to the template (added in WP 5.5.0)
     *
     * @return string The template filename if one is located.
     */
    public function locateTemplate($templateNames, $load = false, $requireOnce = true, $args = array())
    {
        $located = false;

        foreach ((array)$templateNames as $templateName) {
            if (empty($templateName)) {
                continue;
            }

            // Replace `/` with `DIRECTORY_SEPARATOR` for better server support
            $templateName = str_replace('/', DIRECTORY_SEPARATOR, $templateName);

            $stylesheetPathFile = get_stylesheet_directory() . DIRECTORY_SEPARATOR . $templateName; // child
            $templatePathFile = get_template_directory() . DIRECTORY_SEPARATOR . $templateName; // parent
            $proPluginFile = Id::isPro()
                ? FDSUS_PRO_PLUGIN_DIR_PATH . $this->themeFilesDir . DIRECTORY_SEPARATOR . $templateName
                : '';
            $freePluginFile = FDSUS_FREE_PLUGIN_DIR_PATH . $this->themeFilesDir . DIRECTORY_SEPARATOR . $templateName;

            if (file_exists($stylesheetPathFile)) {
                $located = $stylesheetPathFile;
                break;
            } elseif (file_exists($templatePathFile)) {
                $located = $templatePathFile;
                break;
            } elseif (file_exists($proPluginFile)) {
                $located = $proPluginFile;
                break;
            } elseif (file_exists($freePluginFile)) {
                $located = $freePluginFile;
                break;
            }
        }

        if ((true === $load) && !empty($located)) {
            load_template($located, $requireOnce, $args);
        }

        return $located;
    }

    /**
     * Send a JSON response back to an Ajax request.
     * (variation from WP core - added to support earlier version)
     *
     * @param mixed $response Variable (usually an array or object) to encode as JSON, then print and die.
     */
    protected function wpSendJson($response)
    {
        @header('Content-Type: application/json;');
        echo json_encode($response);
        die;
    }

    /**
     * Is this an internal redirect (no domain supplied)
     *
     * @param string $redirect
     *
     * @return bool
     */
    protected function isInternalRedirect($redirect)
    {
        if (empty($redirect)) {
            return false;
        }

        // Validate two forms of the value, and both must pass:
        // 1. The raw value, as wp_redirect() will send it. Its sanitizer
        //    deletes control characters, backslashes and "%0d"/"%0a" tokens,
        //    which can collapse "/<TAB>//host" or "h\ttps://host" into an
        //    off-site URL that parse_url() never saw.
        // 2. The backslash-normalized value, because browsers treat "\" as
        //    "/" (a leading "/\" or "\\" is scheme-relative and off-site).
        $candidates = array($redirect, str_replace('\\', '/', $redirect));

        foreach ($candidates as $candidate) {
            // Strip ASCII control characters (0x00-0x1F, 0x7F) explicitly,
            // then apply the same sanitizer wp_redirect() applies.
            $candidate = preg_replace('/[\x00-\x1F\x7F]+/', '', (string) $candidate);
            $candidate = wp_sanitize_redirect((string) $candidate);

            // Reject values that are empty once normalized, or scheme-relative,
            // regardless of what parse_url() reports for scheme/host.
            if ($candidate === '' || strpos($candidate, '//') === 0) {
                return false;
            }

            $parsedRedirect = parse_url($candidate);

            if (
                empty($parsedRedirect)
                || !is_array($parsedRedirect)
                || isset($parsedRedirect['scheme'])
                || isset($parsedRedirect['host'])
            ) {
                return false;
            }
        }

        return true;
    }
}
