<?php
/**
 * Mizzey: the page a shopper reads when PHP fails (spec 066). The release places this file at
 * wp-content/php-error.php, and WordPress's fatal error handler loads it, inside its own method, instead of its own
 * message.
 *
 * A storefront page is answered by MizzeySite\Storefront\ErrorPage, which needs no database and no theme. The
 * administration, the sign-in page and every request a program makes (REST, Ajax, cron) keep WordPress's own answer, and
 * so does everything when this plugin's file is missing.
 *
 * @package MizzeySite
 */

defined('ABSPATH') || exit;

$mizzey_error_page = WP_CONTENT_DIR . '/plugins/mizzey-site/src/Storefront/ErrorPage.php';
if (is_readable($mizzey_error_page)) {
    require_once $mizzey_error_page;
}
if (class_exists('MizzeySite\\Storefront\\ErrorPage', false) && MizzeySite\Storefront\ErrorPage::answers()) {
    MizzeySite\Storefront\ErrorPage::send();
} elseif (isset($this) && method_exists($this, 'display_default_error_template')) {
    $this->display_default_error_template($error, $handled);
}
