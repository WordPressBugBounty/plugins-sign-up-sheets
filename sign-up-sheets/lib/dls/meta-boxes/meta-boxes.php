<?php

/**
 * Meta Boxes
 *
 * A class to easily add custom meta boxes and fields programmatically.
 * Includes "Preview" support via transients.
 *
 * Requires WordPress 3.5+
 *
 * NOTE: To add a taxonomy field, the actual taxonomy needs to be added outside
 * of this class as well as removing the default taxonomy metabox.  Taxonomies
 * through this class can be added to make use of radio buttons instead of
 * checkboxes (other features may be added in the future).
 *
 *  ## Changelog
 *  ### 2.0.0
 *  * **[Breaking Change]** Removed the field types, hooks and AJAX handlers listed below. Code that
 *    registers these field types or uses these hooks must be updated or will no longer work.
 *  * Removed the unused `show_column` admin column, quick edit and bulk edit support,
 *    including the `dlsmb_save_bulk_edit` AJAX handler.
 *  * Removed the unused `image` field type, its `dlsmb_image_data` AJAX handler and
 *    the media library tab filter.
 *  * Removed the unused Google Maps `map` field type, `addMapJs()` and `assets/google-map.js`.
 *  * Removed the bundled jQuery UI datepicker fallback since core always registers it.
 *  * Removed the unused `timepicker` and `datetimepicker` field types and the bundled
 *    jQuery Timepicker Addon, along with the `dlsmb_timepicker_args` and
 *    `dlsmb_datetimepicker_args` filters.
 *
 *  ### 1.1.1
 *  * Hardened the bulk edit AJAX handler with nonce verification and capability checks.
 *  * SUS-185: Hardened `capturePreviewMetaToTransient()` with nonce verification and an
 *    `edit_post` capability check, preventing unauthenticated preview transient poisoning.
 *  * SUS-186: Escaped select/multiselect field output (`data-placeholder` attribute and
 *    option values/labels) in `_displayInput()` to prevent stored XSS.
 *  * Escaped remaining field label and option output in `_displayField()`/`_displayInput()`.
 *  * Updated assets to use filetime rather than version to prevent caching issues.
 *
 *  ### 1.1.0
 *  * Added transient-based Preview support.
 *  * Added `show_when` field option for conditional visibility.
 *  * Added `initial_value` field option to pre-populate fields with no saved value.
 *  * Replaced Chosen jQuery library with Tom Select for multiselect fields.
 *  * Fixed taxonomy tab toggle ("All" / "Most Used").
 *  * Applied PSR-12 formatting and PHPStan compliance cleanup.
 *
 * @version 2.0.0
 * @author Fetch Designs & Liventus, Inc.
 * @copyright 2013-2026 Fetch Designs <https://www.fetchdesigns.com/>
 * @license http://opensource.org/licenses/gpl-license.php GNU Public License
 */

namespace FDSUS\Lib\Dls\MetaBoxes;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use WP_Post;

class MetaBoxes
{
    /**
     * Meta Box Definition
     *
     * @var array $meta_box
     */
    public $prefix = 'dlsmb';
    public $version = '2.0.0';
    private $meta_box;
    public static $addTimeDateJqueryDone = false;

    /**
     * Safely unserialize WordPress data with no allowed classes
     *
     * @param string $data Data that might be unserialized
     * @return mixed Unserialized data can be any type
     */
    private function safeMaybeUnserialize($data)
    {
        if (is_serialized($data)) {
            return @unserialize($data, array('allowed_classes' => false));
        }
        return $data;
    }

    /**
     * Build a transient key for preview data for a post
     */
    private function buildPreviewTransientKey($postId, $userId = null)
    {
        if ($userId === null) {
            $userId = get_current_user_id();
        }
        return 'dlsmb_preview_' . intval($postId) . '_' . $this->meta_box['id'] . '_' . $userId;
    }

    public static function buildPreviewAllTransientKey($postId, $userId = null)
    {
        if ($userId === null) {
            $userId = get_current_user_id();
        }
        return 'dlsmb_preview_all_' . intval($postId) . '_' . $userId;
    }

    /**
     * Get a single preview value by meta key for a given post, or a default
     *
     * @param int         $postId
     * @param string      $key
     * @param mixed|null  $default
     * @param int|null    $userId
     * @return mixed
     */
    public static function getPreviewValue($postId, $key, $default = null, $userId = null)
    {
        $payload = get_transient(self::buildPreviewAllTransientKey($postId, $userId));
        $value = (is_array($payload) && array_key_exists($key, $payload)) ? $payload[$key] : $default;
        /**
         * Filter a DLSMB preview value before returning
         *
         * @param mixed  $value   The resolved value (or default)
         * @param int    $postId
         * @param string $key
         * @param mixed  $default
         */
        return apply_filters('dlsmb_preview_value', $value, $postId, $key, $default);
    }

