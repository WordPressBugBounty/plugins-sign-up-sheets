<?php

/**
 * Sign-up Form Initial Values Model
 */

namespace FDSUS\Model;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Signup as SignupModel;
use FDSUS\Model\Task as TaskModel;
use WP_Error;
use WP_User;

/**
 * Class SignupFormInitialValues
 */
class SignupFormInitialValues
{
    protected $formPost;
    protected $signup;
    protected $task;
    protected $sheet;

    /**
     * Constructor
     *
     * @param SheetModel  $sheet
     * @param TaskModel   $task
     * @param SignupModel $signup
     * @param array       $formPost
     */
    public function __construct($sheet, $task, $signup = null, $formPost = null)
    {
        $this->formPost = $formPost;
        $this->signup = $signup;
        $this->task = $task;
        $this->sheet = $sheet;
    }

    /**
     * Get initial
     *
     * @return array
     */
    public function get()
    {
        $initial = array(
            'firstname' => '',
            'lastname' => '',
            'email' => '',
            'phone' => '',
            'address' => '',
            'city' => '',
            'state' => '',
            'zip' => '',
        );

        if (!empty($this->signup)) {
            foreach ($initial as $key => $value) {
                if (isset($this->signup->{'dlssus_' . $key})) {
                    $initial[$key] = esc_attr($this->signup->{'dlssus_' . $key});
                }
            }
            reset($initial);
        }

        if (!empty($this->formPost)) {
            foreach ($initial as $key => $value) {
                if (isset($this->formPost['signup_' . $key])) {
                    $initial[$key] = esc_attr($this->formPost['signup_' . $key]);
                }
            }
            reset($initial);
        }

        /**
         * Filter for initial values of sign-up form fields
         *
         * Values are not guaranteed to be escaped. Core fields are bracket-encoded after this filter runs, but
         * callbacks that add or read other keys must escape (esc_attr/esc_html) and encode square brackets
         * (e.g. Id::encodeShortcodeBrackets()) wherever they print a value, since the sign-up form output can
         * pass through the_content shortcode processing.
         *
         * The $formPost argument is already unslashed, so callbacks must not call wp_unslash() on it again.
         *
         * @param array        $initial
         * @param SheetModel   $sheet
         * @param TaskModel    $task
         * @param SignupModel  $signup
         * @param array        $formPost
         *
         * @return array
         * @since 2.2
         */
        $initial = apply_filters('fdsus_initial_signup_form_values', $initial, $this->sheet, $this->task, $this->signup, $this->formPost);

        // If not set, but logged in, pull from user
        if (!$this->signup && !is_admin() && !Settings::isUserAutopopulateDisabled()) {
            $currentUser = wp_get_current_user();
            if (($currentUser instanceof WP_User)) {
                if (empty($initial['firstname'])) {
                    $initial['firstname'] = $currentUser->user_firstname;
                }
                if (empty($initial['lastname'])) {
                    $initial['lastname'] = $currentUser->user_lastname;
                }
                if (empty($initial['email'])) {
                    $initial['email'] = $currentUser->user_email;
                }
            }
        }

        // Single encoding point for the core fields, after every source (record, POST, filters, profile)
        foreach (array('firstname', 'lastname', 'email', 'phone', 'address', 'city', 'state', 'zip') as $key) {
            if (isset($initial[$key]) && is_string($initial[$key])) {
                $initial[$key] = Id::encodeShortcodeBrackets($initial[$key]);
            }
        }

        return $initial;
    }
}
