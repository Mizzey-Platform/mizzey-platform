<?php

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

use MizzeySite\Checkout\OrderWords;

/**
 * WooCommerce's and WordPress's own staff notices, sent as the store's staff email (StaffMail, StaffWords). Each keeps
 * what causes it, its switch, its recipients and its facts: only the look, the words and the language change.
 *
 * - WooCommerce's emails (new, cancelled and failed order, a payment method switched on, a report ready) keep their
 *   settings screen and their triggers; their template is staff.php, and they go out through StaffMail, once for each
 *   language. A subject staff typed there stays theirs.
 * - The stock notices and the notice of a held review have no template: ours goes in their place, and theirs is told
 *   not to go. A held comment that is not a product review keeps WordPress's own email.
 * - The new user and the data request have their words changed on the way out. Neither goes to a shopper's address.
 *
 * Register ids: NOTF-05, NOTF-13. See specs/077-emails-invoice-as-drawn, slice 6 (S6-6, S6-7).
 */
final class StaffNotices
{
    /** WooCommerce's email => the notice it is. */
    public const KINDS = [
        'new_order'                     => 'new-order',
        'cancelled_order'               => 'cancelled',
        'failed_order'                  => 'failed',
        'admin_payment_gateway_enabled' => 'payment-method',
        'admin_report_export_download'  => 'report',
    ];
    private const TEMPLATES = [
        'emails/admin-new-order.php', 'emails/plain/admin-new-order.php',
        'emails/admin-cancelled-order.php', 'emails/plain/admin-cancelled-order.php',
        'emails/admin-failed-order.php', 'emails/plain/admin-failed-order.php',
        'emails/admin-payment-gateway-enabled.php', 'emails/plain/admin-payment-gateway-enabled.php',
        'html-admin-report-export-download.php', 'plain-admin-report-export-download.php',
    ];

    /** @var \WeakMap<\WC_Email, array<string, mixed>>|null What WooCommerce gave an email's template last. */
    private static ?\WeakMap $given = null;
    /** @var array<string, mixed> The backorder being told, as WooCommerce describes it. */
    private static array $backorder = [];
    /** @var array<int, array{0: string, 1: string}|null> A data request's subject and body, by the request. */
    private static array $requests = [];

    public static function register(): void
    {
        add_filter('wc_get_template', [self::class, 'template'], 20, 2);
        add_filter('woocommerce_mail_callback', [self::class, 'callback'], 20, 2);
        add_filter('woocommerce_mail_style_inline_callback', [self::class, 'styles'], 10, 3);
        add_filter('woocommerce_email_get_option', [self::class, 'type'], 10, 4);
        add_filter('woocommerce_transactional_emails_for_block_editor', [self::class, 'noEditor']);
        foreach (array_keys(array_diff(self::KINDS, ['report'])) as $id) { // The report has no screen that shows its subject.
            add_filter('woocommerce_email_subject_' . $id, [self::class, 'subject'], 10, 3);
        }

        add_filter('woocommerce_should_send_low_stock_notification', static fn ($send, $id = 0) => self::stock($send, (int) $id, 'low'), PHP_INT_MAX, 2);
        add_filter('woocommerce_should_send_no_stock_notification', static fn ($send, $id = 0) => self::stock($send, (int) $id, 'no'), PHP_INT_MAX, 2);
        add_action('woocommerce_product_on_backorder_notification', [self::class, 'onBackorder'], 1);
        add_filter('woocommerce_should_send_backorder_notification', [self::class, 'backorder'], PHP_INT_MAX);

        add_filter('comment_moderation_recipients', [self::class, 'review'], PHP_INT_MAX, 2);
        add_filter('wp_send_new_user_notification_to_admin', [self::class, 'mayTellOfUser'], PHP_INT_MAX);
        add_filter('wp_new_user_notification_email_admin', [self::class, 'newUser'], PHP_INT_MAX, 2);
        add_filter('user_request_confirmed_email_to', [self::class, 'requestTo'], PHP_INT_MAX);
        add_filter('user_request_confirmed_email_subject', [self::class, 'requestSubject'], PHP_INT_MAX, 3);
        add_filter('user_request_confirmed_email_content', [self::class, 'requestContent'], PHP_INT_MAX, 2);
        add_filter('user_request_confirmed_email_headers', [self::class, 'requestHeaders'], PHP_INT_MAX, 4);
    }

