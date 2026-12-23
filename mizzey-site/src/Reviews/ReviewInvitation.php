<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Reviews;

use MizzeySite\Emails\OrderUpdates;
use MizzeySite\Emails\SafeSend;
use MizzeySite\Orders\StatusModel;

defined('ABSPATH') || exit;

/**
 * A delivered order triggers a review invitation (REV-05, NOTF-06's invitation): when an order first enters a status
 * of the Delivered set (StatusModel: Completed, COD Collected), the invitation email is sent once, in the order's
 * language (WPML's order language, switched for the email's text). A guest purchaser receives it too; it makes no one
 * eligible to review (D-17). Since specs/077 slice 2 it is the Delivered email (OrderUpdates): one per order, left to
 * WooCommerce's completed email while that is on, and sent without the review block to a customer who opted out.
 *
 * Register ids: REV-05. See specs/020-reviews.
 */
final class ReviewInvitation
{
    public const SENT = '_mizzey_review_invited';

    public static function register(): void
    {
        add_filter('woocommerce_email_classes', [self::class, 'email']);
        foreach (StatusModel::DELIVERED as $status) {
            add_action('woocommerce_order_status_' . $status, [self::class, 'delivered'], 20, 2);
        }
    }

    /**
     * @param mixed $emails
     * @return mixed
     */
    public static function email($emails)
    {
        if (is_array($emails) && class_exists('\WC_Email')) {
            require_once __DIR__ . '/ReviewInvitationEmail.php';
            $emails['MizzeySite_Review_Invitation'] = new ReviewInvitationEmail();
        }

        return $emails;
    }

    /**
     * @param mixed $orderId
     * @param mixed $order
     */
    public static function delivered($orderId, $order = null): void
    {
        global $wpdb;
        $id = $order instanceof \WC_Order ? $order->get_id() : (int) $orderId;
        // One invitation even when two requests deliver the order at once: the check, the sending and the mark under a
        // MySQL named lock per order, the order read afresh inside it.
        $lock = substr('mz_' . $wpdb->prefix . 'review_invite_' . $id, 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $lock)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return;
        }
        try {
            self::send($id);
        } catch (\Throwable $why) {
            SafeSend::record($why); // The order goes on (specs/077 slice 6).
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    private static function send(int $id): void
    {
        // The mark is read from the database under the lock, not from a cache: another request may have sent the
        // invitation while this one waited with the order already loaded.
        // One Delivered email per order (specs/077 slice 2): none when the completed email or an earlier invitation
        // already went. Both marks are written once the email has gone (OrderUpdates::delivered()). A customer who
        // turned invitations off (specs/047), or a store with the invitation off, still gets it at cash collected,
        // without the review block.
        if (StoredOrderMeta::get($id, self::SENT) !== '' || StoredOrderMeta::get($id, OrderUpdates::DELIVERED_SENT) !== '') {
            return;
        }
        $order = wc_get_order($id);
        if (! $order instanceof \WC_Order || ! OrderUpdates::deliveredGoes(false, (string) $order->get_meta(OrderUpdates::DELIVERED_SENT))) {
            return;
        }
        if (! OrderUpdates::invitationPathSends($order->get_status(), self::completedEmailCarriesIt(), OrderUpdates::invitationOn())) {
            return; // WooCommerce's completed email is the Delivered email and carries the review ask.
        }
        $email = WC()->mailer()->get_emails()['MizzeySite_Review_Invitation'] ?? null;
        if (! $email instanceof ReviewInvitationEmail) {
            return;
        }
        $language = (string) $order->get_meta('wpml_language');
        $current  = (string) apply_filters('wpml_current_language', null);
        $locale   = (string) (((array) apply_filters('wpml_active_languages', null))[$language]['default_locale'] ?? '');
        if ($language !== '') {
            do_action('wpml_switch_language', $language);
        }
        $switched = $locale !== '' && switch_to_locale($locale);
        try {
            $email->trigger($order, StatusModel::COD_COLLECTED === $order->get_status());
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
            if ($language !== '') {
                do_action('wpml_switch_language', $current !== '' ? $current : null);
            }
        }
    }

    /** True when WooCommerce's completed-order email is on: it is drawn as Delivered with the review ask (OrderUpdates). */
    private static function completedEmailCarriesIt(): bool
    {
        $email = WC()->mailer()->get_emails()['WC_Email_Customer_Completed_Order'] ?? null;

        return $email instanceof \WC_Email && $email->is_enabled();
    }
}
