<?php

namespace FDSUS;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use function is_plugin_active;

if (!function_exists('is_plugin_active')) {
    require_once(ABSPATH . 'wp-admin/includes/plugin.php');
}

if (!class_exists('\\' . __NAMESPACE__ . '\Id')) :

    class Id
    {
        public const PREFIX = 'dlssus';
        public const NAME = 'Sign-up Sheets - WordPress Plugin';
        public const AUTHOR = 'Fetch Designs';
        public const URL = 'https://www.fetchdesigns.com';
        public const DEBUG_DISPLAY = false; // display detailed debug info on screen
        public const IS_LOCAL = false;
        // TODO update basename constants to use private visibility to prevent direct usage, but requires php 7.1+ so only do in larger version update
        /** @var string Fallback free basename. Don't use directly, instead use IdPro::getPluginBasename($type) */
        public const FREE_PLUGIN_BASENAME = 'sign-up-sheets/sign-up-sheets.php';
        /** @var string Fallback pro basename. Don't use directly, instead use IdPro::getPluginBasename($type) */
        public const PRO_PLUGIN_BASENAME = 'sign-up-sheets-pro/sign-up-sheets.php';

        /**
         * Get version from main PHP file `Version:` comment header
         *
         * @param 'pro'|'free'|'' $type 'pro', 'free', or '' for the current type
         * @param bool            $fallbackAllowed set to false if it forces uses the correct non-fallback version
         *
         * @return string version number
         */
        public static function version($type = '', $fallbackAllowed = true)
        {
            if (!function_exists('get_plugin_data')) {
                require_once(ABSPATH . 'wp-admin' . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'plugin.php');
            }

            $pluginBasename = self::getPluginBasename($type, $fallbackAllowed);

            if (!file_exists(WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . $pluginBasename)) {
                return '';
            }

            $pluginData = get_plugin_data(WP_PLUGIN_DIR . DIRECTORY_SEPARATOR . $pluginBasename, false, false);

            return $pluginData && $pluginData['Version'] ? $pluginData['Version'] : '';
        }

        /**
         * Convert a value stored as HTML to plain text for CSV, notices and plain-text email output
         *
         * @param mixed $value
         *
         * @return string
         */
        public static function toPlainText($value): string
        {
            $text = wp_strip_all_tags((string)$value);

            return html_entity_decode($text, ENT_QUOTES, get_bloginfo('charset') ?: 'UTF-8');
        }

        /**
         * Encode square brackets in already-escaped HTML so user-supplied text can never be parsed as
         * shortcode syntax by a later the_content filter
         *
         * Uses hex entities because core's shortcode handling rewrites and restores the decimal ones (&#91;
         * and &#93;), which does not hold up when output is parsed more than once (e.g. block embeds).
         *
         * @param string $html Escaped output
         *
         * @return string
         */
        public static function encodeShortcodeBrackets($html): string
        {
            return str_replace(array('[', ']'), array('&#x5B;', '&#x5D;'), (string)$html);
        }

        /**
         * Encode square brackets in the path and query of an already-escaped URL so it can never be
         * parsed as shortcode syntax by a later the_content filter. A bracketed IPv6 host is left alone.
         *
         * @param string $url Escaped URL
         *
         * @return string
         * @since 2.4.3
         */
        public static function encodeUrlBrackets($url): string
        {
            $url = (string)$url;
            $authority = '';
            if (preg_match('#^(?:[a-z][a-z0-9+.\-]*:)?//[^/?\#]*#i', $url, $matches)) {
                $authority = $matches[0];
                $url = substr($url, strlen($authority));
            }

            return $authority . str_replace(array('[', ']'), array('%5B', '%5D'), $url);
        }

        /**
         * Encode every square bracket in a request URI (path and query). Unlike encodeUrlBrackets() it
         * never treats a leading "//" as a host, because a request URI has no host to protect.
         *
         * @param string $url Request URI or relative URL
         *
         * @return string
         * @since 2.4.3
         */
        public static function encodeRequestUrlBrackets($url): string
        {
            return str_replace(array('[', ']'), array('%5B', '%5D'), (string)$url);
        }

        /**
         * Cache-busting version for a bundled asset, based on its filemtime instead of a hardcoded
         * plugin version that only changes on release (which leaves stale assets cached in dev).
         *
         * @param string      $relativePath Path under $basePath, e.g. 'js/admin.js'
         * @param string|null $fallback     Used if the file can't be found; defaults to Id::version()
         * @param string|null $basePath     Plugin root to resolve $relativePath against;
         *                                  defaults to this (free) plugin's root, but Pro passes
         *                                  its own root via IdPro::assetVersion() so both plugins
         *                                  share this one filemtime implementation
         *
         * @return string
         */
        public static function assetVersion(string $relativePath, $fallback = null, $basePath = null)
        {
            $root = $basePath !== null ? rtrim($basePath, '/\\') . DIRECTORY_SEPARATOR : self::getPluginPath();
            $path = $root . ltrim($relativePath, '/\\');
            if (file_exists($path)) {
                return (string) filemtime($path);
            }
            return $fallback !== null ? $fallback : self::version();
        }

        /**
         * Log to PHP's configured error_log
         *
         * @param string      $msg
         * @param string|null $filename
         * @param string      $emailSubject Deprecated and ignored since 2.4.1
         */
        public static function log($msg, $filename = null, $emailSubject = '')
        {
            if ($emailSubject !== '') {
                _deprecated_argument(__METHOD__, '2.4.1', 'Email alerts are no longer sent.');
            }

            $tag = self::PREFIX . (!is_null($filename) ? '-' . $filename : '');

            error_log('[' . $tag . '] ' . date('Y-m-d H:i:s') . " - $msg");
        }

        /**
         * Log while debug mode is enabled
         *
         * @param string      $msg
         * @param string|null $filename
         * @param string      $emailSubject Deprecated and ignored since 2.4.1
         */
        public static function debug($msg, $filename = null, $emailSubject = '')
        {
            if (!(defined('WP_DEBUG') && WP_DEBUG)) {
                return;
            }

            self::log($msg, $filename, $emailSubject);
        }

        /**
         * Get client IP
         *
         * Uses REMOTE_ADDR by default. Forwarding headers such as HTTP_X_FORWARDED_FOR
         * are client controlled, so they are only read when a site behind a trusted
         * proxy opts in through the `fdsus_client_ip_trusted_headers` filter.
         *
         * Used by the Pro Spot Lock per-network limit, and available to extensions.
         *
         * @return string|null
         */
        public static function getClientIP()
        {
            /**
             * Filter the $_SERVER keys checked for the client IP before REMOTE_ADDR
             *
             * Only add headers that your own reverse proxy or load balancer sets.
             * The left-most address of a list is used, so only trust a list header
             * such as HTTP_X_FORWARDED_FOR when the proxy overwrites it.
             *
             * @param string[] $headers e.g. array('HTTP_CF_CONNECTING_IP')
             */
            $trustedHeaders = apply_filters('fdsus_client_ip_trusted_headers', array());
            $serverVars = array_merge(
                is_array($trustedHeaders) ? array_values($trustedHeaders) : array(),
                array('REMOTE_ADDR')
            );
            foreach ($serverVars as $key) {
                if (!is_string($key) || !isset($_SERVER[$key]) || !is_string($_SERVER[$key])) {
                    continue;
                }
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip);
                    if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                        return $ip;
                    }
                }
            }
            return null;
        }

        /**
         * Get plugin path
         *
         * @return string
         */
        public static function getPluginPath()
        {
            return dirname(__FILE__) . DIRECTORY_SEPARATOR;
        }

        /**
         * Get plugin basename
         *
         * @param 'pro'|'free'|'' $type
         * @param bool            $fallbackAllowed
         *
         * @return string
         */
        public static function getPluginBasename($type = '', $fallbackAllowed = true)
        {
            if ($type === '') {
                $type = self::isPro() ? 'pro' : 'free';
            }

            if ($type === 'free' && !$fallbackAllowed) {
                return self::FREE_PLUGIN_BASENAME;
            }

            return ($type === 'pro')
                ? (defined('FDSUS_PRO_PLUGIN_BASENAME') ? FDSUS_PRO_PLUGIN_BASENAME : self::PRO_PLUGIN_BASENAME)
                : (defined('FDSUS_FREE_PLUGIN_BASENAME') ? FDSUS_FREE_PLUGIN_BASENAME : self::FREE_PLUGIN_BASENAME);
        }

        /**
         * Is the Pro version running?
         */
        public static function isPro()
        {
            return is_plugin_active(Id::getPluginBasename('pro'));
        }
    }

endif;