    /**
     * @param mixed $located
     * @param mixed $name
     * @return mixed
     */
    public static function template($located, $name = '')
    {
        return in_array($name, self::TEMPLATES, true) ? dirname(__DIR__, 2) . '/templates/emails/staff.php' : $located;
    }

    /** The email WooCommerce asks its template for, in the language of the moment. @param array<string, mixed> $given */
    public static function render(\WC_Email $email, array $given, bool $plain): string
    {
        self::$given ??= new \WeakMap();
        self::$given[$email] = $given;
        $facts = self::now($email);

        return $plain ? StaffMail::plain($facts) : StaffMail::html($facts);
    }

    /**
     * Sends one of WooCommerce's staff emails through StaffMail, to each language once.
     *
     * @param mixed $callback
     * @param mixed $email
     * @return mixed
     */
    public static function callback($callback, $email = null)
    {
        $kind = self::kind($email);
        if ($kind === null) {
            return $callback;
        }

        return static fn ($to, $subject, $message, $headers = '', $attachments = []): bool => StaffMail::send(
            $to,
            $kind,
            static fn (): array => self::facts($email),
            SavedSubject::written($email) ? (string) $subject : '',
            $headers,
            (array) $attachments
        );
    }

    /**
     * @param mixed $subject
     * @param mixed $object
     * @param mixed $email
     * @return mixed
     */
    public static function subject($subject, $object = null, $email = null)
    {
        if (self::kind($email) === null || ! is_object($email->object) || SavedSubject::written($email)) {
            return $subject;
        }

        return SafeSend::attempt(static fn (): string => StaffMail::subject(self::now($email)), $subject);
    }

    /**
     * Our styles are already inline, and WooCommerce's inliner would undo the narrow and dark ones.
     *
     * @param mixed $callback
     * @param mixed $content
     * @param mixed $email
     * @return mixed
     */
    public static function styles($callback, $content = '', $email = null)
    {
        return self::kind($email) === null ? $callback : static fn (string $html): string => $html;
    }

    /**
     * An HTML email always has its plain part.
     *
     * @param mixed $value
     * @param mixed $email
     * @param mixed $unused
     * @param mixed $key
     * @return mixed
     */
    public static function type($value, $email = null, $unused = null, $key = '')
    {
        return $key === 'email_type' && $value === 'html' && self::kind($email) !== null ? 'multipart' : $value;
    }

    /**
     * @param mixed $ids
     * @return mixed
     */
    public static function noEditor($ids)
    {
        return is_array($ids) ? array_values(array_diff($ids, array_keys(self::KINDS))) : $ids;
    }

    /**
     * Low stock and out of stock: ours goes to WooCommerce's recipients, and WooCommerce's own does not.
     *
     * @param mixed $send
     * @return mixed
     */
    private static function stock($send, int $id, string $which)
    {
        $product = $send === false ? null : wc_get_product($id);
        if (! $product instanceof \WC_Product) {
            return $send;
        }
        if ($product->is_type('variation') && $product->get_manage_stock() === 'parent') {
            $parent  = wc_get_product($product->get_parent_id());
            $product = $parent instanceof \WC_Product ? $parent : $product;
        }
        SafeSend::attempt(static fn (): bool => StaffMail::send(
            (string) apply_filters('woocommerce_email_recipient_' . $which . '_stock', get_option('woocommerce_stock_email_recipient'), $product, null),
            $which . '-stock',
            static fn (): array => self::product($product) + ['left' => (int) $product->get_stock_quantity()]
        ));

        return false;
    }