    /**
     * Capture posted meta for preview into a transient, without saving to the DB
     */
    public function capturePreviewMetaToTransient()
    {
        if (!is_admin()) {
            return;
        }
        if (!isset($_REQUEST['wp-preview']) || $_REQUEST['wp-preview'] !== 'dopreview') {
            return;
        }
        $postId = isset($_POST['post_ID']) ? intval($_POST['post_ID']) : 0;
        if (!$postId) {
            return;
        }

        // Verify nonce
        $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
        if (!wp_verify_nonce($nonce, 'update-post_' . $postId)) {
            return;
        }

        // Verify capability
        if (!current_user_can('edit_post', $postId)) {
            return;
        }

        // Only for our post types
        $postType = isset($_POST['post_type']) ? sanitize_key($_POST['post_type']) : get_post_type($postId);
        if (!in_array($postType, (array)$this->meta_box['post_type'])) {
            return;
        }

        // Collect only fields from this meta box
        $payload = array();
        foreach ($this->meta_box['fields'] as $field) {
            $key = isset($field['key']) ? $field['key'] : null;
            if (!$key) {
                continue;
            }

            if (array_key_exists($key, $_POST)) {
                $payload[$key] = stripslashes_deep($_POST[$key]);
                continue;
            }

            // Handle unchecked states so preview can clear values
            switch (isset($field['type']) ? $field['type'] : '') {
                case 'checkbox':
                    // Unchecked -> no POST value; represent as empty string (falsey)
                    $payload[$key] = '';
                    break;
                case 'checkboxes':
                case 'multiselect':
                    // None selected -> represent as empty array
                    $payload[$key] = array();
                    break;
                default:
                    // For other types, absence means no change
                    break;
            }
        }
        if (empty($payload)) {
            return;
        }

        // Store for configurable TTL (per metabox)
        $ttl = apply_filters('dlsmb_preview_ttl', 15 * MINUTE_IN_SECONDS, $postId, $this->meta_box['id']);
        set_transient($this->buildPreviewTransientKey($postId), $payload, $ttl);

        // Also merge into a post-wide preview payload for front-end preview reads
        $allKey = self::buildPreviewAllTransientKey($postId);
        $existing = get_transient($allKey);
        if (!is_array($existing)) {
            $existing = array();
        }
        $merged = array_merge($existing, $payload);
        set_transient($allKey, $merged, $ttl);
    }

    /**
     * During preview requests, read meta from transient payload if present
     */
    public function previewMetaFromTransient($value, $object_id, $meta_key, $single)
    {
        if (!(function_exists('is_preview') && is_preview())) {
            return $value;
        }
        if (empty($meta_key)) {
            return $value;
        }

        // Allow plugins to opt-out certain keys
        if (!apply_filters('dlsmb_preview_allow_meta_key', true, $meta_key, $object_id)) {
            return $value;
        }

        $post = get_post($object_id);
        if (!$post || !in_array($post->post_type, (array)$this->meta_box['post_type'])) {
            return $value;
        }

        $transient = get_transient($this->buildPreviewTransientKey($object_id));
        if (!is_array($transient) || !array_key_exists($meta_key, $transient)) {
            return $value;
        }

        $override = $transient[$meta_key];
        // Match get_post_meta return shape
        if ($single) {
            return $override;
        }
        // Return array of values for multi-value storage types
        return is_array($override) ? $override : array($override);
    }

    /**
     * Flush preview transient after a real save
     */
    public function flushPreviewTransientOnSave($postId, $post)
    {
        // Previews are only captured for this meta box's post types
        if (!isset($post->ID) || !in_array($post->post_type, (array)$this->meta_box['post_type'])) {
            return;
        }
        delete_transient($this->buildPreviewTransientKey($postId));
        delete_transient(self::buildPreviewAllTransientKey($postId));
    }

    /**
     * Global metadata filter so front-end preview can read transient values without metabox instances
     */
    public static function globalPreviewMetaFromTransient($value, $object_id, $meta_key, $single)
    {
        if (!(function_exists('is_preview') && is_preview())) {
            return $value;
        }
        if (empty($meta_key)) {
            return $value;
        }
        if (!apply_filters('dlsmb_preview_allow_meta_key', true, $meta_key, $object_id)) {
            return $value;
        }

        $post = get_post($object_id);
        if (!$post) {
            return $value;
        }

        $allKey = self::buildPreviewAllTransientKey($object_id);
        $payload = get_transient($allKey);
        if (!is_array($payload) || !array_key_exists($meta_key, $payload)) {
            return $value;
        }

        $override = $payload[$meta_key];
        if ($single) {
            return $override;
        }
        return is_array($override) ? $override : array($override);
    }

    /**
     * Initialize Class
     *
     * @param array $meta_box
     */
    public function __construct($meta_box)
    {
        // Clean Input
        $defaults = array(
            'id' => null, // HTML 'id' attribute of the edit screen section
            'title' => ' ',
            'post_type' => 'page',
            'limit_ids' => false, // array of post IDs to which the meta box is limited or false if ignored
            'context' => 'normal', // ('normal', 'advanced', or 'side')
            'priority' => 'default', // ('high', 'core', 'default' or 'low')
            'fields' => array( // the value of this field is not set as a default, just included for reference
                'label' => null,
                'key' => null,
                'type' => 'text',
                'options' => array(),
                'initial_value' => null,
                'show_when' => array( // conditional visibility configuration
                    'field' => null,
                    'values' => array(),
                ),
                'style' => null,
                'wrap_class' => null, // appended to class attribute string on parent wrapping element
                'class' => null, // appended to class attribute string (ex: 'chosen-select' on a multiselect type)
                'ui_enhanced' => 'auto', // 'auto' | 'none' | 'tom' – enhanced UI for selects
                'append' => null, // append after field
                'args' => array(), // arguments to pass to related function (like wp_editor)
                'disabled' => false, // if field is disabled for editing
                'box_label_override' => null, // overrides the label on a single checkbox
                'fields' => array(), // used for sub fields in repeater
                'order' => 0, // used to sort the fields when output
            ),
        );
        $this->meta_box = array_intersect_key($meta_box + $defaults, $defaults);

        add_action('add_meta_boxes', array(&$this, 'addMetaBoxes'), 10, 2);
        add_action('save_post', array(&$this, 'saveDetails'), 10, 2);
        add_action('admin_enqueue_scripts', array(&$this, 'adminEnqueueScripts'), 10);
        add_action('admin_head', array(&$this, 'addTimeDateJquery'));
        // Preview support via transients (no DB writes on preview)
        add_action('admin_init', array($this, 'capturePreviewMetaToTransient'));
        add_filter('get_post_metadata', array($this, 'previewMetaFromTransient'), 9, 4);
        add_action('save_post', array($this, 'flushPreviewTransientOnSave'), 9, 2);
        // Also provide a global filter so front-end queries outside this instance can read preview values
        add_filter('get_post_metadata', array(__CLASS__, 'globalPreviewMetaFromTransient'), 8, 4);
    }

