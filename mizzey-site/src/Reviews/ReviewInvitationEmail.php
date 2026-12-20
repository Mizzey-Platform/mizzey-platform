<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Reviews;

use MizzeySite\Emails\OrderUpdates;

defined('ABSPATH') || exit;

/**
 * The review invitation: a WooCommerce email, listed with the store's other emails (WooCommerce, Settings, Emails),
 * where staff switch it on or off and edit its subject and heading. Sent to the order's billing email once its
 * delivery is confirmed (ReviewInvitation), in the order's language, linking each product's reviews in that language.
 * The invitation makes no one eligible to review (D-17); the shared email layout is PRE-03b's.
 *
 * Register ids: REV-05. See specs/020-reviews.
 */
final class ReviewInvitationEmail extends \WC_Email
{
    use \MizzeySite\Emails\LanguageWords;

    public const ID = 'mizzey_review_invitation';

    public function __construct()
    {
        $this->id             = self::ID;
        $this->customer_email = true;
        $this->title          = __('Review invitation', 'mizzey-site');
        $this->description    = __('Sent to the customer once an order is delivered, inviting a review of its products.', 'mizzey-site');
        $this->placeholders   = ['{order_number}' => ''];
        parent::__construct();
    }

    public function get_default_subject(): string
    {
        return __('How was your order #{order_number}?', 'mizzey-site');
    }

    public function get_default_heading(): string
    {
        return __('Tell us what you think', 'mizzey-site');
    }

    /**
     * The subject staff set, or the default in the language of the moment: WC_Email fixes its defaults when it builds
     * its settings form, before the order's language is switched to.
     */
    public function get_subject()
    {
        // Without the review ask (opted out, the invitation off, or nothing published to review) it is the Delivered
        // email alone, so its subject is Delivered's, not the invitation's question.
        if ($this->object instanceof \WC_Order && [] === OrderUpdates::reviews($this->object)) {
            return apply_filters('woocommerce_email_subject_' . $this->id, $this->format_string(__('Your order #{order_number} was delivered', 'mizzey-site')), $this->object, $this);
        }
        $own = $this->ownWords('subject');
        if ($own !== null) {
            return $own;
        }

        return apply_filters('woocommerce_email_subject_' . $this->id, $this->format_string($this->get_default_subject()), $this->object, $this);
    }

    public function get_heading()
    {
        $own = $this->ownWords('heading');
        if ($own !== null) {
            return $own;
        }

        return apply_filters('woocommerce_email_heading_' . $this->id, $this->format_string($this->get_default_heading()), $this->object, $this);
    }

    /** The language is the order's, set by ReviewInvitation before sending; not the site's, as WC_Email would set. */
    public function setup_locale()
    {
    }

    public function restore_locale()
    {
    }

    /**
     * Sends the invitation for the order; false when it is switched off or has no one to go to. $delivered sends it as
     * the order's Delivered email even while the invitation is off (cash collected): then it carries no review ask.
     */
    public function trigger(\WC_Order $order, bool $delivered = false): bool
    {
        $this->setup_locale();
        $this->object                         = $order;
        $this->recipient                      = $order->get_billing_email();
        $this->placeholders['{order_number}'] = $order->get_order_number();
        $sent = ($delivered || $this->is_enabled()) && $this->get_recipient() !== '' && $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
        $this->restore_locale();

        return (bool) $sent;
    }

    /** The invitation is the Delivered email with its review ask, as Email-Delivered draws it (specs/077 slice 2). */
    public function get_content_html(): string
    {
        return $this->object instanceof \WC_Order ? OrderUpdates::render($this->object, 'delivered', false) : '';
    }

    public function get_content_plain(): string
    {
        return $this->object instanceof \WC_Order ? OrderUpdates::render($this->object, 'delivered', true) : '';
    }

    /**
     * Each product of the order, by its name in the order's language, with the address of its reviews in that language.
     *
     * @param mixed $order
     * @return list<array{0:string,1:string,2:string}> Name, address and picture, one per product.
     */
    public static function links($order): array
    {
        if (! $order instanceof \WC_Order) {
            return [];
        }
        $language = (string) $order->get_meta('wpml_language');
        $links    = [];
        foreach ($order->get_items() as $item) {
            if (! $item instanceof \WC_Order_Item_Product) {
                continue;
            }
            $id      = (int) apply_filters('wpml_object_id', (int) $item->get_product_id(), 'product', true, $language !== '' ? $language : null);
            $product = wc_get_product($id);
            if ($product instanceof \WC_Product && $product->get_status() === 'publish' && ! isset($links[$id])) {
                $url        = (string) apply_filters('wpml_permalink', get_permalink($id), $language !== '' ? $language : null);
                $image      = $product->get_image_id() ? (string) wp_get_attachment_image_url((int) $product->get_image_id(), 'woocommerce_thumbnail') : '';
                $links[$id] = [$product->get_name(), $url . '#reviews', $image];
            }
        }

        return array_values($links);
    }
}
