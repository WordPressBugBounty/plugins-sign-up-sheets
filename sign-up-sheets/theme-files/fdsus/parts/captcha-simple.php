<?php

/**
 * Template for displaying the simple captcha form fields
 *
 * This template can be overridden by copying it to yourtheme/fdsus/parts/captcha-simple.php
 *
 * @package     FetchDesigns
 * @subpackage  Sign_Up_Sheets
 * @see         https://www.fetchdesigns.com/sign-up-sheets-pro-overriding-templates-in-your-theme/
 * @since       2.2.11 (plugin version)
 * @version     1.0.0 (template file version)
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Controller\Captcha;

$challenge = Captcha::getSimpleCaptchaChallenge();
$operandA = $challenge['operandA'];
$operandB = $challenge['operandB'];
$token = $challenge['token'];
?>
<p>
    <label for="spam_check" class="spam_check">
        <?php
        printf(
            /* translators: %1$d and %2$d are random single-digit numbers the user must add together */
            esc_html__('Answer the following: %1$d + %2$d = __', 'sign-up-sheets'),
            $operandA,
            $operandB
        );
        ?>
        <span class="dls-sus-required-icon">*</span>
    </label>
    <input type="text" id="spam_check" class="spam_check" name="spam_check" size="4"
           required aria-required="true"
           value="<?php echo esc_attr(isset($_POST['spam_check']) ? $_POST['spam_check'] : ''); ?>"/>
    <input type="hidden" name="spam_check_token" value="<?php echo esc_attr($token); ?>"/>
</p>
<?php