    /** @param mixed $told */
    public static function onBackorder($told): void
    {
        self::$backorder = is_array($told) ? $told : [];
    }

    /**
     * Asked by WooCommerce once it knows that the backorder is real and its notice is switched on.
     *
     * @param mixed $send
     * @return mixed
     */
    public static function backorder($send)
    {
        [$told, self::$backorder] = [self::$backorder, []];
        $product = $told['product'] ?? null;
        $order   = $send === false || ! $product instanceof \WC_Product ? null : wc_get_order($told['order_id'] ?? 0);
        if (! $order instanceof \WC_Order) {
            return $send;
        }
        $ordered = (int) ($told['quantity'] ?? 0);
        SafeSend::attempt(static fn (): bool => StaffMail::send(
            (string) apply_filters('woocommerce_email_recipient_backorder', get_option('woocommerce_stock_email_recipient'), $told, null),
            'backorder',
            static fn (): array => self::product($product) + [
                'order'    => (string) $order->get_order_number(),
                'quantity' => $ordered - max(0, $ordered + (int) $product->get_stock_quantity()),
            ]
        ));

        return false;
    }

    /**
     * A held product review: ours goes, and WordPress then has no one to tell.
     *
     * @param mixed $people
     * @param mixed $id
     * @return mixed
     */
    public static function review($people, $id = 0)
    {
        $comment = is_array($people) && $people !== [] ? get_comment((int) $id) : null;
        if (! $comment instanceof \WP_Comment || get_post_type((int) $comment->comment_post_ID) !== 'product') {
            return $people;
        }
        SafeSend::attempt(static fn (): bool => StaffMail::send(array_map('strval', $people), 'review', static fn (): array => [
            'product'  => (string) get_the_title((int) $comment->comment_post_ID),
            'reviewer' => (string) $comment->comment_author,
            'rating'   => (int) get_comment_meta((int) $comment->comment_ID, 'rating', true),
            'review'   => (string) $comment->comment_content,
            'waiting'  => (int) get_comments(['post_type' => 'product', 'status' => 'hold', 'count' => true]),
            'url'      => admin_url('edit.php?post_type=product&page=product-reviews&comment_status=moderated'),
        ]));

        return [];
    }

    /**
     * @param mixed $send
     * @return mixed
     */
    public static function mayTellOfUser($send)
    {
        return StaffMail::staff((string) get_option('admin_email')) ? $send : false;
    }

    /**
     * @param mixed $mail
     * @param mixed $user
     * @return mixed
     */
    public static function newUser($mail, $user = null)
    {
        if (! is_array($mail) || ! $user instanceof \WP_User) {
            return $mail;
        }

        return SafeSend::attempt(static function () use ($mail, $user): array {
            [$subject, $html] = StaffMail::build('new-user', static fn (): array => [
                'username' => (string) $user->user_login,
                'email'    => (string) $user->user_email,
                'url'      => admin_url('user-edit.php?user_id=' . $user->ID),
            ], StaffMail::languageOf((string) $mail['to']));

            // WordPress puts the site's name into the subject with sprintf(), so a % in it is written twice.
            return ['subject' => str_replace('%', '%%', $subject), 'message' => $html, 'headers' => StaffMail::headers($mail['headers'] ?? '')] + $mail;
        }, $mail);
    }

    /**
     * @param mixed $to
     * @return mixed
     */
    public static function requestTo($to)
    {
        return StaffMail::staff((string) $to) ? $to : '';
    }

    /**
     * @param mixed $subject
     * @param mixed $site
     * @param mixed $data
     * @return mixed
     */
    public static function requestSubject($subject, $site = '', $data = [])
    {
        $request = is_array($data) ? ($data['request'] ?? null) : null;
        if (! is_object($request)) {
            return $subject;
        }
        self::$requests[(int) $request->ID] = SafeSend::attempt(static fn (): array => StaffMail::build('data-request', static fn (): array => [
            'request' => (string) wp_user_request_action_description((string) $request->action_name),
            'email'   => (string) $data['user_email'],
            'url'     => (string) $data['manage_url'],
        ], StaffMail::languageOf((string) $data['admin_email'])));

        return self::$requests[(int) $request->ID][0] ?? $subject;
    }

