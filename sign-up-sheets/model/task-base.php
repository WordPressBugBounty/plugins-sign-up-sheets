<?php

/**
 * Task Base Model
 */

declare(strict_types=1);

namespace FDSUS\Model;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Lib\Exception;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Signup as SignupModel;
use FDSUS\Model\SignupCollection as SignupCollection;
use FDSUS\Utils;
use WP_Error;
use WP_Post;

/**
 * Class Task
 *
 * @property int $ID
 * @property string $post_title
 * @property int $post_parent
 * @property string $dlssus_date use getDate() on Pro to account for getting task or sheet date
 * @property int $dlssus_qty
 * @property string $dlssus_task_row_type
 * @property bool $dlssus_is_active
 */
class TaskBase extends Base
{
    /** @var WP_Post */
    protected $wpPost;

    /** @var SheetModel */
    protected $sheet;

    /** @var string  */
    protected static $defaultBaseSlug = 'task';

    /** @var string  */
    public const POST_TYPE = 'dlssus_task';

    /** @var SignupModel[] */
    protected $signups;

    /**
     * Constructor
     *
     * @param int|WP_Post     $taskId id or post object
     * @param null|SheetModel $sheet
     */
    public function __construct($taskId = 0, $sheet = null)
    {
        if (!empty($sheet) && $sheet instanceof SheetModel) {
            $this->sheet = $sheet;
        }

        if (!empty($taskId)) {
            $this->init($taskId);
        }

        parent::__construct();
    }

    /**
     * Init
     *
     * @param int|WP_Post $taskId id or post object
     */
    protected function init($taskId)
    {
        $this->wpPost = $this->get($taskId);
    }

    /**
     * Get Base Slug
     *
     * @return string
     */
    public static function getBaseSlug()
    {
        return self::$defaultBaseSlug;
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
        return $singular ? __('Task', 'sign-up-sheets') : __('Tasks', 'sign-up-sheets');
    }

    /**
     * Generate a unique post slug for a new task
     *
     * Task slugs are never used in URLs. A unique one stops WordPress from querying "-2", "-3", etc.
     * against every earlier task with the same title.
     *
     * @return string
     */
    public static function generateSlug(): string
    {
        return 'task-' . wp_generate_uuid4();
    }

    /**
     * Get single task
     *
     * @param int|WP_Post $id task id or object
     *
     * @return array|false|WP_Post|null task
     */
    public function get($id)
    {
        $post = get_post($id);
        if (!is_a($post, 'WP_Post') || get_post_type($post->ID) != self::POST_TYPE) {
            return false;
        }
        $this->setFields($post);

        return $post;
    }

    /**
     * Add a new task
     *
     * @param array $fields array of fields and values to insert
     * @param int   $sheetId
     *
     * @return int|WP_Error post_id of new task
     * @throws Exception
     */
    public function add($fields, $sheetId)
    {
        $cleanFields = $this->cleanArray($fields);
        $cleanFields['title'] = wp_kses_post((string)($cleanFields['title'] ?? ''));
        $cleanFields['sheet_id'] = $sheetId;
        if (empty($cleanFields['qty']) || $cleanFields['qty'] < 2) {
            $cleanFields['qty'] = 1;
        }
        if (isset($cleanFields['date'])) {
            if ($cleanFields['date'] == '') {
                $cleanFields['date'] = null;
            }
            if (!empty($cleanFields['date'])) {
                $timestamp = is_string($cleanFields['date']) ? strtotime($cleanFields['date']) : false;
                $cleanFields['date'] = $timestamp !== false ? date('Ymd', $timestamp) : null;
            }
        } else {
            $cleanFields['date'] = null;
        }

        $my_post = array(
            'post_title'  => $cleanFields['title'],
            'post_name'   => self::generateSlug(),
            'post_type'   => self::POST_TYPE,
            'post_status' => 'publish',
            'post_parent' => $sheetId,
        );
        $taskId = wp_insert_post($my_post, true);
        if (is_wp_error($taskId)) {
            return new WP_Error(
                'add_task_err',
                sprintf(
                    /* translators: %s is replaced with the task title */
                    esc_html__('Error adding the task "%s"', 'sign-up-sheets'),
                    $cleanFields['title']
                )
                . (Settings::isDetailedErrors() ? '.. ' . print_r($taskId->get_error_message(), true) : '')
            );
        }

        // Set non-custom meta fields
        $meta = array(
            'dlssus_qty'           => $cleanFields['qty'],
            'dlssus_date'          => $cleanFields['date'],
            'dlssus_sort'          => $cleanFields['sort'],
            'dlssus_task_row_type' => isset($cleanFields['task_row_type']) ? $cleanFields['task_row_type'] : null,
        );

        if (!empty($cleanFields['id_v2_0'])) {
            $meta[Id::PREFIX . '_id_v2_0'] = $cleanFields['id_v2_0'];
        }

        /**
         * Filter allowed meta fields before task save
         *
         * @param array $meta
         * @param array $cleanFields
         * @param int   $sheetId
         *
         * @return array
         * @since 2.2
         */
        $meta = apply_filters('fdsus_meta_before_add_task', $meta, $cleanFields, $sheetId);

        // Add meta fields
        $i = 0;
        foreach ($meta as $k => $v) {
            if (update_post_meta($taskId, $k, $v) === false) {
                return new WP_Error('add_task_additional_err', esc_html__('Error adding additional fields to task.', 'sign-up-sheets'));
            }
            $i++;
        }

        return $taskId;
    }

