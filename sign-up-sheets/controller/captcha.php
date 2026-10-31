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
     * Default token lifetime in seconds (12 hours).
     *
     * @const int
     */
    private const SIMPLE_CAPTCHA_DEFAULT_TTL = 43200;

    /**
     * Allowed clock skew in seconds for tokens issued "in the future".
     *
     * @const int
     */
    private const SIMPLE_CAPTCHA_CLOCK_SKEW = 300;

    /**
     * Option holding when timestamped tokens were first issued, used to
     * bound the grace period for legacy tokens.
     *
     * @const string
     */
    private const SIMPLE_CAPTCHA_SINCE_OPTION = 'fdsus_simple_captcha_since';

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

        // Start the legacy token grace window at the first timestamped token,
        // not at the first legacy submission.
        self::getLegacyTokenCutoff();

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
     * Default lifetime of a simple captcha token in seconds. Generous so form
     * pages served from full-page caches keep working.
     *
     * @return int
     */
    private static function getSimpleCaptchaTokenTtl()
    {
        $default = self::SIMPLE_CAPTCHA_DEFAULT_TTL;

        /**
         * Filter the lifetime, in seconds, of a simple captcha token.
         *
         * Keep this longer than the longest page cache lifetime on the site,
         * otherwise cached forms will start failing the captcha.
         *
         * @since 2.4.1
         *
         * @param int $ttl Seconds. Default 12 hours.
         */
        $ttl = (int)apply_filters('fdsus_simple_captcha_token_ttl', $default);

        return $ttl > 0 ? $ttl : $default;
    }

    /**
     * Timestamp after which tokens in the pre-timestamp format stop being
     * accepted. Those tokens carry no issued-at time, so they are honored only
     * for one TTL after the first time this code ran (the upgrade), which is
     * long enough for pages cached before the upgrade to expire or be purged.
     *
     * @return int
     */
    private static function getLegacyTokenCutoff()
    {
        $since = (int)get_option(self::SIMPLE_CAPTCHA_SINCE_OPTION, 0);
        if ($since <= 0) {
            $since = time();
            add_option(self::SIMPLE_CAPTCHA_SINCE_OPTION, $since, '', false);
        }

        return $since + self::getSimpleCaptchaTokenTtl();
    }

    /**
     * Sign a pair of simple captcha operands and an issued-at timestamp into
     * an opaque, tamper-proof token that round-trips through the form as a
     * hidden field.
     *
     * The operands are intentionally visible on the rendered form. This
     * captcha is an anti-spam speed bump, not a bot-proof control: the token
     * is not single-use (that would need server state and would break
     * full-page-cached forms) and a determined bot can read the question.
     * reCAPTCHA is the real control.
     *
     * @param int      $operandA
     * @param int      $operandB
     * @param int|null $issuedAt Unix timestamp, defaults to now.
     *
     * @return string
     */
    private static function signSimpleCaptchaOperands($operandA, $operandB, $issuedAt = null)
    {
        $issuedAt = $issuedAt ?? time();
        $payload = $operandA . '|' . $operandB . '|' . $issuedAt;
        $signature = hash_hmac(self::SIMPLE_CAPTCHA_HMAC_ALGO, $payload, wp_salt('nonce'));

        return base64_encode($payload . '|' . $signature);
    }

    /**
     * Recover the expected answer from a signed simple captcha token,
     * rejecting anything whose payload doesn't match its signature or that
     * is older than the token TTL.
     *
     * @param string $token
     *
     * @return string|false The expected answer as a string, or false if the
     *                       token is missing, malformed, tampered with, or expired.
     */
    private static function verifySimpleCaptchaToken($token)
    {
        $decoded = base64_decode((string)$token, true);
        if ($decoded === false) {
            return false;
        }

        $parts = explode('|', $decoded);
        $now = time();

        if (count($parts) === 4) {
            [$operandA, $operandB, $issuedAt, $signature] = $parts;
            if (!ctype_digit($operandA) || !ctype_digit($operandB) || !ctype_digit($issuedAt)) {
                return false;
            }
            $payload = $operandA . '|' . $operandB . '|' . $issuedAt;
            $expired = (int)$issuedAt + self::getSimpleCaptchaTokenTtl() < $now
                || (int)$issuedAt > $now + self::SIMPLE_CAPTCHA_CLOCK_SKEW;
        } elseif (count($parts) === 3) {
            // Legacy format issued before the timestamp was added.
            [$operandA, $operandB, $signature] = $parts;
            if (!ctype_digit($operandA) || !ctype_digit($operandB)) {
                return false;
            }
            $payload = $operandA . '|' . $operandB;
            $expired = self::getLegacyTokenCutoff() < $now;
        } else {
            return false;
        }

        $expectedSignature = hash_hmac(self::SIMPLE_CAPTCHA_HMAC_ALGO, $payload, wp_salt('nonce'));
        if (!hash_equals($expectedSignature, $signature) || $expired) {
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