    /**
     * @param mixed $content
     * @param mixed $data
     * @return mixed
     */
    public static function requestContent($content, $data = [])
    {
        return self::$requests[(int) ($data['request']->ID ?? 0)][1] ?? $content;
    }

    /**
     * @param mixed $headers
     * @param mixed $subject
     * @param mixed $content
     * @param mixed $id
     * @return mixed
     */
    public static function requestHeaders($headers, $subject = '', $content = '', $id = 0)
    {
        return isset(self::$requests[(int) $id]) ? StaffMail::headers($headers) : $headers;
    }

    /** @param mixed $email */
    private static function kind($email): ?string
    {
        return $email instanceof \WC_Email ? self::KINDS[$email->id] ?? null : null;
    }

    /** An email's facts for the language of the moment, as WooCommerce's own screen shows it. @return array<string, mixed> */
    private static function now(\WC_Email $email): array
    {
        return ['kind' => (string) self::kind($email), 'language' => str_starts_with(determine_locale(), 'ar') ? 'ar' : 'en'] + self::facts($email);
    }

    /** @return array<string, mixed> */
    private static function facts(\WC_Email $email): array
    {
        $given = self::$given[$email] ?? [];

        return match (self::kind($email)) {
            'payment-method' => [
                'title' => (string) (is_object($email->object) && method_exists($email->object, 'get_method_title') ? $email->object->get_method_title() : ($given['gateway_title'] ?? '')),
                'when'  => time(),
                'url'   => (string) ($given['gateway_settings_url'] ?? ''),
            ],
            // WooCommerce names the report in the language it was asked in; its own word is found again in this one.
            'report'         => ['name' => (string) translate((string) ($given['report_name'] ?? ''), 'woocommerce'), 'url' => (string) ($given['download_url'] ?? '')], // phpcs:ignore WordPress.WP.I18n
            default          => self::order($email->object),
        };
    }

    /** @return array<string, mixed> */
    private static function order(\WC_Order $order): array
    {
        $skus = [];
        foreach ($order->get_items() as $item) {
            if ($item instanceof \WC_Order_Item_Product) {
                $product = $item->get_product();
                $skus[]  = $product instanceof \WC_Product ? (string) $product->get_sku() : '';
            }
        }
        $placed = $order->get_date_created();

        return [
            'customer' => trim($order->get_billing_first_name() . ' ' . $order->get_billing_last_name()),
            'email'    => (string) $order->get_billing_email(),
            'phone'    => (string) $order->get_billing_phone(),
            'skus'     => $skus,
            'method'   => OrderWords::method(wp_strip_all_tags((string) $order->get_shipping_method())),
            'placed'   => $placed ? StaffWords::at($placed->getTimestamp()) : '',
            'note'     => (string) $order->get_customer_note(),
            'url'      => (string) $order->get_edit_order_url(),
        ] + OrderConfirmed::facts($order);
    }

    /** A product as staff know it: its name in the language of the moment, its SKU and its screen. @return array<string, mixed> */
    private static function product(\WC_Product $product): array
    {
        $local = (int) apply_filters('wpml_object_id', $product->get_id(), $product->is_type('variation') ? 'product_variation' : 'product', true);
        $named = $local > 0 && $local !== $product->get_id() ? wc_get_product($local) : $product;
        $post  = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id(); // A variation has no screen of its own.

        return [
            'product' => (string) ($named instanceof \WC_Product ? $named : $product)->get_name(),
            'sku'     => (string) $product->get_sku(),
            'url'     => admin_url('post.php?post=' . $post . '&action=edit'),
        ];
    }
}
