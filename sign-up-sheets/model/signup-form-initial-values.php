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
         * Values are not guaranteed to be escaped, so escape them (esc_attr/esc_html) wherever they are printed.
         * After this filter runs, square brackets are encoded in every string value, including strings nested in
         * arrays, since the sign-up form output can pass through the_content shortcode processing. To compare a
         * returned value against a raw one (e.g. an option key), pass both through Id::encodeShortcodeBrackets().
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

        // Single encoding point for all values, after every source (record, POST, filters, profile)
        return $this->encodeBracketsDeep($initial);
    }

    /**
     * Encode square brackets in a string, or in every string nested within an array. Other types are unchanged.
     *
     * @param mixed $value
     *
     * @return mixed
     */
    private function encodeBracketsDeep($value)
    {
        if (is_array($value)) {
            return array_map(array($this, 'encodeBracketsDeep'), $value);
        }

        return is_string($value) ? Id::encodeShortcodeBrackets($value) : $value;
    }
}
