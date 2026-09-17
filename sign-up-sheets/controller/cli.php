<?php

/**
 * WP-CLI commands for Sign-up Sheets
 */

declare(strict_types=1);

namespace FDSUS\Controller;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use Exception;
use FDSUS\Controller\Admin\Settings as SettingsController;

/**
 * Manage Sign-up Sheets plugin via WP-CLI.
 *
 * ## EXAMPLES
 *
 *     # Reset all plugin settings to defaults
 *     $ wp sus reset-settings
 *     Success: 42 option(s) reset to defaults.
 */
class Cli
{
    /**
     * Reset all Sign-up Sheets settings to their default values.
     *
     * Calls the same logic as the "Reset Settings" button in the admin UI,
     * so both paths share one implementation with no divergence.
     *
     * ## EXAMPLES
     *
     *     $ wp sus reset-settings
     *     Success: 42 option(s) reset to defaults.
     *
     * @subcommand reset-settings
     * @throws Exception
     */
    public function resetSettings(): void
    {
        $settingsController = new SettingsController();
        $count = $settingsController->performReset();

        \WP_CLI::success(
            /* translators: %d: number of options reset */
            sprintf(_n('%d option reset to defaults.', '%d options reset to defaults.', $count, 'sign-up-sheets'), $count)
        );
    }
}
