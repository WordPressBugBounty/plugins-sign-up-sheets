<?php

/**
 * Gutenberg Blocks Controller
 */

namespace FDSUS\Controller;

use FDSUS\Id;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

class Block
{
    /** @var string */
    private $dir;

    /**
     * @param string $dir
     */
    public function __construct($dir)
    {
        $this->dir = $dir;
        add_action('init', array(&$this, 'registerBlocks'));
        add_filter('admin_body_class', array(&$this, 'addProBodyClass'));
    }

    /**
     * Adds a body class to the block editor when Pro is active,
     * used to conditionally hide the "Pro" badge on Pro-only fields.
     *
     * @param string $classes Space-separated admin body classes.
     *
     * @return string
     */
    public function addProBodyClass(string $classes): string
    {
        if (Id::isPro()) {
            $classes .= ' fdsus-is-pro';
        }
        return $classes;
    }

    /**
     * Registers the block
     *
     * @see https://developer.wordpress.org/reference/functions/register_block_type/
     */
    public function registerBlocks()
    {
        register_block_type(
            $this->dir . '/build',
            array(
                'render_callback' => array($this, 'renderBlock'),
            )
        );
    }

    /**
     * Server-side render callback for the sign-up-sheets/sheet block.
     * Builds the [sign_up_sheet] shortcode from block attributes and renders it,
     * so the editor can display a live preview via ServerSideRender.
     *
     * When a later do_shortcode pass is queued on the filter currently running (the_content,
     * widget_block_content), the shortcode string is returned unrendered so core's own pass runs
     * it and never rescans the output. Rendering here would hand the output to that pass, which
     * parses any raw square brackets in it as shortcodes.
     *
     * @param array $attributes Block attributes.
     *
     * @return string Rendered shortcode output, or the shortcode itself when core renders it later.
     * @see Block::isShortcodePassPending()
     */
    public function renderBlock($attributes)
    {
        $shortcode = '[sign_up_sheet';

        // When mode is explicitly 'list', skip id even if stored (id is preserved for round-tripping).
        // When mode is empty (legacy blocks), infer from whether id is set.
        $mode = $attributes['mode'] ?? '';
        $isListingMode = ($mode === 'list') || ($mode === '' && empty($attributes['id']));

        if (!$isListingMode && !empty($attributes['id'])) {
            $cleanId = str_replace(['[', ']'], '', $attributes['id']);
            $shortcode .= ' id="' . esc_attr($cleanId) . '"';
        }

        if (!empty($attributes['listTitle'])) {
            $cleanTitle = str_replace(['[', ']'], '', $attributes['listTitle']);
            $shortcode .= ' list_title="' . esc_attr($cleanTitle) . '"';
        }

        // Pro-only attributes are ignored when Pro is not active,
        // even if values were previously saved while Pro was enabled.
        if (Id::isPro()) {
            if (!empty($attributes['categorySlug'])) {
                $cleanSlug = str_replace(['[', ']'], '', $attributes['categorySlug']);
                $shortcode .= ' category_slug="' . esc_attr($cleanSlug) . '"';
            }

            if (!empty($attributes['hasListTitleIsCategory'])) {
                $shortcode .= ' list_title_is_category="' . esc_attr($attributes['hasListTitleIsCategory']) . '"';
            }
        }

        $shortcode .= ']';

        if ($this->isShortcodePassPending()) {
            return $shortcode;
        }

        return do_shortcode($shortcode);
    }

    /**
     * Whether core's do_shortcode() is hooked later on the filter that is running right now
     *
     * @return bool
     */
    private function isShortcodePassPending(): bool
    {
        $hook = current_filter();
        if ($hook === '' || empty($GLOBALS['wp_filter'][$hook]) || !($GLOBALS['wp_filter'][$hook] instanceof \WP_Hook)) {
            return false;
        }

        $shortcodePriority = has_filter($hook, 'do_shortcode');
        $currentPriority = $GLOBALS['wp_filter'][$hook]->current_priority();

        return $shortcodePriority !== false && $currentPriority !== false && $shortcodePriority > $currentPriority;
    }
}
