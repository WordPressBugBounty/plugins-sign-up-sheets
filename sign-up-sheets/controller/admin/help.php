<?php

/**
 * Admin Page: Help
 */

namespace FDSUS\Controller\Admin;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Model\Capabilities;
use FDSUS\Model\Data;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Utils;
use WP_Error;

class Help
{
    private $data;

    public function __construct()
    {
        $this->data = new Data();
        add_action('admin_menu', array(&$this, 'menu'));

        if (
            isset($_POST['mode'])
            && $_POST['mode'] == 'submitted'
            && isset($_POST['return_path'])
            && $_POST['return_path'] == 'true'
        ) {
            add_action('phpmailer_init', array($this, 'fixReturnPath'));
        }
    }

    /**
     * Menu
     */
    public function menu()
    {
        $sheetCaps = new Capabilities(SheetModel::POST_TYPE);

        add_submenu_page(
            'edit.php?post_type=' . SheetModel::POST_TYPE,
            esc_html__('Sign-up Sheets Help', 'sign-up-sheets'),
            esc_html__('Help', 'sign-up-sheets'),
            $sheetCaps->get('edit_others_posts'),
            Id::PREFIX . '-help',
            array(&$this, 'page')
        );
    }

    /**
     * Page
     */
    public function page()
    {
        $sheetCaps = new Capabilities(SheetModel::POST_TYPE);
        if (!current_user_can($sheetCaps->get('edit_others_posts'))) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.'));
        }

        $mail_result = $this->processEmailTest();

        echo '
            <div class="wrap dls_sus">
                <h1 class="wp-heading-inline">' . esc_html__('Sign-up Sheets', 'sign-up-sheets') . (Id::isPro() ? ' <sup class="dls-sus-pro">Pro</sup>' : '') . ' ' . esc_html__('Help', 'sign-up-sheets') . '</h1>
        ';

        if (is_wp_error($mail_result)) {
            $escaped_errors = array_map('esc_html', $mail_result->get_error_messages());
            echo '<div class="error"><p>'
                . implode('</p></div><div class="error"><p>', $escaped_errors)
                . '</p></div>';
        } elseif ($mail_result === true) {
            echo '<div class="updated"><p>' . esc_html__('Test email successfully sent by WordPress.', 'sign-up-sheets') . '</p></div>';
        }
        ?>

        <h3>Need Help?</h3>
        <ol>
            <li>View the <a href="https://www.fetchdesigns.com/sign-up-sheets-wordpress-plugin/#faq">Frequently Asked Questions</a></li>
            <li>View and post questions on the <a href="https://www.fetchdesigns.com/forums/forum/sign-up-sheets-support/">Support Forum</a></li>
            <li>Didn't find your answer with any of the above options? <a href="https://www.fetchdesigns.com/contact/">Email Fetch Designs</a></li>
        </ol>

        <?php
        $theme = wp_get_theme();
        $all_options = wp_load_alloptions();
        $sus_options = array();
        $sus_options_display['oneline'] = null;
        $sus_options_display['multiline'] = null;
        if (!empty($all_options) && is_array($all_options)) {
            foreach ($all_options as $key => $value) {
                if (strpos($key, 'dls_sus_') !== 0 && strpos($key, 'dlssus_') !== 0) {
                    continue;
                }
                switch ($key) {
                    // Skip sensitive data
                    case 'dls_sus_recaptcha_public_key':
                    case 'dls_sus_recaptcha_private_key':
                        break;
                        // Multi-line
                    case 'dls_sus_email_message':
                    case 'dls_sus_reminder_email_message':
                    case 'dls_sus_removed_email_message':
                    case 'dls_sus_custom_fields':
                    case 'dls_sus_custom_task_fields':
                    case 'dls_sus_roles':
                        $sus_options['multiline'][$key] = $value;
                        $sus_options_display['multiline'] .= "\n# " . str_replace('dls_sus_', '', $key) . PHP_EOL
                            . print_r(Utils::safeMaybeUnserialize($value), true) . PHP_EOL;
                        break;
                        // One-line
                    default:
                        $sus_options['oneline'][$key] = $value;
                        $sus_options_display['oneline'] .= str_replace('dlssus_', '', str_replace('dls_sus_', '', $key))
                            . ": $value\n    ";
                }
            }
            reset($all_options);
        }
        $plugins = get_plugins();
        $active_plugins = get_option('active_plugins', array());
        $plugins_display = null;
        if (!empty($plugins) && is_array($plugins)) {
            $pluginCount = 0;
            foreach ($plugins as $pluginPath => $plugin) {
                $pluginCount++;
                if (!in_array($pluginPath, $active_plugins)) {
                    continue;
                }
                $firstPlugin = ($plugins_display === null);
                $plugins_display .= $plugin['Name'] . ': ' . $plugin['Version'] . " <{$plugin['PluginURI']}>";
                if (!$firstPlugin) {
                    $plugins_display .= PHP_EOL . "    ";
                }
            }
            reset($plugins);
        }

