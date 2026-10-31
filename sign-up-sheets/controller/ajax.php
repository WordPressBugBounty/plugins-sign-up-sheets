<?php

/**
 * AJAX Class
 */

namespace FDSUS\Controller;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Controller\Migrate as Migrate;
use FDSUS\Id;
use FDSUS\Model\Data;

class Ajax
{
    public $data;

    public function __construct()
    {
        $this->data = new Data();

        if (!FDSUS_DISABLE_MIGRATE_2_0_to_2_1) {
            add_action('wp_ajax_' . Id::PREFIX . '_migrate_status', array(&$this, 'getMigrateStatus'));
        }
    }

    /**
     * Get migrate status
     */
    public function getMigrateStatus()
    {
        check_ajax_referer('fdsus-migrate-status', '_fdsus-migrate-nonce');
        if (!current_user_can('manage_options')) {
            wp_die(-1);
        }

        $out = array(
            'output' => null,
            'status' => null,
            'percent_complete' => 0,
        );

        // Set progress bar
        global $_wp_admin_css_colors;
        $admin_color = get_user_option('admin_color');
        $colors = isset($_wp_admin_css_colors[$admin_color]) ? $_wp_admin_css_colors[$admin_color]->colors : array();
        // Custom schemes may register fewer than four colors
        $barColor = esc_attr(isset($colors[3]) ? $colors[3] : '#72aee6');
        $progressBar = '
            <div style="border: 1px solid ' . $barColor . '; margin-top: .6em;">
                <div style="background: ' . $barColor . '; width: %1$s; text-align: center;">
                    <span style="line-height: 2em;">%1$s</span>
                </div>
            </div>
        ';

        $migrate = new Migrate();
        $status = $migrate->getStatus();
        $out['status'] = $status['state'];
        $restartButton = sprintf(
            ' <a href="%s" class="button">%s</a>',
            esc_url(wp_nonce_url(
                add_query_arg('migrate', 'rerun-2.1', $this->data->getSettingsUrl()),
                'fdsus-migrate-rerun',
                '_fdsus-migrate-nonce'
            )),
            esc_html__('Restart Upgrade', 'sign-up-sheets')
        );
        if ($status['state'] == 'complete') {
            // Complete
            $out['output'] = 'Sign-up sheets database upgrade is complete. &#x2713;' . sprintf($progressBar, '100%');
        } elseif (in_array($status['state'], array('running', 'rerun'))) {
            // Set percent
            $completed = $status['sheets_completed'] + $status['tasks_completed'] + $status['signups_completed'];
            $count = $this->data->getV20ItemCount();
            $total = $count->sheets + $count->tasks + $count->signups + (isset($count->categories) ? $count->categories : 0);
            $out['percent_complete'] = (int) ($completed / $total * 100);

            // Check last updated
            $now = current_time('timestamp', 1);
            $last = $status['last_updated'];
            // If changed within the last 2 minutes
            if (empty($last) || $now - $last < 60 * 2) {
                // Running
                $out['output'] = 'Sign-up sheets database upgrade is processing.' . sprintf($progressBar, $out['percent_complete'] . '%');
            } else {
                // Frozen
                $out['output'] = 'Sign-up sheets database upgrade may have stalled. (' . $out['percent_complete'] . '% complete) ' . $restartButton;
            }
        } else {
            // Weird status
            $out['output'] = 'Sign-up sheets database upgrade may not have completed properly. ' . $restartButton;
        }

        // WP 3.5+
        if (function_exists('wp_send_json')) {
            wp_send_json($out);
        }

        // WP < 3.5
        $this->_wp_send_json($out);
    }

    /**
     * Send a JSON response back to an Ajax request.
     * (variation from WP core - added to support earlier version)
     *
     * @param mixed $response Variable (usually an array or object) to encode as JSON, then print and die.
     */
    private function _wp_send_json($response)
    {
        @header('Content-Type: application/json;');
        echo json_encode($response);
        die;
    }
}
