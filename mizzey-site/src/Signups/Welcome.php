<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Signups;

defined('ABSPATH') || exit;

/**
 * The one email a sign-up gets: a short welcome that confirms it and carries the leave link, in the language the
 * visitor signed up in. It is a WooCommerce email (WelcomeEmail), listed with the store's other customer emails, so it
 * leaves through the store's sender and the transactional relay (specs/045) like every other customer email.
 *
 * It is queued with WooCommerce's Action Scheduler, so the sign-up's answer does not wait for the mail server, which
 * narrows the difference in timing between a new address and one already on the list (it does not remove every
 * difference: a new address is written, a known one only read). It is sent once per subscription, under a MySQL named
 * lock per record, with one pending action per record.
 *
 * A send the mail server refuses fails its queued action and is tried again by itself: DELAYS after each failure, and
 * after the last one a line in the store's log, without the address. A repeat sign-up after that starts the tries again.
 * Nothing is sent to an address that left, was erased or was welcomed already. While staff have the email switched off
 * nothing is sent either; when they switch it on, the welcomes still owed from the last OWED_FOR are queued.
 *
 * At most CEILING welcomes leave in an hour (filter `mizzey_signup_welcome_ceiling`): past it a welcome is scheduled
 * an hour later, so a flood of sign-ups cannot turn the store's sender into a source of mass mail.
 *
 * Register id: HOME-09. See specs/066-stage-2-shop-front, slice 5.
 */
final class Welcome
{
    public const HOOK  = 'mizzey_signup_welcome';
    public const GROUP = 'mizzey-signup';
    public const OWED  = 'mizzey_signup_welcome_owed';
    public const EMAIL = 'MizzeySite_Signup_Welcome';
    public const ID    = 'mizzey_signup_welcome';

    /** Seconds before the next try, after the first, second, third and fourth failure; none after the fifth. */
    public const DELAYS = [600, 3600, 21600, 86400];

    /** How far back welcomes are still owed when staff switch the email on: seven days, in seconds. */
    public const OWED_FOR = 604800;

    /** How many owed welcomes one action queues. */
    public const OWED_BATCH = 100;

    /** Seconds a change of a record waits for another to end: none of them sends anything. */
    public const CHANGE_WAIT = 5;

    /** Seconds a send or an erasure waits for the record's lock. */
    public const LOCK_WAIT = 10;

    /** Welcomes sent in any hour, at most. */
    public const CEILING = 200;

    public static function register(): void
    {
        add_filter('woocommerce_email_classes', [self::class, 'email']);
        add_action(self::HOOK, [self::class, 'send'], 10, 1);
        add_action(self::OWED, [self::class, 'queueOwed'], 10, 1);
        add_action('update_option_woocommerce_' . self::ID . '_settings', [self::class, 'switched'], 10, 2);
    }

    /**
     * @param mixed $emails
     * @return mixed
     */
    public static function email($emails)
    {
        if (is_array($emails) && class_exists('\WC_Email')) {
            require_once __DIR__ . '/WelcomeEmail.php';
            $emails[self::EMAIL] = new WelcomeEmail();
        }

        return $emails;
    }

    /**
     * Queues a record's welcome, its tries starting again, unless one is queued or being sent already. Never waits for
     * a send that is running: that send, or the retry it schedules, is the one.
     */
    public static function queue(int $id): void
    {
        if (! function_exists('as_enqueue_async_action')) {
            self::send($id);

            return;
        }
        self::changing($id, static fn () => self::locked($id, 0, static function () use ($id): void {
            if (! as_has_scheduled_action(self::HOOK, [$id], self::GROUP)) {
                self::enqueue($id);
            }
        }));
    }

    /**
     * Queues the welcome of an address back after leaving, unless one is pending; for a caller that holds the record's
     * changes. A send that is running now may have found it left, so it is never the one this relies on; nothing is sent
     * twice, for each try looks again.
     */
    public static function requeue(int $id): void
    {
        if (! function_exists('as_enqueue_async_action')) {
            self::send($id);
        } elseif (self::pending($id) === []) {
            self::enqueue($id);
        }
    }

