<?php

/**
 * Sheet Base Class
 */

namespace FDSUS\Model;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Model\Data as Data;
use FDSUS\Model\Signup as SignupModel;
use FDSUS\Model\Task as TaskModel;
use FDSUS\Model\TaskCollection as TaskCollectionModel;
use FDSUS\Utils;
use WP_Error;
use WP_Post;
use WP_Query;

/**
 * Class Sheet
 *
 * @property int $ID
 * @property string $post_status
 * @property string $post_title
 * @property bool $dlssus_use_task_dates
 * @property string $dlssus_date
 * @property string $dlssus_start_date
 * @property string $dlssus_end_date
 * @property string $dlssus_optional_phone
 * @property string $dlssus_optional_address
 * @property string $fdsus_optional_email
 * @property string $dlssus_hide_phone
 * @property string $dlssus_hide_address
 * @property string $dlssus_hide_email
 * @property string $dlssus_use_task_checkboxes
 * @property bool $dlssus_is_active
 * @property int $dlssus_task_count
 * @property string $dlssus_sheet_bcc
 * @property string $dlssus_compact_signups
 * @property string $dlssus_contiguous_task_signup_limit
 * @property string $dlssus_task_signup_limit
 * @property string $dlssus_sheet_email_conf_message
 * @property array $fdsus_autoclear
 * @property string $fdsus_last_autoclear
 * @property int $fdsus_close_days_before
 */
class SheetBase extends Base
{
    /** @var \FDSUS\Model\Data  */
    public $data;

    /** @var array|bool|WP_Post|null  */
    protected $wpPost;

    /** @var array  */
    public $custom_fields = array();

    /** @var array  */
    public $categories = array();

    /** @var int|null memoized result of getTotalSpots() */
    private $totalSpots;

    /** @var int|null memoized result of getSignupCount() */
    private $signupCount;

    /** @var string  */
    private static $defaultBaseSlug = 'sheet';

    /** @var string */
    public const POST_TYPE = 'dlssus_sheet';

    /**
     * Constructor
     *
     * @param int|WP_Post $id
     * @param bool        $tryV20First try getting by the old v2.0 ID first
     */
    public function __construct($id, $tryV20First = false)
    {
        parent::__construct();
        $this->data = new Data();
        if ($tryV20First) {
            $this->wpPost = $this->getByV20Id($id);
        }

        if (!is_object($this->wpPost) || !is_a($this->wpPost, 'WP_Post')) {
            $this->wpPost = $this->get($id);
        }
    }

    /**
     * Set sheet object
     *
     * @param int|WP_Post $id
     *
     * @return array|bool|null|WP_Post
     */
    protected function get($id)
    {
        $post = get_post($id);
        if (!is_a($post, 'WP_Post') || $post->post_type != self::POST_TYPE) {
            return false;
        }

        $this->setFields($post);

        return $post;
    }

    /**
     * Set SUS Fields
     *
     * @param WP_Post $post
     */
    public function setFields(&$post)
    {
        $metaFields = get_post_custom($post->ID);

        // Remove default "tasks" meta field, use posts instead
        unset($metaFields['dlssus_tasks']);

        // Map meta fields FIRST so metabox preview feature overrides apply to computed fields below
        foreach ($metaFields as $key => $value) {
            if (strpos($key, Id::PREFIX . '_') === 0 || strpos($key, 'fdsus_') === 0) {
                switch ($key) {
                    case 'fdsus_autoclear':
                        $post->{$key} = $value;
                        break;
                    default:
                        $post->{$key} = current($value);
                }
            }
        }

        // Extra task data
        $extra = $this->getExtraTaskDataBySheet($post->ID);
        $post->dlssus_task_count = !empty($extra->count) ? $extra->count : 0;

        // Set start/end date
        if (Id::isPro() && $post->dlssus_use_task_dates) {
            $startDate = $extra->minDate;
            $endDate = $extra->maxDate;
            $post->dlssus_date = null;
        } else {
            $startDate = $post->dlssus_date;
            $endDate = $post->dlssus_date;
        }
        $post->dlssus_start_date = $startDate;
        $post->dlssus_end_date = $endDate;

        // Set is_active
        $post->dlssus_is_active = false;
        if (
            (
                $post->post_status == 'publish'
                || (
                    $post->post_status == 'private'
                    && current_user_can('read_private_' . self::POST_TYPE)
                )
            ) && (
                empty($endDate) || (strtotime($endDate) + 864000) > current_time('timestamp')
            )
        ) {
            $post->dlssus_is_active = true;
        }
    }

