<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * The ERP's key (S-3): the constant `MIZZEY_ERP_KEY` when the site defines it, otherwise the key staff wrote, kept
 * encrypted with sodium (secretbox, a fresh nonce each time) under a key derived from the salts wp-config defines
 * (AUTH_KEY, AUTH_SALT, SECURE_AUTH_KEY, SECURE_AUTH_SALT). It is never printed: the screen shows only whether one is
 * set. A site whose salts change cannot read the old one and needs it written again. A site without those salts in
 * wp-config (WordPress would fall back to salts kept in the database, beside the sealed key) cannot store one.
 *
 * It works on PHP without the sodium extension through WordPress's polyfill, which cannot wipe memory: the derived key
 * is wiped only when the extension is loaded. Reading never fails the caller: a key that cannot be read is no key.
 *
 * See specs/079-erp-stock-exchange, FR-008.
 */
final class ErpKey
{
    public const CONSTANT = 'MIZZEY_ERP_KEY';
    public const OPTION   = 'mizzey_erp_key';
    private const PREFIX  = 'v1:';
    private const SALTS   = ['AUTH_KEY', 'AUTH_SALT', 'SECURE_AUTH_KEY', 'SECURE_AUTH_SALT'];
    private const SAMPLE  = 'put your unique phrase here';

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
        try {
            $stored   = get_option(self::OPTION, '');
            $material = self::material();

            return is_string($stored) && $stored !== '' && $material !== '' ? self::decrypt($stored, $material) : '';
        } catch (\Throwable $e) {
            self::log('warning', 'the erp key could not be read: ' . ErpAnswer::clean($e->getMessage()));

            return '';
        }
    }

    public static function isSet(): bool
    {
        return self::get() !== '';
    }

    /** Keeps `$plain` encrypted; '' removes it. Not autoloaded. False when wp-config defines no salts to seal it under. */
    public static function store(#[\SensitiveParameter] string $plain): bool
    {
        if ($plain === '') {
            return delete_option(self::OPTION);
        }
        $material = self::material();
        if ($material === '') {
            self::log('warning', 'the erp key was not stored: wp-config defines no salts to seal it under');

            return false;
        }

        return update_option(self::OPTION, self::encrypt($plain, $material), false);
    }


    public static function encrypt(#[\SensitiveParameter] string $plain, #[\SensitiveParameter] string $material): string
    {
        $key    = self::derive($material);
        $nonce  = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $sealed = self::PREFIX . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
        self::wipe($key);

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
        self::wipe($key);

        return is_string($plain) ? $plain : '';
    }

    /** Wipes `$key` where PHP can (the sodium extension); WordPress's polyfill throws instead, so it is skipped there. */
    private static function wipe(string &$key): void
    {
        if (extension_loaded('sodium')) {
            sodium_memzero($key);
        }
    }

    private static function derive(#[\SensitiveParameter] string $material): string
    {
        return sodium_crypto_generichash('mizzey-erp-key|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    /**
     * The site's salts, from wp-config only: the encryption key is derived from them and never stored. '' when one is
     * missing, empty or the sample phrase. Not wp_salt(): it falls back to salts kept in the database. The order is
     * wp_salt('auth') . wp_salt('secure_auth') when wp-config defines them, so a key stored before reads the same.
     */
    private static function material(): string
    {
        $material = '';
        foreach (self::SALTS as $name) {
            $value = defined($name) ? constant($name) : '';
            if (! is_string($value) || $value === '' || $value === self::SAMPLE) {
                return '';
            }
            $material .= $value;
        }

        return $material;
    }

    private static function log(string $level, string $line): void
    {
        ErpOutbox::log($level, $line);
    }
}