    /**
     * Output inline admin JS for show_when field dependencies and taxonomy tabs (once per request)
     */
    public function addTimeDateJquery()
    {
        if (! self::$addTimeDateJqueryDone) {
            ?>
            <script type="text/javascript">
                (function ($) {
                    $(document).ready(function () {
                        // Field dependency handler
                        function evalDependencies() {
                            $('[data-show-when-field]').each(function(){
                                const $container = $(this);
                                const controller = $container.data('show-when-field');
                                let required = $container.data('show-when-values');
                                if (typeof required === 'string') { try { required = JSON.parse(required); } catch(e){} }
                                if (!$.isArray(required)) { required = [required]; }

                                let matches = false;
                                const $radios = $('input[type=radio][name="'+controller+'"]');
                                const $checkbox = $('input[type=checkbox][name="'+controller+'"]');
                                const $select = $('select[name="'+controller+'"]');

                                if ($radios.length) {
                                    const val = $radios.filter(':checked').val();
                                    matches = required.indexOf(val) !== -1;
                                } else if ($select.length) {
                                    const valSel = $select.val();
                                    if ($.isArray(valSel)) {
                                        for (let i=0;i<valSel.length;i++){ if (required.indexOf(valSel[i]) !== -1){ matches = true; break; } }
                                    } else {
                                        matches = required.indexOf(valSel) !== -1;
                                    }
                                } else if ($checkbox.length) {
                                    const valCb = $checkbox.is(':checked') ? ($checkbox.val() || 'true') : '';
                                    matches = required.indexOf(valCb) !== -1;
                                }

                                if (matches) {
                                    $container.show();
                                } else {
                                    $container.hide();
                                }
                            });
                        }

                        // Bind changes on potential controller inputs
                        $(document).on('change', 'input[type=radio], input[type=checkbox], select', evalDependencies);
                        evalDependencies();

                        // Ensure taxonomy tabs toggle correctly even if core JS doesn't bind
                        $(document).on('click', '.categorydiv .category-tabs a', function(e){
                            var href = $(this).attr('href');
                            if (!href || href.charAt(0) !== '#') return; // let normal links through
                            e.preventDefault();
                            var $wrap = $(this).closest('.categorydiv');
                            $wrap.find('.tabs-panel').hide();
                            $wrap.find(href).show();
                        });
                    });
                })(jQuery);
            </script>
            <?php
        }
        self::$addTimeDateJqueryDone = true;
    }

    /**
     * Admin Init to actually add the meta box
     *
     * @param string $postType
     * @param WP_Post $post
     */
    public function addMetaBoxes($postType, $post)
    {
        if ($postType !== $this->meta_box['post_type']) {
            return;
        }

        if (
            !empty($this->meta_box['limit_ids'])
            && is_array($this->meta_box['limit_ids'])
            && (
                in_array($post->ID, $this->meta_box['limit_ids'])
                || in_array($post->post_name, $this->meta_box['limit_ids'])
            )
        ) {
            return;
        }

        add_meta_box(
            $this->meta_box['id'],
            $this->meta_box['title'],
            array($this, 'displayFields'),
            $this->meta_box['post_type'],
            $this->meta_box['context'],
            $this->meta_box['priority']
        );
    }

    /**
     * Sort by order
     *
     * @param array $a
     * @param array $b
     *
     * @return int
     */
    public function sortByOrder($a, $b)
    {
        if (!isset($a['order'])) {
            $a['order'] = 0;
        }
        if (!isset($b['order'])) {
            $b['order'] = 0;
        }
        $result = 0;
        if ($a['order'] > $b['order']) {
            $result = 1;
        } else {
            if ($a['order'] < $b['order']) {
                $result = -1;
            }
        }
        return $result;
    }

    /**
     * Display the fields in the edit pages
     */
    public function displayFields()
    {
        global $post;
        $custom = get_post_custom($post->ID);

        usort($this->meta_box['fields'], array(&$this, 'sortByOrder'));

        // If this is a preview context, overlay transient meta for proper rendering (esp. repeaters)
        if (function_exists('is_preview') && is_preview()) {
            $previewPayload = get_transient($this->buildPreviewTransientKey($post->ID));
            if (is_array($previewPayload)) {
                foreach ($this->meta_box['fields'] as $field) {
                    $key = isset($field['key']) ? $field['key'] : null;
                    if (!$key || !array_key_exists($key, $previewPayload)) {
                        continue;
                    }

                    $posted = $previewPayload[$key];
                    switch ($field['type']) {
                        case 'checkboxes':
                        case 'multiselect':
                            // Expect an array of values for multi-value fields
                            $custom[$key] = is_array($posted) ? array_values($posted) : (array)$posted;
                            break;
                        case 'repeater':
                            // Store as single serialized value to match get_post_custom() shape
                            $custom[$key] = array(maybe_serialize($posted));
                            break;
                        default:
                            // Single-value fields
                            $custom[$key] = array($posted);
                            break;
                    }
                }
            }
        }

        foreach ($this->meta_box['fields'] as $field) {
            $value = (isset($custom[$field['key']])) ? $custom[$field['key']] : null;

            /**
             * Filter a metabox field value
             *
             * @param mixed $value Value of field
             * @param array $field Meta field
             * @param int $postId Post ID
             * @param array $meta_box Current meta box data
             * @return mixed Potentially altered value of field
             * @since 0.5
             */
            $shouldBypass = (is_preview() && isset($field['type']) && $field['type'] === 'repeater');
            $shouldBypass = apply_filters('dlsmb_bypass_field_override_on_preview', $shouldBypass, $field, $post->ID, $this->meta_box);
            if (!$shouldBypass) {
                $filtered_field_value = apply_filters($this->prefix . '_display_meta_field_value', $value, $field, $post->ID, $this->meta_box);
                if (isset($filtered_field_value['value'])) {
                    $value = $filtered_field_value['value'];
                }
                if (isset($filtered_field_value['field'])) {
                    $field = $filtered_field_value['field'];
                }
            }

            if ($field['type'] == 'taxonomy') {
                $this->_displayTaxonomy($post, $field['key'], $field['input_type']);
            } elseif (in_array($field['type'], array('checkboxes', 'multiselect'))) {
                $this->_displayField($field, $value);
            } elseif (isset($value[0])) {
                $this->_displayField($field, $value[0]);
            } else {
                $this->_displayField($field, $value);
            }
        }
        reset($this->meta_box);
    }

