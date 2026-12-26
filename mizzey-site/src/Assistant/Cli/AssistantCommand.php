<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant\Cli;

defined('ABSPATH') || exit;

use MizzeySite\Assistant\Endpoint;
use MizzeySite\Assistant\Keys;
use MizzeySite\Assistant\Tables;
use MizzeySite\Roles\AssistantCapability;
use WP_CLI;

/**
 * The assistant connection from the command line, until the owner's page is built.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
final class AssistantCommand
{
    /**
     * Says whether the connection is on, and which accounts may use it.
     *
     * ## EXAMPLES
     *
     *     wp mizzey assistant status
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function status(array $args, array $assoc): void
    {
        WP_CLI::line(match (true) {
            Endpoint::heldOff() => __('Off: MIZZEY_ASSISTANT_OFF is set in the configuration of the site.', 'mizzey-site'),
            Endpoint::on()      => __('On.', 'mizzey-site'),
            default             => __('Off.', 'mizzey-site'),
        });
        if (! Tables::ready()) {
            WP_CLI::warning(__('The tables of the connection are not made yet, so no call can be recorded and none is run.', 'mizzey-site'));

            return;
        }
        $rows = [];
        foreach (get_users(['role__in' => AssistantCapability::ROLES]) as $user) {
            if (AssistantCapability::holds($user)) {
                $keys = Keys::of($user->ID);
                foreach ($keys !== [] ? $keys : [null] as $key) {
                    $rows[] = [
                        'account'  => $user->user_login,
                        'approval' => $key === null ? '' : (string) $key['id'],
                        'app'      => $key === null ? '' : $key['app'],
                        'expires'  => $key === null ? '' : (string) wp_date('Y-m-d H:i', $key['expires_at']),
                        'used'     => $key === null || $key['last_used'] === 0 ? '' : (string) wp_date('Y-m-d H:i', $key['last_used']),
                    ];
                }
            }
        }
        if ($rows === []) {
            WP_CLI::line(__('No account is allowed to use it.', 'mizzey-site'));

            return;
        }
        WP_CLI\Utils\format_items('table', $rows, ['account', 'approval', 'app', 'expires', 'used']);
    }

    /**
     * Switches the connection on.
     *
     * ## EXAMPLES
     *
     *     wp mizzey assistant on
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function on(array $args, array $assoc): void
    {
        update_option(Endpoint::SWITCH, 'yes', true);
        if (Endpoint::heldOff()) {
            WP_CLI::warning(__('Saved, but MIZZEY_ASSISTANT_OFF in the configuration of the site keeps it off.', 'mizzey-site'));

            return;
        }
        WP_CLI::success(__('The assistant connection is on.', 'mizzey-site'));
    }

    /**
     * Switches the connection off. Every address of it stops answering at once.
     *
     * ## EXAMPLES
     *
     *     wp mizzey assistant off
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function off(array $args, array $assoc): void
    {
        update_option(Endpoint::SWITCH, 'no', true);
        WP_CLI::success(__('The assistant connection is off.', 'mizzey-site'));
    }

    /**
     * Allows one account to use the connection, or takes that away with its keys.
     *
     * ## OPTIONS
     *
     * <user>
     * : The login, email or number of the account.
     *
     * [--remove]
     * : Take the permission away.
     *
     * ## EXAMPLES
     *
     *     wp mizzey assistant allow manager
     *     wp mizzey assistant allow manager --remove
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function allow(array $args, array $assoc): void
    {
        $user = self::user($args);
        if (isset($assoc['remove'])) {
            AssistantCapability::remove($user);
            Keys::removeAll($user->ID);
            WP_CLI::success(__('The account can no longer use the connection, and its keys are removed.', 'mizzey-site'));

            return;
        }
        if (! AssistantCapability::allow($user)) {
            WP_CLI::error(__('Only an administrator or a shop manager can be allowed.', 'mizzey-site'));
        }
        WP_CLI::success(__('The account can use the connection once its two-step sign-in is set up.', 'mizzey-site'));
    }

    /**
     * Makes a test key and prints it once. It only reads, ends after 24 hours, and is refused in production.
     *
     * ## OPTIONS
     *
     * <user>
     * : The login, email or number of the account.
     *
     * ## EXAMPLES
     *
     *     wp mizzey assistant key manager
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function key(array $args, array $assoc): void
    {
        $made = Keys::test(self::user($args));
        if (isset($made['refused'])) {
            WP_CLI::error(match ($made['refused']) {
                'production' => __('Test keys are not made on the live site.', 'mizzey-site'),
                'permission' => __('Allow the account first: wp mizzey assistant allow.', 'mizzey-site'),
                'too_many'   => __('The account has five keys already. Remove one first: wp mizzey assistant revoke.', 'mizzey-site'),
                default      => __('The key could not be saved.', 'mizzey-site'),
            });
        }
        WP_CLI::line($made['key']);
        WP_CLI::success(__('This key is shown once. It only reads, and it ends after 24 hours.', 'mizzey-site'));
    }

    /**
     * Removes the keys of an account, or one of them.
     *
     * ## OPTIONS
     *
     * <user>
     * : The login, email or number of the account.
     *
     * [--approval=<id>]
     * : Only this one, by its number in `wp mizzey assistant status`.
     *
     * ## EXAMPLES
     *
     *     wp mizzey assistant revoke manager
     *     wp mizzey assistant revoke manager --approval=12
     *
     * @param list<string>          $args
     * @param array<string, string> $assoc
     */
    public function revoke(array $args, array $assoc): void
    {
        $user = self::user($args);
        $gone = isset($assoc['approval']) ? (int) Keys::remove($user->ID, (int) $assoc['approval']) : Keys::removeAll($user->ID);
        if ($gone === 0) {
            WP_CLI::error(__('The account has no such key.', 'mizzey-site'));
        }
        /* translators: %d: how many keys. */
        WP_CLI::success(sprintf(_n('%d key removed.', '%d keys removed.', $gone, 'mizzey-site'), $gone));
    }

    /** @param list<string> $args */
    private static function user(array $args): \WP_User
    {
        $typed = (string) ($args[0] ?? '');
        $user  = ctype_digit($typed) ? get_userdata((int) $typed) : (get_user_by('login', $typed) ?: get_user_by('email', $typed));
        if (! $user instanceof \WP_User) {
            WP_CLI::error(__('There is no such account.', 'mizzey-site'));
        }

        return $user;
    }
}
