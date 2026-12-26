<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant\Task;

defined('ABSPATH') || exit;

use MizzeySite\Assistant\OrdersOpened;
use MizzeySite\Assistant\Runner;
use MizzeySite\Assistant\Task;
use MizzeySite\Assistant\Words;
use MizzeySite\Security\Limit;
use MizzeySite\Security\LimitSettings;
use MizzeySite\Security\RequestLimits;

/**
 * "What can you do" (FR-032): the tasks this account and this key may use, which of them ask for a second yes, the
 * limits in force, and what is never done.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
final class WhatCanYouDo implements Task
{
    public function name(): string
    {
        return 'what_can_you_do';
    }

    public function kind(): string
    {
        return Task::READS;
    }

    public function permissions(): array
    {
        return [];
    }

    public function destructive(): bool
    {
        return false;
    }

    public function inputs(): array
    {
        return [];
    }

    public function before(array $input): array
    {
        return [];
    }

    public function run(array $input, string $language): array
    {
        $lines   = [Words::say('can', $language)];
        $changes = false;
        foreach (Runner::available() as $task) {
            $asks    = $task->kind() === Task::CHANGES;
            $changes = $changes || $asks;
            $lines[] = '- ' . Words::task($task->name(), $language) . ': ' . Words::about($task->name(), $language) . ($asks ? ' ' . Words::say('asks_first', $language) : '');
        }
        if (! $changes) {
            $lines[] = Words::say('only_reads', $language);
        }
        $lines[] = '';
        $lines[] = Words::say('limits', $language);
        foreach ([RequestLimits::ASSISTANT, RequestLimits::ASSISTANT_DAY] as $name) {
            $limit = LimitSettings::get($name);
            if ($limit instanceof Limit) {
                $lines[] = '- ' . self::limit($limit, $language);
            }
        }
        // Only for an account that can read orders.
        $opened = array_filter(Runner::available(), static fn (Task $task): bool => $task instanceof ShowOrder);
        $orders = $opened === [] ? [] : array_fill_keys(OrdersOpened::LIMITS, 'limit_orders') + array_fill_keys(OrdersOpened::SEARCHES, 'limit_searches');
        foreach ($orders as $name => $sentence) {
            $limit = LimitSettings::get($name);
            if ($limit instanceof Limit) {
                $lines[] = '- ' . Words::say($sentence, $language, number_format_i18n($limit->number), (int) ceil($limit->window / HOUR_IN_SECONDS));
            }
        }
        $lines[] = '';
        $lines[] = Words::say('never', $language);
        foreach (Words::NEVER as $key) {
            $lines[] = '- ' . Words::sentence($key, $language);
        }

        return ['text' => implode("\n", $lines)];
    }

    private static function limit(Limit $limit, string $language): string
    {
        $number = number_format_i18n($limit->number);
        if ($limit->window === 60) {
            return Words::say('limit_minute', $language, $number);
        }
        if ($limit->window % HOUR_IN_SECONDS === 0) {
            return Words::say('limit_hours', $language, $number, intdiv($limit->window, HOUR_IN_SECONDS));
        }

        return Words::say('limit_minutes', $language, $number, (int) ceil($limit->window / 60));
    }
}