    /**
     * @param $post
     * @param $taxonomy
     * @param string $input_type
     */
    private function _displayTaxonomy($post, $taxonomy, $input_type = 'checkbox')
    {
        // Checkbox mode: delegate to WP core's own checklist functions (the same
        // ones post_categories_meta_box() uses) instead of hand-rolling the markup.
        // Core's post.js relies on exact ids/classes (e.g. "popular-category") to
        // keep the "All"/"Most Used" tabs in sync; reinventing that markup is what
        // caused unchecked terms to silently resurrect on save (SUS: category
        // checkbox uncheck not saving). Core's functions also add taxonomy
        // hierarchy (parent/child indent) and assign_terms capability handling
        // that the hand-rolled version didn't have.
        if ($input_type === 'checkbox') {
            $tax = get_taxonomy($taxonomy);
            $name = 'tax_input[' . $taxonomy . '][]';
            ?>
            <div id="taxonomy-<?php echo esc_attr($taxonomy); ?>" class="categorydiv">

                <!-- Fallback so WP core still receives tax_input[<?php echo esc_attr($taxonomy); ?>] (and clears terms) when every box is unchecked -->
                <input type="hidden" name="<?php echo esc_attr($name); ?>" value="0" />

                <ul id="<?php echo esc_attr($taxonomy); ?>-tabs" class="category-tabs">
                    <li class="tabs">
                        <a href="#<?php echo esc_attr($taxonomy); ?>-all" tabindex="3"><?php echo esc_html($tax->labels->all_items); ?></a>
                    </li>
                    <li class="hide-if-no-js">
                        <a href="#<?php echo esc_attr($taxonomy); ?>-pop" tabindex="3"><?php esc_html_e('Most Used', 'sign-up-sheets'); ?></a>
                    </li>
                </ul>

                <div id="<?php echo esc_attr($taxonomy); ?>-pop" class="tabs-panel" style="display: none;">
                    <ul id="<?php echo esc_attr($taxonomy); ?>checklist-pop" class="categorychecklist form-no-clear">
                        <?php $popularIds = wp_popular_terms_checklist($taxonomy); ?>
                    </ul>
                </div>

                <div id="<?php echo esc_attr($taxonomy); ?>-all" class="tabs-panel tabs-panel-active">
                    <ul id="<?php echo esc_attr($taxonomy); ?>checklist"
                        class="list:<?php echo esc_attr($taxonomy); ?> categorychecklist form-no-clear">
                        <?php
                        wp_terms_checklist($post->ID, array(
                            'taxonomy' => $taxonomy,
                            'popular_cats' => $popularIds,
                        ));
                        ?>
                    </ul>
                </div>

            </div>
            <?php
            return;
        }

        // Non-checkbox (e.g. radio) input types: no WP core checklist equivalent exists,
        // so keep the original hand-rolled rendering. Not currently used by any field.
        $tax = get_taxonomy($taxonomy);
        $terms = get_terms($taxonomy, array('hide_empty' => 0));
        $name = 'tax_input[' . $taxonomy . ']';

        $postterms = get_the_terms($post->ID, $taxonomy);
        $current_ids = array();
        if ($postterms && !is_wp_error($postterms)) {
            foreach ($postterms as $t) {
                $current_ids[] = (int)$t->term_id;
            }
        }
        ?>

        <div id="taxonomy-<?php echo esc_attr($taxonomy); ?>" class="categorydiv">

            <!-- Display tabs-->
            <ul id="<?php echo esc_attr($taxonomy); ?>-tabs" class="category-tabs">
                <li class="tabs">
                    <a href="#<?php echo esc_attr($taxonomy); ?>-all" tabindex="3"><?php echo esc_html($tax->labels->all_items); ?></a>
                </li>
                <li class="hide-if-no-js">
                    <a href="#<?php echo esc_attr($taxonomy); ?>-pop" tabindex="3"><?php esc_html_e('Most Used', 'sign-up-sheets'); ?></a>
                </li>
            </ul>

            <!-- Display taxonomy terms -->
            <div id="<?php echo esc_attr($taxonomy); ?>-all" class="tabs-panel tabs-panel-active">
                <ul id="<?php echo esc_attr($taxonomy); ?>checklist"
                    class="list:<?php echo esc_attr($taxonomy) ?> categorychecklist form-no-clear">
                    <?php foreach ($terms as $term) {
                        $id = esc_attr($taxonomy . '-' . $term->term_id);
                        echo "<li id='$id'><label class='selectit'>";
                        $isChecked = in_array((int)$term->term_id, $current_ids, true) ? ' checked="checked"' : '';
                        echo "<input type='$input_type' id='in-$id' name='{$name}'" . $isChecked . " value='$term->term_id' />$term->name<br />";
                        echo "</label></li>";
                    } ?>
                </ul>
            </div>

            <!-- Display popular taxonomy terms -->
            <div id="<?php echo $taxonomy; ?>-pop" class="tabs-panel" style="display: none;">
                <ul id="<?php echo $taxonomy; ?>checklist-pop"
                    class="categorychecklist form-no-clear">
                    <?php
                    $popular = get_terms($taxonomy, array(
                        'orderby' => 'count',
                        'order' => 'DESC',
                        'number' => 10,
                        'hierarchical' => false,
                    ));
                    foreach ($popular as $term) {
                        $id = 'popular-' . $taxonomy . '-' . $term->term_id;
                        echo "<li id='$id'><label class='selectit'>";
                        $isChecked = in_array((int)$term->term_id, $current_ids, true) ? ' checked="checked"' : '';
                        echo "<input type='$input_type' id='in-$id' name='{$name}' " . $isChecked . " value='$term->term_id' />$term->name<br />";
                        echo "</label></li>";
                    } ?>
                </ul>
            </div>

        </div>
        <?php
    }

