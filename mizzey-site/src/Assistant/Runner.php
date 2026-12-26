<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

use MizzeySite\Roles\AssistantCapability;
use MizzeySite\Security\Limiter;
use MizzeySite\Security\RequestLimits;
use MizzeySite\Security\StaffActivityLog;
use MizzeySite\Security\TwoFactor;
use MizzeySite\Security\WindowCounter;
use Throwable;

/**
 * Everything around a task: the limits, the account, the task's own permission, the record, and the narrowing.
 *
 * The account is judged at every call and before the task is looked up (refusal()), so an account that may not use the
 * connection learns nothing of what it offers. While the task runs the account holds only the permissions the task
 * names, and gets the rest back whatever happens. The row is written first: with no row, no task runs.
 *
 * What went wrong inside a task reaches neither the caller nor the log: both get the reference, and the log the kind
 * of error, because an error's own message can hold a path, a query or a customer's data.
 *
 * Register id: D-30. See specs/065-assistant-connection, FR-011, FR-012, FR-038, FR-039 and FR-043.
 */
final class Runner
{
    /** The longest answer, in characters. */
    public const ANSWER = 60000;

    /** The seconds a task may take. */
    public const SECONDS = 15;

    private static ?Task $running = null;

    /** The class of the error the running task broke with. */
    private static ?string $broke = null;

    /** @var list<Task> */
    private static array $available = [];

    /**
     * Counts the call and judges the account; null when the call may go on.
     *
     * @return array{outcome:string,reason:string,wait:int}|null
     */
    public static function refusal(\WP_User $user): ?array
    {
        foreach ([RequestLimits::ASSISTANT, RequestLimits::ASSISTANT_DAY] as $name) {
            $verdict = Limiter::attempt($name, (string) $user->ID);
            if (! $verdict->allowed) {
                return ['outcome' => Record::LIMIT, 'reason' => $name, 'wait' => $verdict->retryAfter];
            }
        }
        if (! AssistantCapability::holds($user)) {
            return ['outcome' => Record::PERMISSION, 'reason' => 'permission', 'wait' => 0];
        }
        if (! TwoFactor::finished($user)) {
            return ['outcome' => Record::PERMISSION, 'reason' => 'second_step', 'wait' => 0];
        }

        return null;
    }

    /**
     * Records a refusal and answers its reference; null when the same one was recorded in this window. One account has
     * one row for a limit until the limit opens again, and one row and one line in the staff log an hour for a
     * permission, so asking again and again fills neither (FR-040).
     *
     * @param array{id:int,user_id:int,app:string,reads_only:int} $approval
     * @param array{outcome:string,reason:string,wait:int}        $refusal
     * @param string              $asked What was asked for: a task, or a method of the protocol.
     * @param array<string,mixed> $kept
     */
    public static function refused(\WP_User $user, array $approval, array $refusal, string $asked, ?Task $task = null, array $kept = []): ?string
    {
        $now    = time();
        $window = 'assistant_' . $user->ID . '_' . $refusal['reason'] . ($task === null ? '' : '_' . $task->name());
        if (! WindowCounter::claim($window, $now, $now + ($refusal['wait'] > 0 ? $refusal['wait'] : HOUR_IN_SECONDS))) {
            return null;
        }
        $reference = Record::open($approval, $asked, $task === null ? '' : $task->kind(), $kept, [], $refusal['outcome'], $refusal['reason']);
        if ($refusal['outcome'] === Record::PERMISSION) {
            StaffActivityLog::assistantRefused($user, Record::task($asked), $refusal['reason'], (string) $reference);
        }

        return $reference;
    }

    /**
     * @param array{outcome:string,reason:string,wait:int} $refusal
     */
    public static function sentence(array $refusal, string $language): string
    {
        if ($refusal['outcome'] === Record::LIMIT) {
            return $refusal['wait'] > 120
                ? Words::say('wait_minutes', $language, (int) ceil($refusal['wait'] / 60))
                : Words::say('wait_seconds', $language, $refusal['wait']);
        }

        return $refusal['reason'] === 'second_step' ? Words::say('second_step', $language) : Words::say('not_allowed', $language);
    }

    /**
     * The tasks an account may use with this approval.
     *
     * @param array{id:int,user_id:int,app:string,reads_only:int} $approval
     * @return list<Task>
     */
    public static function tasks(\WP_User $user, array $approval): array
    {
        return array_values(array_filter(
            Tasks::all(),
            static fn (Task $task): bool => self::permitted($user, $task) && ($approval['reads_only'] !== 1 || $task->kind() === Task::READS),
        ));
    }

    /** @return list<Task> The tasks of the account whose call is running, worked out before it was narrowed. */
    public static function available(): array
    {
        return self::$available;
    }

    /** Called by the ability as its task breaks: WordPress answers one code of its own for every exception. */
    public static function broke(Throwable $error): void
    {
        self::$broke = $error::class;
    }

    public static function running(Task $task): bool
    {
        return self::$running === $task;
    }

