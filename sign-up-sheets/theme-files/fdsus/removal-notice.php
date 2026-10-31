<?php

/**
 * Standalone template for a single-message notice screen (e.g. sign-up
 * removal confirmation/result pages).
 *
 * This template can be overridden by copying it to yourtheme/fdsus/removal-notice.php
 *
 * @package     FetchDesigns
 * @subpackage  Sign_Up_Sheets
 * @see         https://www.fetchdesigns.com/sign-up-sheets-pro-overriding-templates-in-your-theme/
 * @since       2.4.0 (plugin version)
 * @version     1.0.1 (template file version)
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/** @var array $args */
/** @var string $heading */
/** @var string $message already escaped */
/** @var string $tone empty for plain content, or 'error' | 'warn' | 'info' | 'success' for a status outcome */
/** @var array $actions [['label' => string, 'url' => string], ...] */
extract($args);

// Not enqueued by default: registered in main.php but only auto-enqueued on
// a Sheet page or shortcode render, neither of which this standalone page
// is. Pulls in the same dlsntc-* notice styling fdsus_notice() renders into.
wp_enqueue_style(\FDSUS\Id::PREFIX . '-style');
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html($heading); ?> &mdash; <?php bloginfo('name'); ?></title>
<?php wp_head(); ?>
<style>
    .fdsus-removal-page{max-width:38em;margin:4rem auto;padding:0 1.5rem}
    .fdsus-removal-page h1{font-size:1.5em;line-height:1.3;margin:0 0 1rem}
    .fdsus-removal-page .button{display:inline-block;margin-top:.5rem;padding:.6em 1.2em;border-radius:4px;background:#222;color:#fff;text-decoration:none}
    .fdsus-removal-page .fdsus-removal-page-back{margin-top:2rem;font-size:.9em}
</style>
</head>
<body <?php body_class('fdsus-removal-page'); ?>>

<main class="fdsus-removal-page">
    <h1><?php echo esc_html($heading); ?></h1>
    <?php if (!empty($message)) : ?>
        <?php if (!empty($tone)) : ?>
            <?php fdsus_notice($tone, $message); ?>
        <?php else : ?>
            <p><?php echo wp_kses_post($message); ?></p>
        <?php endif; ?>
    <?php endif; ?>
    <?php foreach ((array) $actions as $action) : ?>
        <a href="<?php echo esc_url($action['url']); ?>" class="button"><?php echo esc_html($action['label']); ?></a>
    <?php endforeach; ?>
    <p class="fdsus-removal-page-back"><a href="<?php echo esc_url(home_url('/')); ?>">&larr; <?php esc_html_e('Back to site', 'sign-up-sheets-pro'); ?></a></p>
</main>

<?php wp_footer(); ?>
</body>
</html>