    /**
     * Save details when data is updated
     *
     * @param int $postId
     * @param WP_Post $post
     *
     * @return mixed
     */
    public function saveDetails($postId, $post)
    {
        if (
            !isset($post->ID)
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
            || wp_is_post_revision($postId)
            || !in_array($post->post_type, (array)$this->meta_box['post_type'])
        ) {
            return $postId;
        }

        foreach ($this->meta_box['fields'] as $field) {
            $value = null;

            // Remove blanks from repeater
            if ($field['type'] == 'repeater' && isset($_POST[$field['key']]) && is_array($_POST[$field['key']])) {
                usort($field['fields'], array(&$this, 'sortByOrder'));
                foreach ($_POST[$field['key']] as $key => $value) {
                    $has_value = false;
                    if (!is_array($value)) {
                        unset($_POST[$field['key']][$key]);
                        continue;
                    }
                    foreach ($value as $v) {
                        if (isset($v) && $v != '') {
                            $has_value = true;
                            break;
                        }
                    }
                    if ($has_value === false) {
                        unset($_POST[$field['key']][$key]);
                    }
                }
                reset($_POST[$field['key']]);
            }

            if (isset($_POST[$field['key']])) {
                $value = $_POST[$field['key']];
            }
            $value = (isset($value)) ? $this->sanitizeFieldValue($value, $field) : null;
            $meta_key = $field['key'];
            $meta_value = $value;

            /**
             * Filter whether to update metadata of a specific DLSMB field
             *
             * Returning a non-null value will effectively short-circuit loop
             * of the foreach.
             *
             * @since 0.5
             *
             * @param null|bool $check Whether to allow updating metadata.
             * @param int $postId Post ID.
             * @param string $meta_key Meta key.
             * @param mixed $meta_value Meta value. Must be serializable if non-scalar.
             */
            $check = apply_filters('dlsmb_update_post_metadata', null, $post->ID, $meta_key, $meta_value);
            if (null !== $check) {
                continue;
            }

            $value = apply_filters('dlsmb_values_before_save', $value, $field['key'], $post);
            $this->_saveMeta($post->ID, $value, $field);
        }
        reset($this->meta_box);

        do_action('dlsmb_save_details_after', $this->meta_box);
    }

    /**
     * Sanitize a submitted value according to its field type
     *
     * Values are expected slashed, as received in $_POST, and are returned slashed.
     * A field may set 'sanitize' => 'plaintext' (textarea, keeps literal "<...>" text) or 'kses' (allows post content HTML). On a repeater it is the default for its cells.
     *
     * @param mixed $value
     * @param array $field
     *
     * @return string|array<int|string, mixed>
     */
    private function sanitizeFieldValue($value, $field)
    {
        $type = isset($field['type']) ? $field['type'] : '';

        if ($type === 'repeater') {
            if (!is_array($value)) {
                return '';
            }
            // A repeater-level 'sanitize' is the default for any cell that doesn't set its own
            $cellDefault = isset($field['sanitize']) ? array('sanitize' => $field['sanitize']) : array();
            $subFields = array();
            foreach ((array)($field['fields'] ?? array()) as $subField) {
                if (isset($subField['key'])) {
                    $subFields[$subField['key']] = $subField + $cellDefault;
                }
            }
            foreach ($value as $rowKey => $row) {
                if (!is_array($row)) {
                    unset($value[$rowKey]);
                    continue;
                }
                foreach ($row as $cellKey => $cell) {
                    $row[$cellKey] = $this->sanitizeFieldValue(
                        $cell,
                        isset($subFields[$cellKey]) ? $subFields[$cellKey] : array('type' => 'text') + $cellDefault
                    );
                }
                $value[$rowKey] = $row;
            }
            return $value;
        }

        if (is_array($value)) {
            foreach ($value as $k => $v) {
                $value[$k] = $this->sanitizeFieldValue($v, array('type' => $type));
            }
            return $value;
        }

        if (!is_scalar($value)) {
            return '';
        }

        // Fields rendered as HTML (e.g. task titles) keep the post content tag allowlist
        if ($type === 'wysiwyg' || (isset($field['sanitize']) && $field['sanitize'] === 'kses')) {
            return wp_slash(wp_kses_post(wp_unslash((string)$value)));
        }

        switch ($type) {
            case 'textarea':
                // Plain-text bodies (e.g. email templates) keep literal "<...>" runs such as "<{removal_link}>"
                if (isset($field['sanitize']) && $field['sanitize'] === 'plaintext') {
                    $value = str_replace(array("\r\n", "\r"), "\n", wp_check_invalid_utf8((string)$value));
                    return trim($value);
                }
                return sanitize_textarea_field((string)$value);
            default:
                return sanitize_text_field((string)$value);
        }
    }

    /**
     * Save meta
     *
     * @param int   $postId
     * @param null  $value
     * @param array $field
     */
    private function _saveMeta($postId, $value, $field)
    {
        // Convert display date format to db date Ymd, saving unparseable input as empty
        if ($field['type'] === 'datepicker') {
            if (is_array($value)) {
                $value = reset($value);
            }
            if (!is_scalar($value)) {
                $value = '';
            }
            if (!empty($value) && $value != '0000-00-00') {
                $timestamp = strtotime(sanitize_text_field(wp_unslash((string)$value)));
                $value = $timestamp !== false ? date('Ymd', $timestamp) : '';
            }
        }

        if (!array_key_exists($field['key'], $_POST)) {
            // TODO needed to remove for saving things like checkboxes which won't be in post - need to fix for bulk edit
            $inlineEdit = isset($_POST['_inline_edit']) ? $_POST['_inline_edit'] : null ;
            if (
                in_array($field['type'], array('checkbox', 'checkboxes'))
                && wp_verify_nonce($inlineEdit, 'inlineeditnonce') == false
            ) {
                // Only delete if we're actually processing a form submission (not programmatic like wp_insert_post)
                // Check if this is a real form save by seeing if ANY post data exists
                if (!empty($_POST)) {
                    delete_post_meta($postId, $field['key']);
                }
            }
            return;
        }
        // TODO needed to remove for saving things like checkboxes which won't be in post - need to fix for bulk edit

        if (in_array($field['type'], array('checkboxes', 'multiselect'))) {
            // Overwrite all values if changed
            $currValue = get_post_meta($postId, $field['key']);
            if ($currValue != $value) {
                delete_post_meta($postId, $field['key']);
                foreach ((array)$value as $v) {
                    add_post_meta($postId, $field['key'], $v);
                }
            }
            return;
        }

        update_post_meta($postId, $field['key'], $value);
    }

