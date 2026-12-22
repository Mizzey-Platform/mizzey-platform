<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use Corex\Boot;
use Corex\Http\ClientAddress;
use Throwable;

/**
 * The visitor's real network address, for every per-address limit (spec 070, FR-000).
 *
 * The address comes from CoreX's `ClientAddress`, the answer its sign-in lockout uses: a forwarded header is believed
 * only from a proxy the site trusts, never as the visitor wrote it. Behind Cloudflare and Caddy, the server must pass
 * the visitor's address on (server list V-01). Until it does, PHP sees the proxy's address, or the server's own, for
 * every visitor (Caddy in Docker hands PHP a 172.x address); such an address is not real (`isReal()`), and the limits by
 * address stay off for it rather than put every shopper on one counter. The limits by account, phone and email still apply.
 *
 * An IPv6 address is counted by its /64 network, which one household or phone usually holds whole; an IPv4-mapped
 * IPv6 address is its IPv4 client.
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 1.
 */
final class VisitorAddress
{
    /**
     * The addresses that are a proxy's or the server's, never a visitor's: the loopback, and Cloudflare's published
     * ranges (https://www.cloudflare.com/ips/, read on 22 December 2026). Filterable through `mizzey_proxy_ranges`.
     */
    public const PROXY_RANGES = [
        '127.0.0.0/8',
        '::1/128',
        '173.245.48.0/20',
        '103.21.244.0/22',
        '103.22.200.0/22',
        '103.31.4.0/22',
        '141.101.64.0/18',
        '108.162.192.0/18',
        '190.93.240.0/20',
        '188.114.96.0/20',
        '197.234.240.0/22',
        '198.41.128.0/17',
        '162.158.0.0/15',
        '104.16.0.0/13',
        '104.24.0.0/14',
        '172.64.0.0/13',
        '131.0.72.0/22',
        '2400:cb00::/32',
        '2606:4700::/32',
        '2803:f800::/32',
        '2405:b500::/32',
        '2405:8100::/32',
        '2a06:98c0::/29',
        '2c0f:f248::/32',
    ];

    /** The address of the current request, or '' when it has none (WP-CLI, cron). Read when asked, never earlier. */
    public static function current(): string
    {
        if (class_exists(Boot::class) && Boot::booted()) {
            try {
                return (string) Boot::app()->container()->make(ClientAddress::class)->current();
            } catch (Throwable) {
                // Fall through to the connection address, which isReal() then judges.
            }
        }
        $address = filter_var($_SERVER['REMOTE_ADDR'] ?? '', FILTER_VALIDATE_IP);

        return $address === false ? '' : (string) $address;
    }

    /** What a per-address limit counts: an IPv4 address as it is, an IPv6 address by its /64. */
    public static function network(string $address): string
    {
        if (! str_contains($address, ':')) {
            return $address;
        }
        $packed = @inet_pton($address); // phpcs:ignore WordPress.PHP.NoSilencedErrors -- a malformed address is kept as given.
        if ($packed === false || strlen($packed) !== 16) {
            return $address;
        }
        if (substr($packed, 0, 12) === str_repeat(chr(0), 10) . str_repeat(chr(255), 2)) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return (string) inet_ntop(substr($packed, 0, 8) . str_repeat(chr(0), 8)) . '/64';
    }

    /**
     * The networks PHP's private and reserved filter lets through that are still no visitor's: carrier-grade NAT
     * (100.64.0.0/10, RFC 6598), which a provider or a container network uses inside its own walls.
     */
    public const SHARED_RANGES = ['100.64.0.0/10'];

    /** CoreX's sign-in protection settings, whose trusted proxy ranges are a proxy's, never a visitor's. */
    public const COREX_SETTINGS = 'corex_login_protection_settings';

    /**
     * Whether the address is a visitor's: a valid public address that is not a proxy's or the server's own. Private,
     * link-local, carrier-grade NAT, unique-local, unspecified and reserved addresses are not (a container network or a
     * proxy in front of PHP hands those to every request), nor are the proxy ranges: Cloudflare's, the loopback, and the
     * trusted proxy ranges set in CoreX's sign-in protection, one list (`ranges()`).
     */
    public static function isReal(string $address): bool
    {
        $address = str_contains($address, ':') && str_contains($address, '.') ? self::network($address) : $address;
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }
        foreach (self::ranges() as $range) {
            if (self::within($address, $range)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The one list of ranges that are never a visitor's: the shared ranges, the proxy ranges (filterable through
     * `mizzey_proxy_ranges`) and CoreX's trusted proxy ranges.
     *
     * @return list<string>
     */
    public static function ranges(): array
    {
        $proxies = apply_filters('mizzey_proxy_ranges', self::PROXY_RANGES);
        $corex   = get_option(self::COREX_SETTINGS, []);
        $trusted = is_array($corex) && is_array($corex['trusted_proxy_ranges'] ?? null) ? $corex['trusted_proxy_ranges'] : [];
        $ranges  = array_merge(self::SHARED_RANGES, is_array($proxies) ? $proxies : self::PROXY_RANGES, $trusted);

        return array_values(array_filter(array_map(static fn ($r) => is_string($r) ? trim($r) : '', $ranges), static fn (string $r) => $r !== ''));
    }

    private static function within(string $address, string $range): bool
    {
        [$subnet, $bits] = array_pad(explode('/', $range, 2), 2, null);
        $ip  = @inet_pton($address); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        $net = @inet_pton((string) $subnet); // phpcs:ignore WordPress.PHP.NoSilencedErrors
        if ($ip === false || $net === false || strlen($ip) !== strlen($net)) {
            return false;
        }
        $prefix = $bits === null ? strlen($ip) * 8 : max(0, min((int) $bits, strlen($ip) * 8));
        $whole  = intdiv($prefix, 8);
        if ($whole > 0 && substr($ip, 0, $whole) !== substr($net, 0, $whole)) {
            return false;
        }
        $rest = $prefix % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xff << (8 - $rest)) & 0xff;

        return (ord($ip[$whole]) & $mask) === (ord($net[$whole]) & $mask);
    }
}