    /**
     * Get by v2.0 ID
     *
     * @param int    $id
     *
     * @return WP_Post|false
     */
    protected function getByV20Id($id)
    {
        // Oldest match wins so later sheets carrying the same legacy ID cannot take over its shortcodes
        $query = new WP_Query(
            array(
                'post_type'      => self::POST_TYPE,
                'meta_key'       => 'dlssus_id_v2_0',
                'meta_value'     => $id,
                'post_status'    => 'any',
                'orderby'        => 'ID',
                'order'          => 'ASC',
                'posts_per_page' => 1,
                'no_found_rows'  => true,
            )
        );

        if (empty($query->posts)) {
            return false;
        }

        $post = current($query->posts);
        $this->setFields($post);

        return $post;
    }

    /**
     * Get Base Slug
     *
     * @return string|false
     */
    public static function getBaseSlug()
    {
        return ($value = get_option('dls_sus_sheet_slug')) ? $value : self::$defaultBaseSlug;
    }

    /**
     * Get name (plural or singular)
     *
     * @param bool $singular to retrieve singular rather than plural
     *
     * @return string
     */
    public static function getName($singular = false)
    {
        return $singular ? __('Sign-up Sheet', 'sign-up-sheets') : __('Sign-up Sheets', 'sign-up-sheets');
    }

    /**
     * Delete specified signups for this sheet
     *
     * @param array $idsToDelete
     *
     * @return WP_Error|true
     */
    public function deleteSignups($idsToDelete)
    {
        if (!is_array($idsToDelete)) {
            $idsToDelete = array($idsToDelete);
        }

        $args = array(
            'post_type'      => TaskModel::POST_TYPE,
            'post_parent'    => $this->ID,
            'post_status'    => 'publish',
            'posts_per_page' => -1,
        );
        $taskPosts = get_posts($args);

        foreach ($taskPosts as $taskPost) {
            $args = array(
                'post_type'      => SignupModel::POST_TYPE,
                'post_parent'    => $taskPost->ID,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
            );
            $signupPosts = get_posts($args);

            foreach ($signupPosts as $signupPost) {
                if (!in_array($signupPost->ID, $idsToDelete)) {
                    continue;
                }

                // Check object-level delete permission for this specific signup
                if (!current_user_can('delete_post', $signupPost->ID)) {
                    return new WP_Error(
                        'fdsus_not_permitted_to_delete_signup',
                        esc_html__('You do not have permission to delete this sign-up.', 'sign-up-sheets')
                    );
                }

                $signup = new SignupModel($signupPost);
                $result = $signup->delete();
                if (is_wp_error($result)) {
                    return $result;
                }
            }
        }

        return true;
    }

    /**
     * Get Tasks
     *
     * @return TaskModel[]
     */
    public function getTasks()
    {
        if (!$this->isValid()) {
            return array();
        }
        $taskCollection = new TaskCollectionModel();
        return $taskCollection->getBySheet($this);
    }

