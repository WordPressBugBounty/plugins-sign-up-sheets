<?php

/**
 * Roles and Capabilities Controller
 */

namespace FDSUS\Controller;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Model\Capabilities as CapabilitiesModel;
use FDSUS\Model\Roles;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Signup as SignupModel;
use FDSUS\Model\Task as TaskModel;
use WP_Roles;

class Capabilities extends Base
{
    /**
     * Construct
     */
    public function __construct()
    {
        add_action('fdsus_activate', array(&$this, 'addAllRolesAndCaps'), 10, 0);
        add_action('fdsus_activate', array(&$this, 'migrateViewerRole'), 20, 0);
        add_action('fdsus_deactivate', array(&$this, 'removeAllRolesAndCaps'), 10, 0);
        add_action('fdsus_activate_pro', array(&$this, 'resetAllRolesAndCaps'), 10, 0);
        add_action('fdsus_update_db', array(&$this, 'addAllRolesAndCaps'), 20, 0);
        add_action('fdsus_update_db', array(&$this, 'migrateViewerRole'), 30, 0);
        add_action('fdsus_remove_capabilities', array(&$this, 'removeAllRolesAndCaps'), 10, 0);
        add_action('fdsus_set_capabilities', array(&$this, 'addAllRolesAndCaps'), 10, 0);
        add_action('fdsus_settings_page_after_save', array(&$this, 'updateAfterSettingsSave'), 10, 5);
        add_action('fdsus_settings_page_after_reset', array(&$this, 'updateAfterSettingsReset'), 10, 3);
        add_filter('map_meta_cap', array(&$this, 'denyViewerSheetEdit'), 10, 4);

        parent::__construct();
    }

    /**
     * Add custom roles and capabilities
     *
     * @return void
     */
    public function addAllRolesAndCaps()
    {
        $rolesModel = new Roles();
        $disabledRoles = get_option('fdsus_disabled_roles', array());
        if (empty($disabledRoles)) {
            $disabledRoles = array();
        }

        foreach ($rolesModel->getCustomRoles() as $roleKey => $roleLabel) {
            if (in_array($roleKey, $disabledRoles)) {
                continue;
            }
            add_role($roleKey, $roleLabel);
        }
        $this->setCapabilities();
    }

    /**
     * Strip the over-broad edit/delete/create primitives that were previously
     * assigned to the Sign-up Sheet Viewer role.
     *
     * @return void
     */
    public function migrateViewerRole()
    {
        $role = get_role('signup_sheet_viewer');
        if (!$role) {
            return;
        }

        $sheetCaps = new CapabilitiesModel(SheetModel::POST_TYPE);
        $signupCaps = new CapabilitiesModel(SignupModel::POST_TYPE);

        $capsToRemove = array(
            $sheetCaps->get('delete_posts'),
            $signupCaps->get('edit_posts'),
            $signupCaps->get('create_posts'),
        );

        foreach ($capsToRemove as $cap) {
            $role->remove_cap($cap);
        }
    }

    /**
     * Keep view-only users (the Viewer role or a clone of it) read-only on sheets they are the
     * author of. Their edit_posts primitive, needed for the sheet list, would otherwise let
     * them edit their own drafts.
     *
     * @param string[] $caps   Primitive capabilities required for the requested capability.
     * @param string   $cap    Capability being checked.
     * @param int      $userId
     * @param array    $args   Context, with the post ID first for post capabilities.
     *
     * @return string[]
     */
    public function denyViewerSheetEdit($caps, $cap, $userId, $args)
    {
        if ($cap !== 'edit_post' || empty($args[0]) || get_post_type($args[0]) !== SheetModel::POST_TYPE) {
            return $caps;
        }

        $sheetCaps = new CapabilitiesModel(SheetModel::POST_TYPE);
        $signupCaps = new CapabilitiesModel(SignupModel::POST_TYPE);
        if (
            !user_can($userId, $sheetCaps->get('read_private_posts'))
            || !user_can($userId, $signupCaps->get('read_private_posts'))
        ) {
            return $caps;
        }

        // Any sheet write capability means the user is more than a viewer
        $writeCaps = array('create_posts', 'publish_posts', 'edit_published_posts', 'edit_others_posts', 'delete_posts');
        foreach ($writeCaps as $writeCap) {
            if (user_can($userId, $sheetCaps->get($writeCap))) {
                return $caps;
            }
        }

        return array('do_not_allow');
    }

    /**
     * Remove custom roles and capabilities
     *
     * @return void
     */
    public function removeAllRolesAndCaps()
    {
        $rolesKeys = array(
            'signup_sheet_manager',
            'signup_sheet_viewer',
        );
        foreach ($rolesKeys as $roleKey) {
            $role = get_role($roleKey);
            if (is_object($role)) {
                remove_role($roleKey);
            }
        }

        $this->removeCapabilities();
    }