        // Output System Information
        ?>

        <h3><?php esc_html_e('System Information', 'sign-up-sheets') ?></h3>
        <p><?php
            echo sprintf(
                '%s <strong><a href="%s">%s</a></strong>',
                esc_html__(
                    'We may request this information to help us troubleshoot your support request. You can now find this under',
                    'sign-up-sheets'
                ),
                esc_url(admin_url('site-health.php?tab=debug')),
                esc_html__('Tools > Site Health > Info', 'sign-up-sheets')
            )
            ?></p>
        <textarea readonly="readonly" class="dls-sus-system-info" rows="1" onclick="this.focus(); this.select();"><?php esc_html_e('System information has moved to Tools > Site Health > Info', 'sign-up-sheets') ?></textarea>

        <?php
        $from = $this->getDefaultFromAddress();
        ?>
            <h3><?php esc_html_e('Email Test', 'sign-up-sheets') ?></h3>
            <p><?php esc_html_e('Having trouble with emails sending on your site? Use this quick for to test your site with sending emails to different recipients.', 'sign-up-sheets') ?></p>
            <p><?php esc_html_e('If the test email is successfully sent by WordPress, but still not being received...', 'sign-up-sheets') ?></p>
            <ol>
                <li><?php esc_html_e('Ask the recipient to check their SPAM mailbox or SPAM filters.  Your "From" address may need to be added to their list of safe senders.', 'sign-up-sheets') ?></li>
                <li><?php esc_html_e('Check with your host to see if they can trace emails being sent from your site.  It is possible your emails are being delayed or blacklisted by your recipient\'s mail host.', 'sign-up-sheets') ?></li>
                <li><?php
                    echo sprintf(
                        /* translators: %s is replaced with a link to an SMTP plugin */
                        esc_html__('Try sending email via SMTP instead by using a plugin like %s.', 'sign-up-sheets'),
                        '<a href="https://wordpress.org/plugins/easy-wp-smtp/">Easy WP SMTP</a>'
                    )
                    ?></li>
                <li><?php
                    echo sprintf(
                        /* translators: %1$s is replaced with a link to Mailgun and %2$s is replaced with a link to the Mailgun WordPress plugin */
                        esc_html__('Try sending email via a 3rd party service like %1$s with the %2$s', 'sign-up-sheets'),
                        '<a href="https://www.mailgun.com/">Mailgun</a>',
                        '<a href="https://wordpress.org/plugins/mailgun/">Mailgun for WordPress plugin</a>'
                    )
                    ?></li>
            </ol>
            <form method="post" action="<?php echo esc_url($_SERVER['REQUEST_URI']) ?>" class="dlssus-email-test">
                <?php wp_nonce_field('fdsus_email_test', 'fdsus_email_test_nonce'); ?>
                <fieldset>
                    <p>
                        <label for="from"><?php esc_html_e('From', 'sign-up-sheets') ?></label><br />
                        <input type="email" name="from" id="from" value="<?php echo esc_attr($from) ?>" />
                    </p>
                    <p>
                        <label for="recipient"><?php esc_html_e('To', 'sign-up-sheets') ?></label><br />
                        <input type="email" name="recipient" id="recipient" value="" />
                    </p>
                    <p>
                        <label><?php esc_html_e('Message', 'sign-up-sheets') ?></label><br />
                        <textarea name="message" rows="3"><?php esc_html_e('This is a test email.', 'sign-up-sheets') ?></textarea>
                    </p>
                    <p>
                        <input type="checkbox" name="return_path" id="return_path" value="true" checked="checked" />
                        <label for="return_path"><?php esc_html_e('Send bounced messages to "From" address', 'sign-up-sheets') ?></label>
                    </p>
                    <input type="hidden" name="mode" value="submitted" />
                    <input type="submit" value="<?php esc_attr_e('Send', 'sign-up-sheets') ?>" class="button" />
                </fieldset>
            </form>
        </div><!-- .wrap -->
        <?php
    }

    /**
     * If necessary, process sending the email test message
     *
     * @return WP_Error|bool|null
     */
    private function processEmailTest()
    {
        if (!isset($_POST['mode']) || $_POST['mode'] != 'submitted') {
            return null;
        }

        if (
            !isset($_POST['fdsus_email_test_nonce'])
            || !wp_verify_nonce($_POST['fdsus_email_test_nonce'], 'fdsus_email_test')
        ) {
            return new WP_Error(
                Id::PREFIX . 'nonce_failure',
                __('Security check failed. Please try again.', 'sign-up-sheets')
            );
        }

        // Single valid address only, so the form cannot send to a list of recipients
        $recipient = isset($_POST['recipient']) && is_string($_POST['recipient'])
            ? trim(wp_unslash($_POST['recipient']))
            : '';
        if (!is_email($recipient)) {
            return new WP_Error(
                Id::PREFIX . 'invalid_recipient',
                __('Please enter a valid recipient email address.', 'sign-up-sheets')
            );
        }
        $recipient = sanitize_email($recipient);
        $message = isset($_POST['message']) && is_string($_POST['message'])
            ? sanitize_textarea_field(wp_unslash($_POST['message']))
            : '';

        add_filter('wp_mail_from', array($this, 'getEmailTestFrom'));
        add_filter('wp_mail_from_name', array($this, 'getEmailTestFromName'));
        $mail_result = wp_mail(
            $recipient,
            'Test Email',
            $message . "\n\n---\nThis is a test message sent from the Sign-up Sheets Help section."
        );
        remove_filter('wp_mail_from', array($this, 'getEmailTestFrom'));
        remove_filter('wp_mail_from_name', array($this, 'getEmailTestFromName'));

        if (!$mail_result) {
            global $ts_mail_errors;
            global $phpmailer;
            if (!isset($ts_mail_errors)) {
                $ts_mail_errors = array();
            }
            if (isset($phpmailer)) {
                $ts_mail_errors[] = $phpmailer->ErrorInfo;
            }
            return new WP_Error(
                Id::PREFIX . 'test_email_error',
                __('Error sending email.', 'sign-up-sheets')
                . '.. ' . implode(' --- ', $ts_mail_errors)
            );
        }

        return $mail_result;
    }

    /**
     * Get the configured default From address, sanitized.
     *
     * @return string
     */
    private function getDefaultFromAddress()
    {
        return sanitize_email(get_option('dls_sus_email_from') ?: get_bloginfo('admin_email'));
    }

    /**
     * Get From address for email test
     *
     * @return string
     */
    public function getEmailTestFrom()
    {
        if (!isset($_POST['from']) || !is_string($_POST['from'])) {
            return $this->getDefaultFromAddress();
        }
        $from = sanitize_email($_POST['from']);
        return $from !== '' ? $from : $this->getDefaultFromAddress();
    }

    /**
     * Get From Name for emails
     *
     * @return string
     */
    public function getEmailTestFromName()
    {
        return wp_specialchars_decode(get_option('blogname'), ENT_QUOTES);
    }

    /**
     * Sets proper email for bouncebacks
     *
     * @param $phpmailer
     */
    public function fixReturnPath($phpmailer)
    {
        $phpmailer->Sender = $phpmailer->From; // use the from email
    }
}