    private static function enqueue(int $id): void
    {
        SignupStore::update($id, ['welcome_tries' => 0, 'welcome_due' => current_time('mysql', true)]);
        as_enqueue_async_action(self::HOOK, [$id], self::GROUP);
    }

    /** @return array<int,\ActionScheduler_Action> The record's pending action, if it has one. */
    private static function pending(int $id): array
    {
        return as_get_scheduled_actions(['hook' => self::HOOK, 'args' => [$id], 'group' => self::GROUP, 'status' => \ActionScheduler_Store::STATUS_PENDING, 'per_page' => 1]);
    }

    /** Takes a record's pending actions off the queue: it left, or it was erased. */
    public static function drop(int $id): void
    {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::HOOK, [$id], self::GROUP);
        }
    }

    /**
     * Staff saved the email's settings: switched on again, what is owed is queued, in the background.
     *
     * @param mixed $before
     * @param mixed $after
     */
    public static function switched($before, $after): void
    {
        $was = is_array($before) ? ($before['enabled'] ?? 'yes') : 'yes';
        $is  = is_array($after) ? ($after['enabled'] ?? 'yes') : 'yes';
        if ($was !== 'yes' && $is === 'yes' && function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(self::OWED, [], self::GROUP);
        }
    }

    /**
     * Queues the welcomes still owed from the last OWED_FOR, OWED_BATCH at a time; the next part is its own action, kept
     * before this one is done, so a part that is stopped does not stop the rest.
     *
     * @param mixed $after The last record done.
     */
    public static function queueOwed($after = 0): void
    {
        if (! self::on()) {
            return;
        }
        $ids = SignupStore::owedSince(time() - self::OWED_FOR, (int) $after, self::OWED_BATCH);
        if (count($ids) === self::OWED_BATCH && function_exists('as_enqueue_async_action')) {
            as_enqueue_async_action(self::OWED, [max($ids)], self::GROUP);
        }
        foreach ($ids as $id) {
            try {
                self::queue($id);
            } catch (SignupStoreError) {
                continue; // Being changed at this moment, or refused: the others are queued all the same.
            }
        }
    }

    /** The wait before the next try, after so many failures; null after the last. */
    public static function delay(int $failures): ?int
    {
        return self::DELAYS[$failures - 1] ?? null;
    }

    /**
     * What became of a record's welcome: sent, left, off, again (a retry is queued), waiting (queued) or failed (none
     * is queued: the last try failed, or it was owed too long when staff switched the email on).
     *
     * @param array<string,mixed> $record
     */
    public static function state(array $record, bool $on): string
    {
        return match (true) {
            ($record['welcomed_at'] ?? null) !== null => 'sent',
            $record['status'] === SignupStore::LEFT   => 'left',
            ! $on                                     => 'off',
            ($record['welcome_due'] ?? null) === null => 'failed',
            (int) ($record['welcome_tries'] ?? 0) > 0 => 'again',
            default                                   => 'waiting',
        };
    }

    /** Whether the site sends the welcome: staff have not switched the email off. The same for every address. */
    public static function on(): bool
    {
        return self::mail()?->is_enabled() ?? false;
    }

    /** The store's welcome email, with its settings. */
    private static function mail(): ?WelcomeEmail
    {
        $email = function_exists('WC') ? WC()->mailer()->get_emails()[self::EMAIL] ?? null : null;

        return $email instanceof WelcomeEmail ? $email : null;
    }

    /** The hourly ceiling, filterable; never below zero. */
    public static function ceiling(): int
    {
        return max(0, (int) apply_filters('mizzey_signup_welcome_ceiling', self::CEILING));
    }

    /**
     * @param mixed $id
     * @throws \RuntimeException When the mail server refuses it, so the queued action is marked failed.
     */
    public static function send($id): void
    {
        $id = (int) $id;
        // A lock another run holds: that run sends it, or schedules its retry.
        self::locked($id, self::LOCK_WAIT, static fn () => self::attempt($id));
    }

    /** One try, under the record's lock. */
    private static function attempt(int $id): void
    {
        $record = SignupStore::byId($id);
        if ($record === null || $record['status'] !== SignupStore::SUBSCRIBED || $record['welcomed_at'] !== null) {
            return;
        }
        $email = self::mail();
        if ($email === null || ! $email->is_enabled()) {
            SignupStore::update($id, ['welcome_due' => null]); // Switched off by staff: it stays owed.

            return;
        }
        if (SignupStore::welcomedSince(time() - HOUR_IN_SECONDS) >= self::ceiling()) {
            SignupStore::update($id, ['welcome_due' => self::later($id, HOUR_IN_SECONDS)]);

            return;
        }
        try {
            $sent = self::during((string) $record['language'], static fn (): bool => $email->trigger($record));
        } catch (\Throwable) {
            $sent = false; // Its message may carry the address, so it goes no further.
        }
        if ($sent) {
            SignupStore::update($id, ['welcomed_at' => current_time('mysql', true), 'welcome_due' => null]);

            return;
        }
        $failures = (int) $record['welcome_tries'] + 1;
        $delay    = self::delay($failures);
        SignupStore::update($id, ['welcome_tries' => $failures, 'welcome_due' => $delay === null ? null : self::later($id, $delay)]);
        if ($delay === null && function_exists('wc_get_logger')) {
            wc_get_logger()->error(sprintf('The welcome of sign-up %d was refused by the mail server %d times and is not tried again.', $id, $failures), ['source' => SignupService::LOG]);
        }
        throw new \RuntimeException(implode(' ', ['the mail server did not accept the welcome of sign-up', (string) $id]));
    }

    /** Schedules the record's one pending action, unless it has one; when that is due, as the record keeps it. */
    private static function later(int $id, int $seconds): ?string
    {
        if (! function_exists('as_schedule_single_action')) {
            return null;
        }
        // Pending only: the action running now is this one.
        $pending = self::pending($id);
        $when    = time() + $seconds;
        if ($pending === []) {
            as_schedule_single_action($when, self::HOOK, [$id], self::GROUP);
        } else {
            $when = (int) (reset($pending)->get_schedule()->get_date()?->getTimestamp() ?? time());
        }

        return SignupStore::time($when);
    }

    /**
     * Runs a change of a record's state with the change of its queue, one at a time for each record. Not the lock a send
     * holds: a sign-up or a leave never waits for the mail server.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws SignupStoreError When the record's other change does not end in time.
     */
    public static function changing(int $id, callable $work)
    {
        $out = null;
        $ran = self::under('signup_change_', $id, self::CHANGE_WAIT, static function () use ($work, &$out): void {
            $out = $work();
        });
        if (! $ran) {
            throw new SignupStoreError('the record was being changed by another request');
        }

        return $out;
    }

    /**
     * Runs work under the record's lock, the one a send holds. False, and nothing run, when it is not free in time.
     *
     * @param callable(): mixed $work
     */
    public static function locked(int $id, int $wait, callable $work): bool
    {
        return self::under('signup_welcome_', $id, $wait, $work);
    }

    /** @param callable(): mixed $work */
    private static function under(string $name, int $id, int $wait, callable $work): bool
    {
        global $wpdb;
        $lock = substr('mz_' . $wpdb->prefix . $name . $id, 0, 64);
        if ((int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $lock, $wait)) !== 1) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            return false;
        }
        try {
            $work();

            return true;
        } finally {
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $lock)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        }
    }

    /**
     * Runs work in a language: WPML's language and the WordPress locale switched before it and restored after
     * (as Emails\OrderLanguage does for an order).
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    public static function during(string $language, callable $work)
    {
        $locale = (string) (((array) apply_filters('wpml_active_languages', null, ['skip_missing' => 0]))[$language]['default_locale'] ?? '');
        if ($language !== '') {
            do_action('wpml_switch_language', $language);
        }
        $switched = $locale !== '' && switch_to_locale($locale);
        \MizzeySite\Emails\OrderLanguage::calendar();
        try {
            return $work();
        } finally {
            if ($switched) {
                restore_previous_locale();
            }
            if ($language !== '') {
                // Null gives our switch back, as Emails\OrderLanguage says why; naming the language found adds another.
                do_action('wpml_switch_language', null);
            }
        }
    }
}