    /**
     * Cache-busting version for a bundled asset, based on its filemtime instead of a hardcoded
     * string that has to be bumped by hand.
     *
     * @param string $relativePath Path under this directory, e.g. 'assets/admin.js'
     * @param string $fallback     Used if the file can't be found
     */
    private function assetVersion(string $relativePath, string $fallback = ''): string
    {
        $path = __DIR__ . '/' . ltrim($relativePath, '/');
        return file_exists($path) ? (string) filemtime($path) : $fallback;
    }

    /**
     * Admin Enqueue Scripts
     */
    public function adminEnqueueScripts()
    {
        // Datepicker (registered by core)
        wp_enqueue_script('jquery-ui-datepicker');

        // Enqueue jQuery UI CSS that matches UI version
        global $wp_scripts;
        $ui_core = (isset($wp_scripts->registered['jquery-ui-core'])) ? $wp_scripts->registered['jquery-ui-core'] : null;
        if (
            isset($wp_scripts->registered['jquery-ui-core'])
            && ! empty($ui_core->ver)
            && $url = (is_ssl() ? 'https' : 'http') . '://ajax.googleapis.com/ajax/libs/jqueryui/' . $ui_core->ver . '/themes/smoothness/jquery-ui.css'
        ) {
            // CDN-hosted, so use core's own jquery-ui-core version instead of a local filemtime.
            wp_enqueue_style($this->prefix . '-jquery-ui', $url, array(), $ui_core->ver);
        }

        // Tom Select (Enhanced Select UI)
        wp_enqueue_script(
            $this->prefix . '-tom-select',
            plugins_url('assets/tom-select.complete.min.js', __FILE__),
            array( 'jquery' ),
            $this->assetVersion('assets/tom-select.complete.min.js', '2.3.1'),
            true
        );
        wp_enqueue_style(
            $this->prefix . '-tom-select',
            plugins_url('assets/tom-select.css', __FILE__),
            array(),
            $this->assetVersion('assets/tom-select.css', '2.3.1')
        );

        // General
        wp_enqueue_script(
            $this->prefix . '-main',
            plugins_url('assets/admin.js', __FILE__),
            array( 'jquery', 'jquery-ui-sortable', 'jquery-ui-datepicker' ),
            $this->assetVersion('assets/admin.js', $this->version),
            true
        );
        wp_enqueue_style(
            $this->prefix . '-style',
            plugins_url('assets/style.css', __FILE__),
            array(),
            $this->assetVersion('assets/style.css', $this->version)
        );
    }

    /**
     * Display field
     *
     * @param array $field
     * @param string $value
     * @param string $repeaterKey
     * @param int $repeaterCount
     */
    private function _displayField($field, $value, $repeaterKey = null, $repeaterCount = 0)
    {
        $depAttr = '';
        if (!empty($field['show_when']) && is_array($field['show_when'])) {
            $controllerField = isset($field['show_when']['field']) ? $field['show_when']['field'] : '';
            $values = isset($field['show_when']['values']) ? $field['show_when']['values'] : '';
            if (!is_array($values)) {
                $values = array($values);
            }
            $depAttr = ' data-show-when-field="' . esc_attr($controllerField) . '" data-show-when-values=' . "'" . esc_attr(json_encode(array_values($values))) . "'";
        }

        echo '<div class="dlsmb-field dlsmb-field-type-' . $field['type']
            . ' dlsmb-field-key-' . $field['type'] . '-' . $field['key']
            . (!empty($field['wrap_class']) ? ' ' . $field['wrap_class'] : '')
            . '"' . $depAttr . '>';

        $id = $this->prefix . '-field-' . $field['type'] . '-' . $this->_repeaterNameAsId($repeaterKey) . '-' . $repeaterCount . '-' . $field['key'];
        if (!empty($field['label'])) {
            echo '<label for="' . $id . '" class="dlsmb-main-label">' . esc_html($field['label']) . '</label>';
        }

        $this->_displayInput($field, $value, $repeaterKey, $repeaterCount);

        if (!empty($field['append'])) {
            echo $field['append'];
        }

        echo '</div>';
    }