    /**
     * Reset all roles and capabilities
     *
     * @return void
     */
    public function resetAllRolesAndCaps()
    {
        $this->removeAllRolesAndCaps();
        $this->addAllRolesAndCaps();
    }

    /**
     * Add plugin-specific capabilities to all roles that need them
     */
    public function setCapabilities()
    {
        $roles = new Roles();

        foreach ($roles->getRolesAndCaps() as $roleKey => $allowedCaps) {
            $role = get_role($roleKey);
            if (!$role) {
                continue;
            }

            foreach ($allowedCaps as $allowedCap) {
                $role->add_cap($allowedCap);
            }
            reset($allowedCaps);
        }
    }

    /**
     * Build the full set of SUS-managed capabilities to revoke, including any caps added via
     * the fdsus_roles_and_caps filter (e.g. sheet-category taxonomy caps added by the pro
     * plugin). Excludes the core 'read' capability: every WP role needs it to access wp-admin
     * and it is never itself a SUS-managed capability, even though it appears in the
     * signup_sheet_manager/signup_sheet_viewer entries returned by Roles::getRolesAndCaps().
     *
     * @param array $rolesAndCaps Result of Roles::getRolesAndCaps(), passed in so callers that
     *                            also need the role keys don't have to compute it twice.
     *
     * @return array
     */
    private function getAllManagedCaps($rolesAndCaps)
    {
        // Get all possible caps
        // (prior to v2.3.2 task caps were assigned along with meta caps, so remove all instead of just the allowed ones)
        $sheetCaps = new CapabilitiesModel(SheetModel::POST_TYPE);
        $taskCaps = new CapabilitiesModel(TaskModel::POST_TYPE);
        $signupCaps = new CapabilitiesModel(SignupModel::POST_TYPE);
        $allCaps = array_merge(
            array_values($sheetCaps->getAll()),
            array_values($taskCaps->getAll()),
            array_values($signupCaps->getAll())
        );

        foreach ($rolesAndCaps as $filteredCaps) {
            $allCaps = array_merge($allCaps, $filteredCaps);
        }

        return array_diff(array_unique($allCaps), array('read'));
    }

    /**
     * Remove plugin-specific capabilities from all roles that are managed by SUS
     * (the custom roles created by the plugin and the roles that were configured in Settings)
     */
    public function removeCapabilities()
    {
        $rolesAndCaps = (new Roles())->getRolesAndCaps();
        $allCaps = $this->getAllManagedCaps($rolesAndCaps);

        foreach (array_keys($rolesAndCaps) as $roleKey) {
            $role = get_role($roleKey);
            if (!$role) {
                continue;
            }

            foreach ($allCaps as $cap) {
                $role->remove_cap($cap);
            }
        }
    }

    /**
     * Update after settings save
     *
     * @param string $optionName
     * @param array $optionValue
     * @param int $numberSaved
     * @param bool $updated
     * @param mixed $previousValue The option's value prior to this save.
     */
    public function updateAfterSettingsSave($optionName, $optionValue, $numberSaved, $updated, $previousValue = null)
    {
        if (!$updated || ($optionName !== 'fdsus_disabled_roles' && $optionName !== 'dls_sus_roles')) {
            return;
        }

        $this->resetAllRolesAndCaps();

        if ($optionName === 'dls_sus_roles') {
            $oldRoles = is_array($previousValue) ? $previousValue : array();
            $newRoles = is_array($optionValue) ? $optionValue : array();
            $removedRoles = array_diff($oldRoles, $newRoles);
            if (!empty($removedRoles)) {
                $this->revokeCapabilitiesFromRoles($removedRoles);
            }
        }
    }

    /**
     * Update after settings are reset
     *
     * @param string $optionName
     * @param array $optionValue The option's value prior to deletion (performReset passes the pre-delete value).
     * @param int $numberSaved
     */
    public function updateAfterSettingsReset($optionName, $optionValue, $numberSaved)
    {
        if ($optionName !== 'fdsus_disabled_roles' && $optionName !== 'dls_sus_roles') {
            return;
        }

        $this->resetAllRolesAndCaps();

        if ($optionName === 'dls_sus_roles' && is_array($optionValue) && !empty($optionValue)) {
            $this->revokeCapabilitiesFromRoles($optionValue);
        }
    }

    /**
     * Revoke all plugin capabilities from the given roles.
     *
     * @param array $roleKeys
     *
     * @return void
     */
    protected function revokeCapabilitiesFromRoles($roleKeys)
    {
        $allCaps = $this->getAllManagedCaps((new Roles())->getRolesAndCaps());

        foreach ($roleKeys as $roleKey) {
            $role = get_role($roleKey);
            if (!$role) {
                continue;
            }

            foreach ($allCaps as $cap) {
                $role->remove_cap($cap);
            }
        }
    }
}
