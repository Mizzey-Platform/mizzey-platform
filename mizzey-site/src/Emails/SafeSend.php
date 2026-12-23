<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Emails;

defined('ABSPATH') || exit;

/**
 * An email that fails never stops what caused it: an order, a payment, a note, a status change, a sign-up. WooCommerce
 * holds back an Exception for some of its emails only, and a PHP Error for none. Here an email whose words cannot be
 * drawn is not sent at all, rather than sent empty, a mailer that throws answers "not sent", and either is recorded
 * where the relay's own refusals are (Transport), without the address, a link or a code.
 *
 * Register ids: NOTF-13. See specs/077-emails-invoice-as-drawn, slice 6 (S6-11).
 */
final class SafeSend
{
    /** @var \WeakMap<object, true>|null The emails whose body could not be drawn, until their send is answered. */
    private static ?\WeakMap $broken = null;

    public static function register(): void
    {
        add_filter('woocommerce_mail_callback', [self::class, 'callback'], PHP_INT_MAX, 2);
    }

    /**
     * Does the work, or records why it could not and gives $otherwise.
     *
     * @param mixed $otherwise
     * @return mixed
     */
    public static function attempt(callable $work, $otherwise = null)
    {
        try {
            return $work();
        } catch (\Throwable $why) {
            self::record($why);

            return $otherwise;
        }
    }

    /** The body of an email, or '' when it cannot be drawn: that email then does not go (callback()). */
    public static function draw(callable $body, object $email): string
    {
        self::$broken ??= new \WeakMap();
        try {
            $drawn = (string) $body();
            unset(self::$broken[$email]);

            return $drawn;
        } catch (\Throwable $why) {
            self::$broken[$email] = true;
            self::finished($email);
            self::record($why);

            return '';
        }
    }

    /**
     * WooCommerce's mail function, unable to throw into the order it is sent for.
     *
     * @param mixed $callback
     * @param mixed $email
     * @return mixed
     */
    public static function callback($callback, $email = null)
    {
        if (! is_callable($callback)) {
            return $callback;
        }

        return static function (...$mail) use ($callback, $email): bool {
            if (is_object($email) && isset(self::$broken[$email])) {
                unset(self::$broken[$email]);
                self::finished($email);

                return false;
            }
            try {
                return (bool) self::attempt(static fn () => $callback(...$mail), false);
            } finally {
                self::finished($email);
            }
        };
    }

    /**
     * WooCommerce marks an email as being sent when it is drawn, and only a mail that reaches the mailer clears the
     * mark by taking the email's plain part. Left on after a failure, the next mail of the same request took it, and
     * one customer's order went out as the plain part of another person's email.
     *
     * @param mixed $email
     */
    private static function finished($email): void
    {
        if ($email instanceof \WC_Email) {
            $email->sending = false;
        }
    }

    /** Recorded as Transport records a refused mail (it masks the addresses); a link and a code are masked here. */
    public static function record(\Throwable $why): void
    {
        $words = (string) preg_replace(['~https?://\S+~i', '/(?<!\d)\d{6}(?!\d)/'], ['[link]', '[code]'], $why->getMessage());
        Transport::failed(new \WP_Error('mizzey_mail', $words !== '' ? $words : get_class($why)));
    }
}
