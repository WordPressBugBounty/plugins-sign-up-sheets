<?php

/**
 * Captcha Controller
 */

namespace FDSUS\Controller;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Lib\ReCaptcha\ReCaptcha;
use FDSUS\Model\Settings;
use FDSUS\Model\Sheet as SheetModel;
use WP_Error;

class Captcha extends Base
{
    /**
     * HMAC algorithm used to sign the simple captcha's operands.
     *
     * @const string
     */
    private const SIMPLE_CAPTCHA_HMAC_ALGO = 'sha256';

    /**
     * Random operands (and their signed token) for the simple captcha
     * challenge currently being rendered.
     *
     * @var array{operandA:int, operandB:int, token:string}
     */
    private static $simpleCaptchaChallenge = array('operandA' => 0, 'operandB' => 0, 'token' => '');

    /**
     * Construct
     */
    public function __construct()
    {
        if (!is_admin()) {
            add_action('fdsus_enqueue_scripts_styles_on_signup', array(&$this, 'enqueue'), 10, 0);
            add_filter('fdsus_error_before_add_signup', array(&$this, 'signupValidation'), 10, 3);
            add_filter('fdsus_sign_up_form_errors_required_fields', array(&$this, 'updateRequiredFields'), 10, 3);
            add_action(
                'get_template_part_fdsus/parts/captcha-simple',
                array(&$this, 'prepareSimpleCaptchaChallenge'),
                10,
                0
            );
        }

        parent::__construct();
    }

    /**
     * Generate a random arithmetic challenge for the fallback simple captcha
     * and sign its operands into a token carried by the form itself, so the
     * expected answer never needs to be stored server-side. This avoids
     * keying anything off wp_create_nonce(), which for anonymous requests
     * resolves to the same value for every visitor within a given nonce
     * tick (uid=0, empty session token) and so cannot be used as a
     * per-visitor or per-render identity.
     *
     * Hooked to run just before the captcha-simple template part is located,
     * so the operands are ready for the template to render.
     *
     * @return void
     */
    public function prepareSimpleCaptchaChallenge()
    {
        $operandA = wp_rand(1, 9);
        $operandB = wp_rand(1, 9);
        self::$simpleCaptchaChallenge = array(
            'operandA' => $operandA,
            'operandB' => $operandB,
            'token'    => self::signSimpleCaptchaOperands($operandA, $operandB),
        );
    }

    /**
     * The simple captcha operands (and signed token) most recently generated
     * for rendering.
     *
     * @return array{operandA:int, operandB:int, token:string}
     */
    public static function getSimpleCaptchaChallenge()
    {
        return self::$simpleCaptchaChallenge;
    }

    /**
     * Sign a pair of simple captcha operands into an opaque, tamper-proof
     * token that round-trips through the form as a hidden field.
     *
     * @param int $operandA
     * @param int $operandB
     *
     * @return string
     */
    private static function signSimpleCaptchaOperands($operandA, $operandB)
    {
        $payload = $operandA . '|' . $operandB;
        $signature = hash_hmac(self::SIMPLE_CAPTCHA_HMAC_ALGO, $payload, wp_salt('nonce'));

        return base64_encode($payload . '|' . $signature);
    }

    /**
     * Recover the expected answer from a signed simple captcha token,
     * rejecting anything whose operands don't match its signature.
     *
     * @param string $token
     *
     * @return string|false The expected answer as a string, or false if the
     *                       token is missing, malformed, or tampered with.
     */
    private static function verifySimpleCaptchaToken($token)
    {
        $decoded = base64_decode((string)$token, true);
        if ($decoded === false) {
            return false;
        }

        $parts = explode('|', $decoded, 3);
        if (count($parts) !== 3 || $parts[0] === '' || $parts[1] === '') {
            return false;
        }

        [$operandA, $operandB, $signature] = $parts;
        if (!ctype_digit($operandA) || !ctype_digit($operandB)) {
            return false;
        }

        $expectedSignature = hash_hmac(
            self::SIMPLE_CAPTCHA_HMAC_ALGO,
            $operandA . '|' . $operandB,
            wp_salt('nonce')
        );

        if (!hash_equals($expectedSignature, $signature)) {
            return false;
        }

        return (string)((int)$operandA + (int)$operandB);
    }

    /**
     * Enqueue
     *
     * @return void
     */
    public function enqueue()
    {
        wp_register_script(
            'fdsus-recaptcha',
            'https://www.google.com/recaptcha/api.js',
            array(),
            Id::version()
        );

        if (Settings::isRecaptchaEnabled()) {
            wp_enqueue_script('fdsus-recaptcha');
        }
    }

    /**
     * Adjust required fields
     *
     * @param array      $missingFieldNames
     * @param SheetModel $sheet
     * @param array      $fields
     *
     * @return array
     */
    public function updateRequiredFields($missingFieldNames, $sheet, $fields)
    {
        if (
            !is_admin()
            && !Settings::isAllCaptchaDisabled()
            && !Settings::isRecaptchaEnabled()
            && empty($fields['spam_check'])
        ) {
            $missingFieldNames['simple_captcha'] = esc_html__('Math Question', 'sign-up-sheets');
        }

        return $missingFieldNames;
    }

    /**
     * Validation on signup
     *
     * @param string|WP_Error $errorMsg
     * @param int             $taskId
     * @param int             $taskIndex
     *
     * @return string|WP_Error
     */
    public function signupValidation($errorMsg, $taskId, int $taskIndex)
    {
        if ($taskIndex !== 0) {
            // Only run the first time (if looping through multiple tasks)
            return $errorMsg;
        }

        if (!Settings::isAllCaptchaDisabled() && Settings::isRecaptchaEnabled()) {
            $privateKey = get_option('dls_sus_recaptcha_private_key', '');
            if (empty($privateKey)) {
                return new WP_Error(
                    'fdsus-captcha-private-key-missing',
                    __('Please check that reCAPTCHA is configured correctly.', 'sign-up-sheets')
                );
            }

            // Derived from WordPress's own site configuration rather than the
            // request's Host header, which an anonymous client fully controls.
            $expectedHostname = parse_url(home_url(), PHP_URL_HOST);

            $recaptcha = new ReCaptcha($privateKey);
            $resp = $recaptcha->setExpectedHostname($expectedHostname)
                ->verify($_POST['g-recaptcha-response'] ?? '', $_SERVER['REMOTE_ADDR'] ?? '');
            if (!$resp->isSuccess()) {
                return new WP_Error(
                    'fdsus-captcha-error',
                    __('Please check that the reCAPTCHA field is valid.', 'sign-up-sheets')
                );
            }
        } elseif (!Settings::isRecaptchaEnabled() && !Settings::isAllCaptchaDisabled()) {
            $expectedAnswer = self::verifySimpleCaptchaToken($_POST['spam_check_token'] ?? '');
            $submittedAnswer = trim($_POST['spam_check'] ?? '');

            if ($expectedAnswer === false || $submittedAnswer !== $expectedAnswer) {
                return new WP_Error(
                    'fdsus-captcha-error',
                    esc_html__('The captcha answer is incorrect. Please try again.', 'sign-up-sheets')
                );
            }
        }

        return $errorMsg;
    }
}
