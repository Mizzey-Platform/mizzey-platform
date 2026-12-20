<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * The ERP's key (S-3): the constant `MIZZEY_ERP_KEY` when the site defines it, otherwise the key staff wrote, kept
 * encrypted with sodium (secretbox, a fresh nonce each time) under a key derived from the site's salts. It is never
 * printed: the screen shows only whether one is set. A site whose salts change cannot read the old one and needs it
 * written again.
 *
 * See specs/079-erp-stock-exchange, FR-008.
 */
final class ErpKey
{
    public const CONSTANT = 'MIZZEY_ERP_KEY';
    public const OPTION   = 'mizzey_erp_key';
    private const PREFIX  = 'v1:';

    public static function fromConstant(): bool
    {
        return defined(self::CONSTANT) && is_string(constant(self::CONSTANT)) && constant(self::CONSTANT) !== '';
    }

    /** The key in clear, for the adapter only; '' when none is set or it cannot be read. */
    public static function get(): string
    {
        if (self::fromConstant()) {
            return (string) constant(self::CONSTANT);
        }
        $stored = get_option(self::OPTION, '');

        return is_string($stored) && $stored !== '' ? self::decrypt($stored, self::material()) : '';
    }

    public static function isSet(): bool
    {
        return self::get() !== '';
    }

    /** Keeps `$plain` encrypted; '' removes it. Not autoloaded. */
    public static function store(#[\SensitiveParameter] string $plain): bool
    {
        if ($plain === '') {
            return delete_option(self::OPTION);
        }

        return update_option(self::OPTION, self::encrypt($plain, self::material()), false);
    }

    public static function encrypt(#[\SensitiveParameter] string $plain, #[\SensitiveParameter] string $material): string
    {
        $key    = self::derive($material);
        $nonce  = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
        sodium_memzero($key);

        return $sealed;
    }

    /** The key in clear, or '' when `$stored` was not sealed under this material. */
    public static function decrypt(string $stored, #[\SensitiveParameter] string $material): string
    {
        if (! str_starts_with($stored, self::PREFIX)) {
            return '';
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if (! is_string($raw) || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            return '';
        }
        $key   = self::derive($material);
        $plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);
        sodium_memzero($key);

        return is_string($plain) ? $plain : '';
    }

    private static function derive(#[\SensitiveParameter] string $material): string
    {
        return sodium_crypto_generichash('mizzey-erp-key|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /** The site's salts, from wp-config: the encryption key is derived from them and never stored. */
    private static function material(): string
    {
        return wp_salt('auth') . wp_salt('secure_auth');
    }
}