    /**
     * Display actual input, select, textarea, etc field
     *
     * @param $field
     * @param $value
     * @param null $repeaterKey
     * @param int $repeaterCount
     *
     * @todo finish adding disabled to all field types
     */
    private function _displayInput($field, $value, $repeaterKey = null, $repeaterCount = 0)
    {
        $field_name = (is_null($repeaterKey)) ? $field['key'] : $repeaterKey . '[' . $repeaterCount . '][' . $field['key'] . ']';
        $value = apply_filters('dlsmb_values_before_render', $value, $field_name, get_post());
        $id = $this->prefix . '-field-' . $field['type'] . '-' . $this->_repeaterNameAsId($repeaterKey) . '-' . $repeaterCount . '-' . $field['key'];

        if (empty($field['class'])) {
            $field['class'] = null;
        }

        // Determine an effective value that can honor a provided initial_value
        $effectiveValue = $value;
        $isUnset = ($effectiveValue === null || $effectiveValue === '' || (is_array($effectiveValue) && empty($effectiveValue)));
        if ($isUnset && isset($field['initial_value'])) {
            $initial = $field['initial_value'];
            $typeForInitial = isset($field['type']) ? $field['type'] : '';
            if (in_array($typeForInitial, array('radio', 'select', 'dropdown'), true)) {
                if ($initial === 'first' && !empty($field['options']) && is_array($field['options'])) {
                    $keys = array_keys($field['options']);
                    $effectiveValue = (string)$keys[0];
                } else {
                    $effectiveValue = (string)$initial;
                }
            } else {
                $effectiveValue = $initial;
            }
        }

        // Use the effective value going forward
        $value = $effectiveValue;

        switch ($field['type']) {
            case 'textarea':
                echo sprintf(
                    '<textarea class="dlsmb-field-element" name="%1$s" id="%2$s" style="%3$s" %4$s %5$s>%6$s</textarea>',
                    $field_name,
                    $id,
                    'width: 100%; ' . (!empty($field['style']) ? ' ' . $field['style'] : null),
                    !empty($field['rows']) ? ' rows="' . $field['rows'] . '"' : null,
                    !empty($field['disabled']) ? ' disabled="disabled"' : null,
                    esc_html($value)
                );
                break;

            case 'wysiwyg':
                $field['args']['textarea_name'] = $field_name;
                $field['args']['editor_class'] = 'dlsmb-field-element';
                wp_editor($value, $id, $field['args']);
                break;

            case 'radio':
                foreach ($field['options'] as $opt_key => $opt_val) {
                    $checked = ((string)$value === (string)$opt_key) ? ' checked="checked"' : null;
                    $optId = esc_attr($id . '-' . $opt_key);
                    echo '<input type="radio" name="' . $field_name . '" value="' . esc_attr($opt_key) . '" class="dlsmb-field-element" id="' . $optId . '"' . $checked . '> <label for="' . $optId . '">' . esc_html($opt_val) . '</label><br />';
                }
                break;

            case 'checkbox':
                $checked = ($value === 'true') ? ' checked="checked"' : null;
                $boxLabel = empty($field['box_label_override']) ? esc_html__('True', 'sign-up-sheets') : $field['box_label_override'];
                echo '<input type="checkbox" name="' . $field_name . '" value="true" class="dlsmb-field-element" id="' . $id . '"' . $checked . '> <label for="' . $id . '" class="dlsmb-checkbox">' . $boxLabel . '</label><br />';
                break;

            case 'checkboxes':
                foreach ($field['options'] as $opt_key => $opt_val) {
                    echo sprintf(
                        '<label for="%4$s"><input type="checkbox" name="%1$s[]" value="%2$s" class="dlsmb-field-element" id="%4$s" %5$s> %3$s</label><br />',
                        $field_name,
                        esc_attr($opt_key),
                        esc_html($opt_val),
                        sanitize_key($id . '-' . $opt_key),
                        in_array((string)$opt_key, (array)$value, true) ? ' checked="checked"' : null
                    );
                }
                break;

            case 'dropdown':
            case 'select':
                echo sprintf(
                    '<select name="%1$s" id="%2$s" class="dlsmb-field-element %3$s" %4$s data-placeholder="%5$s">',
                    $field_name,
                    $id,
                    $field['class'],
                    !empty($field['disabled']) ? ' disabled="disabled"' : null,
                    esc_attr($value)
                );
                foreach ($field['options'] as $opt_key => $opt_val) {
                    $checked = ($value === (string)$opt_key) ? ' selected="selected"' : null;
                    echo '<option value="' . esc_attr($opt_key) . '" ' . $checked . '>' . esc_html($opt_val) . '</option>';
                }
                echo '</select>';
                break;

            case 'multiselect':
                $uiSetting = isset($field['ui_enhanced']) ? $field['ui_enhanced'] : 'auto';
                $uiSetting = ($uiSetting === 'auto') ? apply_filters('dlsmb_multiselect_ui', 'tom', $field, $this->meta_box) : $uiSetting;
                $uiAttr = ($uiSetting !== 'none') ? ' data-dlsmb-ui="' . esc_attr($uiSetting) . '"' : '';
                $enhancedClass = ($uiSetting !== 'none') ? ' dlsmb-enhanced-select' : '';

                // Optional remote search: when JS runs, Tom Select fetches matches from this
                // admin-ajax action instead of relying only on the server-rendered <option>s
                // below. Those options remain as the no-JS fallback and always include every
                // currently-selected value, so the field degrades to a plain (bounded) select
                // rather than losing data when JS is unavailable.
                $ajaxAttrs = '';
                if ($uiSetting === 'tom' && !empty($field['ajax_search']['action'])) {
                    $ajaxAction = (string)$field['ajax_search']['action'];
                    $ajaxAttrs .= ' data-dlsmb-ajax-action="' . esc_attr($ajaxAction) . '"';
                    $ajaxAttrs .= ' data-dlsmb-ajax-nonce="' . esc_attr(wp_create_nonce($ajaxAction)) . '"';
                }

                echo '<select name="' . $field_name . '[]" id="' . $field['key'] . '" class="dlsmb-field-element ' . $field['class'] . $enhancedClass . '" multiple="multiple"' . $uiAttr . $ajaxAttrs . '>';
                foreach ($field['options'] as $opt_key => $opt_val) {
                    $checked = (in_array((string)$opt_key, (array)$value, true)) ? ' selected="selected"' : null;
                    echo '<option value="' . esc_attr($opt_key) . '" ' . $checked . '>' . esc_html($opt_val) . '</option>';
                }
                echo '</select>';
                break;

            case 'repeater':
                $value = (array)$this->safeMaybeUnserialize($value);
                $blank_row = array();

                echo PHP_EOL . PHP_EOL . '<table><thead><tr>' . PHP_EOL;

                // Head
                usort($field['fields'], array(&$this, 'sortByOrder'));
                foreach ($field['fields'] as $f) {
                    echo '<th class="dlsmb-repeater-cell-' . esc_attr($field['key'] . '-' . $f['key']) . '">' . $f['label'] . '</th>' . PHP_EOL;
                    $blank_row[$f['key']] = null;
                }
                reset($field['fields']);
                if (!in_array($blank_row, $value)) {
                    $value[] = $blank_row;
                }
                $value[] = $blank_row; // for template

                echo '<th class="dlsmb-js-add-remove"></th>';

                echo PHP_EOL . '</tr></thead><tbody>' . PHP_EOL;

                // Body
                if (!empty($value) && is_array($value)) {
                    $i = 0;
                    foreach ($value as $k => $v) {
                        /**
                         * Filter whether to override the output of repeater row
                         *
                         * Returning a non-null value will effectively short-circuit loop
                         * of the foreach.
                         *
                         * @since 1.0
                         *
                         * @param null|bool $check Whether to allow updating metadata.
                         * @param array $field
                         * @param array $v
                         * @param int $i
                         *
                         * @return null|mixed
                         */
                        $check = apply_filters($this->prefix . '_override_repeater_row', null, $field, $v, $i);
                        if (null !== $check) {
                            $i++;
                            continue;
                        }

                        $row_key = ($repeaterCount === 'X' || ($i + 1) == count($value)) ? 'X' : $i;
                        $repeaterKeyAppend = (is_null($repeaterKey)) ? $field['key'] : '[' . $row_key . '][' . $field['key'] . ']';
                        $repeaterKeyNew = $repeaterKey . $repeaterKeyAppend;
                        $blankClass = (($i + 1) == count($value)) ? " dlsmb-blank-repeater" : null;

                        echo sprintf(
                            '<tr class="%s %s" id="%s">',
                            'dlsmb-repeater-' . $field['key'] . '-row',
                            $blankClass,
                            'dlsmb-repeater-' . $this->_repeaterNameAsId($repeaterKeyNew) . '-row-' . $row_key . '"'
                        );
                        echo PHP_EOL;

                        // Fields
                        foreach ($field['fields'] as $f) {
                            echo '<td class="dlsmb-repeater-cell-' . esc_attr($field['key'] . '-' . $f['key']) . '">' . PHP_EOL;
                            $this->_displayField($f, (isset($v[$f['key']]) ? $v[$f['key']] : null), $repeaterKeyNew, $row_key);
                            echo '</td>' . PHP_EOL;
                        }

                        echo '<td class="dlsmb-js-add-remove">' . $this->_repeaterActions($field) . '</td>' . PHP_EOL;
                        echo '</tr>' . PHP_EOL;
                        reset($field['fields']);
                        $i++;
                    }
                }

                echo '</tbody></table>' . PHP_EOL . PHP_EOL;
                break;

            case 'datepicker':
                // NOTE: Display format is 'Y-m-d', Database format is 'Ymd'
                if (is_array($value)) {
                    $value = reset($value);
                }
                if (!empty($value)) {
                    $value = date('Y-m-d', strtotime($value));
                }
                echo '<input type="text" id="' . $id . '" name="' . $field_name . '" value="' . $value . '" class="dlsmb-field-element dlsmb-datepicker"' . (!empty($field['style']) ? ' style="' . $field['style'] . '"' : null) . ' />';
                break;

            case 'timezone':
                $current_offset = get_option('gmt_offset');
                $tzstring = $value;
                // Remove old Etc mappings. Fallback to gmt_offset.
                if (false !== strpos($tzstring, 'Etc/GMT')) {
                    $tzstring = '';
                }
                // Create a UTC+- zone if no timezone string exists
                if (empty($tzstring)) {
                    $check_zone_info = false;
                    if (0 == $current_offset) {
                        $tzstring = 'UTC+0';
                    } elseif ($current_offset < 0) {
                        $tzstring = 'UTC' . $current_offset;
                    } else {
                        $tzstring = 'UTC+' . $current_offset;
                    }
                }
                echo '<select id="' . $id . '" name="' . $field_name . '" class="dlsmb-field-element dlsmb-timezone"' . (!empty($field['style']) ? ' style="' . $field['style'] . '"' : null) . '>';
                echo wp_timezone_choice($tzstring);
                echo '</select>';
                break;

            case 'text':
            case 'hidden':
            case 'password':
                echo sprintf(
                    '<input type="%1$s" id="%2$s" name="%3$s" value="%4$s" class="dlsmb-field-element" %5$s %6$s />',
                    $field['type'],
                    $id,
                    $field_name,
                    esc_html($value),
                    !empty($field['style']) ? ' style="' . $field['style'] . '"' : null,
                    !empty($field['disabled']) ? ' disabled="disabled"' : null
                );
                break;

            default:
                echo '<input type="text" id="' . $id . '" name="' . $field_name . '" value="' . esc_html($value) . '" class="dlsmb-field-element" ' . (!empty($field['style']) ? ' style="' . $field['style'] . '"' : null) . ' />';
        }
    }