    /**
     * Copy a sheet and all tasks to a new draft sheet for editing
     *
     * @return int|WP_Error new sheet id
     */
    public function copy()
    {
        $postsAdded = array();
        $sheetArray = $this->objectToArray($this->getData());
        $this->cleanBeforeCopy($sheetArray);
        $sheetArray['post_title'] .= esc_html__(' (Copy)', 'sign-up-sheets');
        $sheetArray['post_status'] = 'draft';

        // Copy sheet
        $newSheetId = wp_insert_post($sheetArray, true);
        if (is_wp_error($newSheetId)) {
            return $newSheetId;
        }
        $postsAdded[] = $newSheetId;

        // Copy sheet meta
        $this->copyPostMeta($this->ID, $newSheetId);

        // Copy tasks
        $tasks = $this->getTasks();
        foreach ($tasks as $task) {
            $origTaskId = $task->ID;
            $taskPostArray = $this->objectToArray($task->getData());
            $this->cleanBeforeCopy($taskPostArray);
            $taskPostArray['post_parent'] = $newSheetId;
            $taskPostArray['post_name'] = TaskBase::generateSlug();
            $newTaskId = wp_insert_post($taskPostArray, true);
            if (is_wp_error($newTaskId)) {
                foreach ($postsAdded as $postId) {
                    wp_delete_post($postId, true);
                }
                return $newTaskId;
            }
            $postsAdded[] = $newTaskId;

            // Copy tasks meta
            $this->copyPostMeta($origTaskId, $newTaskId);
        }
        reset($tasks);

        /**
         * Action when copy sheet is successful
         *
         * @param int       $newSheetId
         * @param SheetBase $originalSheet
         *
         * @since 2.2
         */
        do_action('fdsus_copy_sheet', $newSheetId, $this);

        return $newSheetId;
    }

    /**
     * Copy post custom meta from one post to another, skipping keys tied to the original post
     *
     * @param int $origPostId Origin post ID
     * @param int $destPostId Destination post ID
     */
    private function copyPostMeta($origPostId, $destPostId)
    {
        $excludedKeys = array(
            Id::PREFIX . '_id_v2_0', // legacy migration ID, must stay unique to the migrated post
            'fdsus_last_autoclear',
            '_edit_lock',
            '_edit_last',
            '_wp_old_slug',
            '_wp_old_date',
        );

        /**
         * Filter meta keys that are not copied when a sheet (and its tasks) is copied
         *
         * @param string[] $excludedKeys
         * @param int      $origPostId
         * @param int      $destPostId
         *
         * @return string[]
         * @since 2.4.1
         */
        $excludedKeys = (array)apply_filters('fdsus_copy_sheet_excluded_meta_keys', $excludedKeys, $origPostId, $destPostId);

        // Without a key, get_post_meta() returns the values as stored
        $metaFields = array_filter((array)get_post_meta($origPostId), function ($key) use ($excludedKeys) {
            return !in_array($key, $excludedKeys, true);
        }, ARRAY_FILTER_USE_KEY);

        // Replace anything hooks already added to the new post. All deletes run first because
        // the database matches keys case-insensitively.
        foreach (array_keys($metaFields) as $key) {
            delete_post_meta($destPostId, wp_slash($key));
        }

        global $wpdb;
        foreach ($metaFields as $key => $values) {
            foreach ($values as $value) {
                $data = Utils::safeMaybeUnserialize($value);
                $isUnreadable = $data === false && $value !== serialize(false) && is_serialized($value);
                if ($isUnreadable || $this->containsObject($data)) {
                    // The meta functions can't write these faithfully, so copy the stored string
                    $wpdb->insert($wpdb->postmeta, array('post_id' => $destPostId, 'meta_key' => $key, 'meta_value' => $value));
                    wp_cache_delete($destPostId, 'post_meta');
                    continue;
                }
                // The meta functions expect slashed input
                add_post_meta($destPostId, wp_slash($key), wp_slash($data));
            }
        }
    }

