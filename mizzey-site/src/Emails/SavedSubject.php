<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

use MizzeySite\Signups\Welcome;

defined('ABSPATH') || exit;

/**
 * Whether staff wrote the subject of one of WooCommerce's emails. Read from what is saved and never from the email's
 * settings in memory: WooCommerce puts its own default there, in the language of whoever asked first, so an admin who
 * works in Arabic left an Arabic default on an English order, and it read as staff's own words.
 *
 * Register ids: NOTF-13. See specs/077-emails-invoice-as-drawn, slice 6 (S6-4, S6-7).
 */
final class SavedSubject
{
    /**
     * @param string $setting The setting the subject is written in.
     * @param bool   $variant The second default of the refund (part) and the Order details (paid) emails.
     */
    public static function written(\WC_Email $email, string $setting = 'subject', bool $variant = false): bool
    {
        // A part refund changes the email's id while it is sent; its settings stay under the one it was made with.
        $key    = str_replace('customer_partially_refunded_order', 'customer_refunded_order', $email->get_option_key());
        $saved  = get_option($key, []);
        $typed  = apply_filters('woocommerce_is_email_preview', false) ? get_transient($email->plugin_id . $email->id . '_' . $setting) : false;
        $words  = trim((string) (is_string($typed) ? $typed : (is_array($saved) ? ($saved[$setting] ?? '') : '')));
        if ('' === $words) {
            return false;
        }
        foreach (['en', 'ar'] as $language) {
            if ($words === trim((string) Welcome::during($language, static fn () => $email->get_default_subject($variant)))) {
                return false;
            }
        }

        return true;
    }
}
