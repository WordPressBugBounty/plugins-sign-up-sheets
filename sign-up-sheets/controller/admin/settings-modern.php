<?php

/**
 * Modern settings page — the primary settings UI at fdsus-settings.
 * Inherits all save/reset/migrate logic from Settings.
 * Legacy page runs at fdsus-settings-legacy via the Settings class.
 */

namespace FDSUS\Controller\Admin;

if (!defined('ABSPATH')) {
    exit;
}

use FDSUS\Id;
use FDSUS\Model\Settings as SettingsModel;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\SettingsMetaBoxes;

class SettingsModern extends Settings
{
    protected $hideInParentMenu = false;

    public function __construct()
    {
        $this->menuSlug = SettingsModel::$menuSlug;

        parent::__construct();
    }

    public function menu(): void
    {
        add_submenu_page(
            'edit.php?post_type=' . SheetModel::POST_TYPE,
            esc_html__('Sign-up Sheets Settings', 'sign-up-sheets'),
            esc_html__('Settings', 'sign-up-sheets'),
            'manage_options',
            $this->menuSlug,
            [$this, 'page']
        );
    }

    public function page(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'sign-up-sheets'));
        }

        $title = esc_html__('Sign-up Sheets', 'sign-up-sheets');
        if (Id::isPro()) {
            $title .= ' <sup class="dls-sus-pro">Pro</sup>';
        }
        $title .= ' ' . esc_html__('Settings', 'sign-up-sheets');

        $formAction = admin_url(add_query_arg(
            ['post_type' => SheetModel::POST_TYPE, 'page' => $this->menuSlug],
            'edit.php'
        ));

        $legacyUrl = admin_url(add_query_arg(
            ['post_type' => SheetModel::POST_TYPE, 'page' => SettingsModel::MENU_SLUG_LEGACY],
            'edit.php'
        ));
        $legacyNotice = sprintf(
            /* translators: %s: URL to legacy settings page */
            __('Settings got a revamp! Having issues? <a href="%s">Use the legacy Settings page</a>.', 'sign-up-sheets'),
            esc_url($legacyUrl)
        );

        $renderer   = new SettingsPageUi();
        $metaBoxes  = new SettingsMetaBoxes($formAction);

        $renderer->render(
            $metaBoxes->getData(),
            [
                'title'         => $title,
                'form_action'   => $formAction,
                'notice'        => $legacyNotice,
                'nonces'        => [
                    ['action' => 'fdsus-settings-update', 'name' => '_fdsus-nonce'],
                ],
                'hidden_fields' => [
                    ['name' => $this->hiddenFieldName, 'value' => $this->hiddenFieldValue],
                ],
            ]
        );
    }
}