    /**
     * Update a task
     *
     * @param    array $fields array of fields and values to update
     *
     * @return   mixed|WP_Error number of rows update or false if fails
     */
    public function update($fields)
    {
        if (get_post_type($this->ID) !== self::POST_TYPE) {
            return new WP_Error('invalid_task', esc_html__('Invalid task.', 'sign-up-sheets'));
        }

        // Clean Data
        $cleanFields = $this->cleanArray($fields);
        $cleanFields['title'] = wp_kses_post((string)($cleanFields['title'] ?? ''));
        if (isset($cleanFields['date'])) {
            if ($cleanFields['date'] == '') {
                $cleanFields['date'] = null;
            }
            if (!empty($cleanFields['date'])) {
                $timestamp = is_string($cleanFields['date']) ? strtotime($cleanFields['date']) : false;
                $cleanFields['date'] = $timestamp !== false ? date('Ymd', $timestamp) : '';
            }
        } else {
            $cleanFields['date'] = '';
        }

        if (empty($cleanFields['qty']) || $cleanFields['qty'] < 2) {
            $cleanFields['qty'] = 1;
        }

        // Error Handling
        $signup_count = count($this->getSignups());
        if ($signup_count > $cleanFields['qty']) {
            return new WP_Error('spots_less_than_signups', 'Could not update the number of people needed on task "' . $cleanFields['title'] . '" to be "' . $cleanFields['qty'] . '" because the number of signups is already "' . $signup_count . '".  You will need to clear spots before adjusting this number.');
        }

        // Allowed non-custom meta fields
        $meta['qty'] = $cleanFields['qty'];
        $meta['date'] = $cleanFields['date'];
        $meta['sort'] = $cleanFields['sort'];

        /**
         * Filter allowed meta fields before task save
         *
         * @param array    $meta
         * @param array    $cleanFields
         * @param int|null $sheetId
         *
         * @return array
         * @since 2.2
         */
        $meta = apply_filters('fdsus_meta_before_update_task', $meta, $cleanFields, $this->post_parent);

        // Re-saving an unchanged task would still run every save_post hook, once per task on each sheet save
        $task_id = $this->ID;
        if ($this->hasChanges($cleanFields['title'], $meta)) {
            $myPost = array(
                'ID' => $this->ID,
                'post_title' => $cleanFields['title'],
            );
            $task_id = wp_update_post($myPost, true);
            if (is_wp_error($task_id)) {
                return new WP_Error(
                    'update_task_err',
                    sprintf(
                        /* translators: %s is replaced with the task title */
                        esc_html__('Error updating the task "%s"', 'sign-up-sheets'),
                        $cleanFields['title']
                    ) . (Settings::isDetailedErrors() ? '.. ' . print_r($task_id->get_error_message(), true) : '')
                );
            }
        }

        foreach ($meta as $k => $v) {
            // Stored meta reads back as a string, so an int would be rewritten even when unchanged
            update_post_meta($this->ID, Id::PREFIX . '_' . $k, is_int($v) ? (string)$v : $v);
        }

        return $task_id;
    }