    /**
     * One call of a task, recorded whatever becomes of it.
     *
     * @param array{id:int,user_id:int,app:string,reads_only:int}       $approval
     * @param array<string,mixed>                                       $input
     * @param array{outcome:string,reason:string,wait:int}|null         $refusal What refusal() answered for this call.
     * @return array{text:string,error:bool,unknown:bool}
     */
    public static function call(\WP_User $user, array $approval, string $name, array $input, ?array $refusal): array
    {
        $language = Words::language($input);
        if ($refusal !== null) {
            return self::answer(self::sentence($refusal, $language), $language, self::refused($user, $approval, $refusal, $name), true);
        }
        $task = Tasks::find($name);
        if ($task === null) {
            $reference = Record::open($approval, $name, '', [], [], Record::OUTSIDE, 'no_such_task');

            return ['unknown' => true] + self::answer(Words::say('outside', $language), $language, $reference, true);
        }
        $kept   = array_intersect_key($input, Tasks::schema($task)['properties']);
        $brief  = Record::brief($kept);
        $refuse = static fn (string $outcome, string $reason, string $sentence): array => self::answer($sentence, $language, Record::open($approval, $task->name(), $task->kind(), $brief, [], $outcome, $reason), true);
        if (! self::permitted($user, $task)) {
            $reference = self::refused($user, $approval, ['outcome' => Record::PERMISSION, 'reason' => 'task_permission', 'wait' => 0], $task->name(), $task, $brief);

            return self::answer(Words::say('task_permission', $language), $language, $reference, true);
        }
        if ($approval['reads_only'] === 1 && $task->kind() !== Task::READS) {
            return $refuse(Record::RULE, 'reads_only', Words::say('reads_only', $language));
        }
        Tasks::open();
        $ability = wp_get_ability(Tasks::ability($task));
        if ($ability === null) {
            return $refuse(Record::FAILED, 'not_registered', Words::say('failed', $language));
        }
        if (is_wp_error($ability->validate_input($input))) {
            return $refuse(Record::RULE, 'input', Words::say('input', $language));
        }

        return self::run($user, $approval, $task, $ability, $input, $kept, $language);
    }

    /**
     * @param array{id:int,user_id:int,app:string,reads_only:int} $approval
     * @param array<string,mixed> $input
     * @param array<string,mixed> $kept
     * @return array{text:string,error:bool,unknown:bool}
     */
    private static function run(\WP_User $user, array $approval, Task $task, \WP_Ability $ability, array $input, array $kept, string $language): array
    {
        $reference = null;
        $before    = get_current_user_id();
        $names     = array_flip($task->permissions());
        $narrow    = static fn ($all, $caps = [], $args = [], $who = null) => $who instanceof \WP_User && $who->ID === $user->ID ? array_intersect_key((array) $all, $names) : $all;
        $seconds   = (int) ini_get('max_execution_time');

        self::$available = self::tasks($user, $approval);
        // Whatever a task prints is no part of the answer.
        ob_start();
        $level = ob_get_level();
        try {
            // Narrowed first: what runs when the account becomes the current one has no more than the task either.
            add_filter('user_has_cap', $narrow, PHP_INT_MAX, 4);
            wp_set_current_user($user->ID);
            self::$running = $task;
            set_time_limit(self::SECONDS);
            $reference = Record::open($approval, $task->name(), $task->kind(), $kept, $task->before($input));
            if ($reference === null) {
                return self::answer(Words::say('not_recorded', $language), $language, null, true);
            }
            $done = $ability->execute($input);
            if (! is_array($done)) {
                return self::failed($approval, $task, $kept, $reference, self::$broke ?? (is_wp_error($done) ? (string) $done->get_error_code() : 'no_answer'), $language);
            }
            // A task may refuse what it was asked: its answer then names the outcome and the reason for the row.
            $outcome = (string) ($done['outcome'] ?? Record::DONE);
            if (! Record::close($reference, $outcome, (string) ($done['reason'] ?? ''), $done)) {
                self::log('row not completed', $reference);
            }

            return self::answer((string) ($done['text'] ?? ''), $language, $reference, $outcome !== Record::DONE);
        } catch (Throwable $error) {
            return self::failed($approval, $task, $kept, $reference, $error::class, $language);
        } finally {
            remove_filter('user_has_cap', $narrow, PHP_INT_MAX);
            self::$running   = null;
            self::$broke     = null;
            self::$available = [];
            wp_set_current_user($before);
            while (ob_get_level() >= $level) {
                ob_end_clean();
            }
            set_time_limit($seconds);
        }
    }

    /**
     * A task that broke: its row says so, and stays "not finished" if even that cannot be written.
     *
     * @param array{id:int,user_id:int,app:string,reads_only:int} $approval
     * @param array<string,mixed> $kept
     * @return array{text:string,error:bool,unknown:bool}
     */
    private static function failed(array $approval, Task $task, array $kept, ?string $reference, string $kind, string $language): array
    {
        if ($reference === null) {
            $reference = Record::open($approval, $task->name(), $task->kind(), $kept, [], Record::FAILED, 'error');
        } else {
            Record::close($reference, Record::FAILED, 'error');
        }
        self::log('task failed: ' . preg_replace('/[^A-Za-z0-9_\\\\]/', '', $kind), (string) $reference);

        return self::answer(Words::say($task->kind() === Task::READS ? 'failed' : 'failed_change', $language), $language, $reference, true);
    }

    private static function permitted(\WP_User $user, Task $task): bool
    {
        foreach ($task->permissions() as $permission) {
            if (! user_can($user, $permission)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{text:string,error:bool,unknown:bool} The words, cut to size, with the reference last. */
    private static function answer(string $text, string $language, ?string $reference, bool $error): array
    {
        $end  = $reference === null ? '' : "\n\n" . Words::say('reference', $language, $reference);
        $room = self::ANSWER - mb_strlen($end);
        if (mb_strlen($text) > $room) {
            $cut  = "\n" . Words::say('cut', $language);
            $text = mb_substr($text, 0, $room - mb_strlen($cut)) . $cut;
        }

        return ['text' => $text . $end, 'error' => $error, 'unknown' => false];
    }

    private static function log(string $what, string $reference): void
    {
        wc_get_logger()->error('assistant: ' . $what . ': ' . $reference, ['source' => 'mizzey-assistant']);
    }
}