    /**
     * Get repeater actions output
     *
     * @param array $field
     *
     * @return string
     */
    private function _repeaterActions($field)
    {
        $actions = array(
            'add' => array(
                'title' => esc_html__('Add Row', 'sign-up-sheets'),
                'icon' => 'dashicons dashicons-plus-alt',
            ),
            'remove' => array(
                'title' => esc_html__('Delete Row', 'sign-up-sheets'),
                'icon' => 'dashicons dashicons-trash',
            ),
        );

        /**
         * Filter the repeater actions
         *
         * @since 1.0
         *
         * @param array $actions
         * @param array $field
         */
        $actions = apply_filters($this->prefix . '_repeater_actions', $actions, $field);

        if (!is_array($actions) || empty($actions)) {
            return '';
        }

        $out = '';
        foreach ($actions as $actionCode => $actionDetail) {
            $out .= sprintf(
                '<a href="#" class="dlsmb-icon dlsmb-js-%s" title="%s"><i class="%s"></i></a>' . PHP_EOL,
                $actionCode,
                $actionDetail['title'],
                $actionDetail['icon']
            );
        }

        return $out;
    }

    /**
     * @param string $name
     * @return mixed|string
     */
    private function _repeaterNameAsId($name)
    {
        $name = is_null($name) ? '' : $name;
        $asId = str_replace('][', '-', $name);
        $asId = str_replace('[', '-', $asId);
        $asId = str_replace(']', '-', $asId);
        $asId = rtrim($asId, '-');

        return $asId;
    }
}