    /**
     * Whether a value is, or has nested within it, an object
     *
     * @param mixed $data
     *
     * @return bool
     */
    private function containsObject($data)
    {
        if (!is_array($data)) {
            return is_object($data);
        }
        foreach ($data as $item) {
            if ($this->containsObject($item)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clean object of post specific fields before copying it
     *
     * @param object|array $obj
     */
    private function cleanBeforeCopy(&$obj)
    {
        if (is_object($obj)) {
            unset($obj->ID);
            unset($obj->guid);
            unset($obj->post_author);
            unset($obj->post_date);
            unset($obj->post_date_gmt);
            unset($obj->post_modified);
            unset($obj->post_modified_gmt);
        } elseif (is_array($obj)) {
            unset($obj['ID']);
            unset($obj['guid']);
            unset($obj['post_author']);
            unset($obj['post_date']);
            unset($obj['post_date_gmt']);
            unset($obj['post_modified']);
            unset($obj['post_modified_gmt']);
        }
    }

    /**
     * Get WP_Post
     *
     * @return array|bool|int|WP_Post|null
     */
    public function getData()
    {
        return $this->wpPost;
    }

    /**
     * Is sheet data valid?
     *
     * @return bool
     */
    public function isValid()
    {
        return is_object($this->wpPost) && $this->wpPost instanceof WP_Post && !empty($this->ID);
    }

    /**
     * Is sheet expired?
     *
     * @return bool
     */
    public function isExpired()
    {
        return $this->dlssus_date && strtotime($this->dlssus_date . ' 23:59:59') < current_time('timestamp');
    }

    /**
     * Is closed for new signups?
     *
     * @return bool
     */
    public function isClosedForSignups()
    {
        return $this->isExpired();
    }

    /**
     * Is sheet visible on frontend
     */
    public function isVisibleOnFrontend()
    {
        $frontendStatuses = array('publish');
        $sheetCaps = new Capabilities(self::POST_TYPE);
        if (current_user_can($sheetCaps->get('read_private_posts'))) {
            $frontendStatuses[] = 'private';
        }
        return in_array($this->post_status, $frontendStatuses);
    }

    /**
     * Is sheet visible on the frontend and not password-protected
     *
     * @return bool
     */
    public function isPubliclyAccessible()
    {
        return $this->isValid() && $this->isVisibleOnFrontend() && !post_password_required($this->ID);
    }

    /**
     * Should the email be displayed on the sheet?
     *
     * @return bool
     */
    public function showEmail()
    {
        return (!empty($this->dlssus_hide_email)
            && $this->dlssus_hide_email !== 'true')
        || (empty($this->dlssus_hide_email)
            && get_option('dls_sus_hide_email') !== 'true');
    }

    /**
     * Should the phone be displayed on the sheet?
     *
     * @return bool
     */
    public function showPhone()
    {
        return (!empty($this->dlssus_hide_phone)
            && $this->dlssus_hide_phone !== 'true')
        || (empty($this->dlssus_hide_phone)
            && get_option('dls_sus_hide_phone') !== 'true');
    }

    /**
     * Should the address be displayed on the sheet?
     *
     * @return bool
     */
    public function showAddress()
    {
        return (!empty($this->dlssus_hide_address)
            && $this->dlssus_hide_address !== 'true')
        || (empty($this->dlssus_hide_address)
            && get_option('dls_sus_hide_address') !== 'true');
    }

    /**
     * Get number of total spots on a specific sheet
     *
     * @return int
     *
     * @todo fix inner join on header which requires "dlssus_task_row_type" to be set, but it shouldn't be required
     */
    public function getTotalSpots()
    {
        if ($this->totalSpots !== null) {
            return $this->totalSpots;
        }

        $sql = $this->wpdb->prepare(
            "
            SELECT
                SUM(m.meta_value) AS total
            FROM {$this->wpdb->posts} p
            LEFT OUTER JOIN {$this->wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'dlssus_qty'
            INNER JOIN {$this->wpdb->postmeta} header ON header.post_id = p.ID AND header.meta_key = 'dlssus_task_row_type' AND header.meta_value <> 'header'
            WHERE p.post_parent = %d
                AND p.post_type = 'dlssus_task'
                AND p.post_status = 'publish'",
            $this->ID
        );

        $results = $this->wpdb->get_results($sql);

        $this->totalSpots = (int)$results[0]->total;

        return $this->totalSpots;
    }

    /**
     * Get number of signups on a specific sheet
     *
     * @return int
     */
    public function getSignupCount()
    {
        if ($this->signupCount !== null) {
            return $this->signupCount;
        }

        $results = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "
                    SELECT COUNT(*) AS count FROM {$this->wpdb->posts} t
                    RIGHT OUTER JOIN {$this->wpdb->posts} s ON t.ID = s.post_parent AND s.post_type = 'dlssus_signup'
                    WHERE t.post_type = %s
                        AND t.post_parent = %d
                ",
                TaskModel::POST_TYPE,
                $this->ID
            )
        );

        $this->signupCount = (int)$results[0]->count;

        return $this->signupCount;
    }

    /**
     * Get open spots
     *
     * @return int
     */
    public function getOpenSpots()
    {
        return $this->getTotalSpots() - $this->getSignupCount();
    }

    /**
     * Should the phone be required on the sheet?
     *
     * @return bool
     */
    public function isPhoneRequired()
    {
        if (!$this->showPhone()) {
            return false;
        }
        return (isset($this->dlssus_optional_phone) && $this->dlssus_optional_phone === 'false')
            || (empty($this->dlssus_optional_phone) && get_option('dls_sus_optional_phone') !== 'true');
    }

    /**
     * Should the address be required on the sheet?
     *
     * @return bool
     */
    public function isAddressRequired()
    {
        if (!$this->showAddress()) {
            return false;
        }
        return (isset($this->dlssus_optional_address) && $this->dlssus_optional_address === 'false')
            || (empty($this->dlssus_optional_address) && get_option('dls_sus_optional_address') !== 'true');
    }

    /**
     * Should the email be displayed on the sheet?
     *
     * @return bool
     */
    public function isEmailRequired()
    {
        if (!$this->showEmail()) {
            return false;
        }
        return (isset($this->fdsus_optional_email) && $this->fdsus_optional_email === 'false')
            || (empty($this->fdsus_optional_email) && get_option('fdsus_optional_email') !== 'true');
    }

    /**
     * Magic getter
     *
     * @param string $name
     *
     * @return null
     */
    public function __get($name)
    {
        // Always resolve plugin/meta fields directly from meta so preview overrides apply due to get_post_custom(),
        //   which calls get_post_meta with an empty meta_key bypassing the preview override
        if (is_preview()) {
            if (strpos($name, 'dlssus_') === 0 || strpos($name, 'fdsus_') === 0) {
                // Read all values to preserve multi-value fields
                $values = get_post_meta($this->ID, $name);
                if (empty($values)) {
                    return null;
                }
                if (count($values) > 1) {
                    return array_map(array('FDSUS\\Utils', 'safeMaybeUnserialize'), $values);
                }
                $single = Utils::safeMaybeUnserialize(current($values));
                // Coerce to boolean only for specific non-privacy meta
                if (in_array($name, array('dlssus_use_task_dates'), true)) {
                    if ($single === 'true' || $single === '1') {
                        return true;
                    }
                    if ($single === 'false' || $single === '0') {
                        return false;
                    }
                }
                // Pro-only guard for features that depend on Pro
                if ($name === 'dlssus_use_task_dates' && !Id::isPro()) {
                    return false;
                }
                return $single;
            }
        }

        if (is_object($this->wpPost) && property_exists($this->wpPost, $name)) {
            // Clean Int
            if (in_array($name, array('ID', 'post_parent'))) {
                return (int)$this->wpPost->$name;
            }

            // Clean true/false
            if (in_array($name, array('dlssus_use_task_dates'))) {
                if (!Id::isPro()) {
                    return false;
                }
                $raw = $this->wpPost->$name;
                return $raw === 'true' || $raw === '1' || $raw === 1 || $raw === true || $raw === 'on' || $raw === 'yes';
            }
            return $this->wpPost->$name;
        }
        return null;
    }

    /**
     * Magic isset (required for empty to work)
     *
     * @param $name
     *
     * @return bool
     */
    public function __isset($name)
    {
        if (!is_object($this->wpPost) || !property_exists($this->wpPost, $name)) {
            return false;
        }

        return !is_null($this->wpPost->$name);
    }

    /**
     * Is full-compact mode?
     * Note: keep this method in Free version for task table logic
     *
     * @return bool
     */
    public function isFullCompact()
    {
        return false;
    }
}
