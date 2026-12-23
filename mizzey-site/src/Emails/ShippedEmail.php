<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * The Shipped email (NOTF-04): a WooCommerce email, listed with the store's other emails, sent to the order's billing
 * email when the order first enters Shipped (the status model of specs/010), in the order's language, with
 * the carrier and the tracking number. Those come from the order's shipment (`Shipped::shipment()`): the carrier
 * integration or staff supply them. When they are not known yet, the email says the tracking details follow, and the
 * same email, sent as a follow-up (`trigger($order, true)`), brings them once they are.
 *
 * Register ids: NOTF-04. See specs/021-emails.
 */
final class ShippedEmail extends \WC_Email
{
    use LanguageWords;

    public const ID = 'mizzey_customer_shipped';

    /** True while the email is the follow-up with the tracking details. */
    private bool $followUp = false;

    public function __construct()
    {
        $this->id             = self::ID;
        $this->customer_email = true;
        $this->title          = __('Order shipped', 'mizzey-site');
        $this->description    = __('Sent to the customer when the order is handed to the carrier, with the carrier and the tracking number.', 'mizzey-site');
        $this->placeholders   = ['{order_number}' => ''];
        parent::__construct();
    }

    public function get_default_subject(): string
    {
        return OrderSubjects::line('shipped', '{order_number}');
    }

    public function get_default_heading(): string
    {
        return __('Your order has shipped', 'mizzey-site');
    }

    /** A subject staff set goes through WooCommerce's own path; the default follows the language of the moment. */
    public function get_subject()
    {
        if ($this->followUp) {
            return apply_filters('woocommerce_email_subject_' . $this->id, $this->format_string(OrderSubjects::line('tracking', '{order_number}')), $this->object, $this);
        }
        $own = $this->ownWords('subject');
        if ($own !== null) {
            return $own;
        }

        return apply_filters('woocommerce_email_subject_' . $this->id, $this->format_string($this->get_default_subject()), $this->object, $this);
    }

    public function get_heading()
    {
        if ($this->followUp) {
            return apply_filters('woocommerce_email_heading_' . $this->id, $this->format_string(__('Your tracking details', 'mizzey-site')), $this->object, $this);
        }
        $own = $this->ownWords('heading');
        if ($own !== null) {
            return $own;
        }

        return apply_filters('woocommerce_email_heading_' . $this->id, $this->format_string($this->get_default_heading()), $this->object, $this);
    }

    /** The language is the order's, set by Shipped before sending; not the site's, as WC_Email would set. */
    public function setup_locale()
    {
    }

    public function restore_locale()
    {
    }

    public function trigger(\WC_Order $order, bool $followUp = false): bool
    {
        $this->followUp                       = $followUp;
        $this->object                         = $order;
        $this->recipient                      = $order->get_billing_email();
        $this->placeholders['{order_number}'] = $order->get_order_number();

        return $this->is_enabled() && $this->get_recipient() !== ''
            && (bool) $this->send($this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments());
    }

    /** The message as Email-Shipped draws it: On its way, or the follow-up with the tracking details (specs/077 slice 2). */
    public function get_content_html(): string
    {
        return $this->body(false);
    }

    public function get_content_plain(): string
    {
        return $this->body(true);
    }

    private function body(bool $plain): string
    {
        $order = $this->object;

        return $order instanceof \WC_Order ? SafeSend::draw(fn (): string => OrderUpdates::render($order, $this->followUp ? 'tracking' : 'shipped', $plain), $this) : '';
    }
}