    /**
     * Do the submitted values differ from the stored task?
     *
     * Sort order is ignored so that moving one row does not re-save every task after it.
     *
     * @param string               $title Slashed title
     * @param array<string, mixed> $meta  Slashed meta values keyed without the prefix
     *
     * @return bool
     */
    private function hasChanges(string $title, array $meta): bool
    {
        $newTitle = wp_unslash((string)sanitize_post_field('post_title', $title, $this->ID, 'db'));
        if ($newTitle !== get_post_field('post_title', $this->ID, 'raw')) {
            return true;
        }

        unset($meta['sort']);
        foreach ($meta as $k => $v) {
            $old = get_post_meta($this->ID, Id::PREFIX . '_' . $k, true);
            $new = wp_unslash($v);
            if (is_array($new) || is_array($old) ? $new !== $old : (string)$new !== (string)$old) {
                return true;
            }
        }

        return false;
    }

    /**
     * Delete
     *
     * @param int $id optional task ID if not already initialized
     *
     * @return array|WP_Error
     */
    public function delete($id = 0)
    {
        if (empty($id)) {
            $id = $this->ID;
        }
        if (get_post_type($id) !== self::POST_TYPE) {
            return new WP_Error('invalid_task', esc_html__('Invalid task.', 'sign-up-sheets'));
        }
        $result = wp_delete_post($id, true);
        if ($result === false) {
            return new WP_Error('task_delete_err', esc_html__('Error deleting task.', 'sign-up-sheets'));
        }

        return $result;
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
        unset($metaFields[Id::PREFIX . '_tasks']);

        // Set sort if not already
        if (!isset($post->dlssus_sort)) {
            $post->dlssus_sort = 0;
        }

        // Set date
        if (!isset($post->dlssus_date)) {
            $post->dlssus_date = null;
        }

        // Set is_active
        $post->dlssus_is_active = false;
        $parentSheet = $this->getSheet($post->post_parent);
        $sheetUsesTaskDates = false;
        $sheetDate = '';
        if ($parentSheet->isValid()) {
            $sheetUsesTaskDates = ((string)$parentSheet->dlssus_use_task_dates === 'true');
            $sheetDate = !empty($parentSheet->dlssus_date) ? (string)$parentSheet->dlssus_date : '';
        }

        $nowTs = current_time('timestamp');
        $tenDays = 864000; // 10 days buffer

        // Task-level date logic: active if no task date set, or date is within next 10 days
        $isActivePerTaskDate = false;
        if (empty($post->dlssus_date)) {
            $isActivePerTaskDate = true;
        } elseif (is_string($post->dlssus_date)) {
            $taskTs = strtotime($post->dlssus_date);
            if ($taskTs !== false) {
                $isActivePerTaskDate = ($taskTs + $tenDays) > $nowTs;
            }
        }

        // Sheet-level date logic (only when sheet does not use task dates)
        $isActivePerSheetDate = false;
        if (!$sheetUsesTaskDates) {
            if ($sheetDate !== '') {
                $sheetTs = strtotime($sheetDate);
                if ($sheetTs !== false) {
                    $isActivePerSheetDate = ($sheetTs + $tenDays) > $nowTs;
                }
            } else {
                // No sheet date means treat as active under this branch
                $isActivePerSheetDate = true;
            }
        }

        if ($post->post_status === 'publish' && ($isActivePerTaskDate || $isActivePerSheetDate)) {
            $post->dlssus_is_active = true;
        }

        // Meta fields
        foreach ($metaFields as $key => $value) {
            if (strpos($key, Id::PREFIX . '_') === 0) {
                // dlssus_date is always single-value; never let duplicate/corrupted
                // postmeta rows (e.g. leftover legacy migration data) collapse it
                // into an array, since every consumer expects a scalar date string.
                if ($key === Id::PREFIX . '_date') {
                    $single = is_array($value) ? reset($value) : $value;
                    $post->{$key} = Utils::safeMaybeUnserialize($single);
                    continue;
                }

                // For multi-value meta (e.g., checkboxes saved as repeated rows), return an array of values
                if (is_array($value) && count($value) > 1) {
                    $post->{$key} = array_map(array('FDSUS\\Utils', 'safeMaybeUnserialize'), $value);
                } else {
                    $single = is_array($value) ? current($value) : $value;
                    $post->{$key} = Utils::safeMaybeUnserialize($single);
                }
            }
        }
    }

