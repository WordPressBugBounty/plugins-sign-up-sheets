<?php

/**
 * The default template for displaying content
 *
 * Used for both single and index/archive/search.
 *
 * This template can be overridden by copying it to yourtheme/content-dlssus_task.php.
 *
 * @package     FetchDesigns
 * @subpackage  Sign_Up_Sheets
 * @see         https://www.fetchdesigns.com/sign-up-sheets-pro-overriding-templates-in-your-theme/
 * @since       2.1 (plugin version)
 * @version     1.1.1 (template file version)
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
?>

<?php
$currentSheetId = get_the_ID();
$taskIds = array_filter(
    array_map('intval', (array) $_GET['task_id']),
    function ($taskId) use ($currentSheetId) {
        $task = new \FDSUS\Model\Task($taskId);
        return $task->isValid() && (int) $task->post_parent === (int) $currentSheetId;
    }
);

if (empty($taskIds)) {
    echo '<p>' . esc_html__('No Sign-up Form Found.', 'sign-up-sheets') . '</p>';
} else {
    echo do_shortcode('[sign_up_form task_ids=' . implode(',', $taskIds) . ']');
}
