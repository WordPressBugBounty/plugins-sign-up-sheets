<?php

/**
 * Task Collection
 */

namespace FDSUS\Model;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Lib\Dls\MetaBoxes\MetaBoxes;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Task as TaskModel;
use WP_Post;
use WP_Query;

class TaskCollection extends Base
{
    /** @var TaskModel[] */
    public $posts = array();

    /** @var SheetModel */
    public $sheet;

    /**
     * Constructor
     */
    public function __construct()
    {
        parent::__construct();

        return $this;
    }

    /**
     * Get by sheet id
     *
     * @param SheetModel $sheet
     * @param array      $args for get_posts()
     *
     * @return TaskModel[]
     */
    public function getBySheet($sheet, $args = array())
    {
        $this->sheet = $sheet;

        $defaults = array(
            'posts_per_page'   => -1,
            'post_type'        => TaskModel::POST_TYPE,
            'post_parent'      => $sheet->ID,
            'post_status'      => 'publish',
            'suppress_filters' => true,
        );
        $args = wp_parse_args($args, $defaults);
        $this->init($args);
        $this->applyPreviewTasksOverlay($sheet);

        return $this->posts;
    }

    /**
     * Get posts and convert to custom object
     *
     * @param array $args for get_posts()
     *
     * @return array|void
     */
    private function init($args)
    {
        $query = new WP_Query();
        $this->posts = $query->query($args);
        $this->convertToCustomObjects();
        usort($this->posts, array(&$this, 'orderTaskBySort'));
    }

    /**
     * During preview, overlay unsaved repeater rows onto the in-memory Task list
     * without writing to the database. Existing tasks are updated; new rows
     * are represented by lightweight virtual task objects.
     *
     * @param SheetModel $sheet
     * @return void
     */
    private function applyPreviewTasksOverlay($sheet)
    {
        if (!is_preview()) {
            return;
        }

        $previewRows = MetaBoxes::getPreviewValue($sheet->ID, Id::PREFIX . '_tasks', null);
        if (!is_array($previewRows)) {
            return;
        }

        // Map existing tasks by ID for quick lookup
        $idToTask = array();
        foreach ($this->posts as $t) {
            if ($t instanceof TaskModel) {
                $idToTask[(string)$t->ID] = $t;
            }
        }

        $virtual = array();
        $sortIndex = 0;
        foreach ($previewRows as $row) {
            $title = isset($row['title']) ? trim($row['title']) : '';
            $qty = isset($row['qty']) && (string)$row['qty'] !== '' ? (int)$row['qty'] : 1;
            $taskRowType = isset($row['task_row_type']) ? $row['task_row_type'] : '';
            $id = isset($row['id']) ? (string)$row['id'] : '';
            // Normalize date to Ymd to match saved meta format
            $taskDate = null;
            if (!empty($row['date'])) {
                $ts = strtotime($row['date']);
                if ($ts !== false) {
                    $taskDate = date('Ymd', $ts);
                }
            }

            // Skip rows that are effectively empty/template rows (no title and no id)
            if ($id === '' && $title === '') {
                continue;
            }

            if ($id !== '' && isset($idToTask[$id])) {
                // Update existing task model in-memory for preview
                $task = $idToTask[$id];
                $task->post_title = $title;
                $task->dlssus_qty = $qty;
                $task->dlssus_task_row_type = $taskRowType;
                if (property_exists($task, 'dlssus_sort')) {
                    $task->dlssus_sort = $sortIndex;
                }
                if ($taskDate !== null) {
                    $task->dlssus_date = $taskDate;
                }
                $virtual[] = $task;
            } else {
                // New or header-only row: create a lightweight virtual object
                $virtual[] = new class ($sheet->ID, $title, $qty, $taskRowType, $sortIndex, $taskDate) {
                    public $ID = 0;
                    public $post_title;
                    public $post_parent;
                    public $dlssus_qty;
                    public $dlssus_task_row_type;
                    public $dlssus_sort = 0;
                    public $dlssus_date = null;
                    public function __construct($sheetId, $title, $qty, $rowType, $sort, $date)
                    {
                        $this->post_parent = (int)$sheetId;
                        $this->post_title = (string)$title;
                        $this->dlssus_qty = (int)$qty;
                        $this->dlssus_task_row_type = (string)$rowType;
                        $this->dlssus_sort = (int)$sort;
                        $this->dlssus_date = $date;
                    }
                    public function getSignups()
                    {
                        return array();
                    }
                    public function getFilledSpotCount()
                    {
                        return 0;
                    }
                    public function getOpenSpotCount()
                    {
                        return max(0, (int)$this->dlssus_qty);
                    }
                    public function isExpired()
                    {
                        return false;
                    }
                    public function getSignupLink($linkText = '')
                    {
                        return '#';
                    }
                };
            }
            $sortIndex++;
        }

        if (!empty($virtual)) {
            $this->posts = $virtual;
        }
    }

    /**
     * Order an array of tasks by the "sort" field
     * Works as part of usort()
     * Ex: usort( $tasks, array( &$this, '_order_task_by_sort') );
     *
     * @param $a
     * @param $b
     *
     * @return int
     */
    private function orderTaskBySort($a, $b)
    {
        return (int)$a->dlssus_sort - (int)$b->dlssus_sort;
    }

    /**
     * Convert standard WP_Post to custom objects
     */
    public function convertToCustomObjects()
    {
        /**
         * @var int     $key
         * @var WP_Post $post
         */
        foreach ($this->posts as $key => $post) {
            $this->posts[$key] = new TaskModel($post, $this->sheet);
        }
    }
}