    /**
     * Get sign-ups
     *
     * @return SignupModel[]
     */
    public function getSignups()
    {
        if (!empty($this->signups) && is_array($this->signups)) {
            return $this->signups;
        }

        if (!$this->isValid()) {
            return array();
        }

        $signupCollection = new SignupCollection();
        $this->signups = $signupCollection->getByTask($this);

        return $this->signups;
    }

    /**
     * Get filled spot count
     *
     * @return int
     */
    public function getFilledSpotCount()
    {
        $this->getSignups();
        return count($this->signups);
    }

    /**
     * Get open spot count
     *
     * @return int
     */
    public function getOpenSpotCount()
    {
        $this->getSignups();
        return $this->dlssus_qty - $this->getFilledSpotCount();
    }

    /**
     * Check if an email is already listed on a signup for a task
     *
     * @param string $email
     *
     * @return bool|WP_Error
     */
    public function isEmailOnTask($email)
    {
        $signups = $this->getSignups();
        if (empty($signups)) {
            $signups = array();
        }

        if (empty($signups) || !is_array($signups)) {
            return false;
        }

        foreach ($signups as $signup) {
            if (empty($signup->dlssus_email)) {
                continue;
            }
            if ($signup->dlssus_email === $email) {
                return true;
            }
        }
        reset($signups);

        return false;
    }

    /**
     * Get Sheet
     *
     * @param int $sheetId
     *
     * @return SheetModel
     */
    public function getSheet($sheetId = 0)
    {
        if ($this->sheet instanceof SheetModel) {
            if (!empty($sheetId) && $sheetId !== $this->sheet->ID) {
                $this->sheet = new SheetModel($sheetId);
            }
        } elseif (!empty($sheetId)) {
            $this->sheet = new SheetModel($sheetId);
        } else {
            $this->sheet = new SheetModel($this->post_parent);
        }

        return $this->sheet;
    }

    /**
     * Get date of task
     *
     * @return string
     */
    public function getDate()
    {
        $sheet = $this->getSheet();
        return $sheet->dlssus_date;
    }

    /**
     * Get data
     *
     * @return mixed
     */
    public function getData()
    {
        return $this->wpPost;
    }

    /**
     * Is valid?
     *
     * @return bool
     */
    public function isValid()
    {
        return is_object($this->wpPost) && !empty($this->ID);
    }

    /**
     * Is expired?
     *
     * @return bool
     */
    public function isExpired()
    {
        $sheet = $this->getSheet();

        return $sheet->dlssus_use_task_dates && $this->dlssus_date
            && strtotime($this->dlssus_date . ' 23:59:59') < current_time('timestamp');
    }

    /**
     * Is closed for new signups?
     * Checks if task is closed based on close-before-date setting from parent sheet
     *
     * @return bool
     */
    public function isClosedForSignups()
    {
        return $this->isExpired();
    }

    /**
     * Get Sign-up Link
     *
     * @param string $linkText override the default link text
     *
     * @return string
     */
    public function getSignupLink($linkText = '')
    {
        if (empty($linkText)) {
            $linkText = esc_html__('Sign up &raquo;', 'sign-up-sheets');
        }

        // Build the full URL first and escape last so no later call can re-decode it
        $rawUrl = add_query_arg(
            array('task_id' => $this->ID),
            (string)fdsus_request_url(array('action', 'status', 'tasks', 'signups', 'remove_spot_task_id', '_susnonce'))
        ) . Settings::maybeGetSignUpLinkHash($this->post_parent);

        return sprintf(
            '<a href="%s" class="fdsus-signup-cta">%s</a>',
            fdsus_esc_url($rawUrl),
            $linkText
        );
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
        if (is_object($this->wpPost) && property_exists($this->wpPost, $name)) {
            // Clean Int
            if (in_array($name, array('ID', 'post_parent', 'dlssus_qty'))) {
                return (int)$this->wpPost->$name;
            }

            return $this->wpPost->$name;
        }

        return null;
    }

    /**
     * Magic setter
     *
     * @param string $name
     * @param string $value
     *
     * @return bool
     */
    public function __set($name, $value)
    {
        if (is_object($this->wpPost) && property_exists($this->wpPost, $name)) {
            $this->wpPost->$name = $value;
            return true;
        }

        return false;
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
        return isset($this->wpPost->$name);
    }
}
