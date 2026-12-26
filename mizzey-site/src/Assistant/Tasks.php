<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

use MizzeySite\Assistant\Task\FindOrders;
use MizzeySite\Assistant\Task\OrdersNeedingAction;
use MizzeySite\Assistant\Task\ShowOrder;
use MizzeySite\Assistant\Task\WhatCanYouDo;

/**
 * The fixed list of tasks (D-30 item 1). There is no filter on it: a task is added in this file and nowhere else.
 *
 * Each is registered as a WordPress ability, which checks its inputs, and only inside a request that calls a task
 * (open()): WordPress shows the categories it knows to every signed-in visitor. The ability is not shown in the REST
 * API, and its permission holds only while the Runner is running that very task, so nothing reaches a task past the
 * checks.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
final class Tasks
{
    public const CATEGORY = 'mizzey-assistant';

    /** @var list<Task>|null */
    private static ?array $tasks = null;

    /** @return list<Task> */
    public static function all(): array
    {
        return self::$tasks ??= [new WhatCanYouDo(), new FindOrders(), new ShowOrder(), new OrdersNeedingAction()];
    }

    public static function find(string $name): ?Task
    {
        foreach (self::all() as $task) {
            if ($task->name() === $name) {
                return $task;
            }
        }

        return null;
    }

    /**
     * Registers the tasks for the rest of this request. On the registries themselves: WordPress's functions for it work
     * only during its two events, which are for every request.
     */
    public static function open(): void
    {
        $abilities  = \WP_Abilities_Registry::get_instance();
        $categories = \WP_Ability_Categories_Registry::get_instance();
        if ($abilities === null || $categories === null) {
            return;
        }
        if (! $categories->is_registered(self::CATEGORY)) {
            $categories->register(self::CATEGORY, [
                'label'       => __('Mizzey assistant', 'mizzey-site'),
                'description' => __('The tasks the staff can ask an assistant to do in the store.', 'mizzey-site'),
            ]);
        }
        foreach (self::all() as $task) {
            if ($abilities->is_registered(self::ability($task))) {
                continue;
            }
            $abilities->register(self::ability($task), [
                'label'               => Words::task($task->name(), Words::ENGLISH),
                'description'         => Words::about($task->name(), Words::ENGLISH),
                'category'            => self::CATEGORY,
                'input_schema'        => self::schema($task),
                'execute_callback'    => static function ($input) use ($task) {
                    try {
                        return $task->run((array) $input, Words::language((array) $input));
                    } catch (\Throwable $error) {
                        Runner::broke($error);
                        throw $error;
                    }
                },
                'permission_callback' => static fn (): bool => Runner::running($task),
                'meta'                => [
                    'show_in_rest' => false,
                    'annotations'  => ['readonly' => $task->kind() === Task::READS, 'destructive' => $task->destructive()],
                ],
            ]);
        }
    }

    public static function ability(Task $task): string
    {
        return self::CATEGORY . '/' . str_replace('_', '-', $task->name());
    }

    /** @return array<string,mixed> */
    public static function schema(Task $task): array
    {
        return [
            'type'                 => 'object',
            'properties'           => $task->inputs() + [
                'language' => ['type' => 'string', 'enum' => Words::LANGUAGES, 'description' => __('The language of the answer: en for English (when left out), ar for Arabic.', 'mizzey-site')],
            ],
            'additionalProperties' => false,
        ];
    }

    /**
     * The task as the protocol lists it.
     *
     * @return array<string,mixed>
     */
    public static function tool(Task $task): array
    {
        return [
            'name'        => $task->name(),
            'title'       => Words::task($task->name(), Words::ENGLISH),
            'description' => Words::about($task->name(), Words::ENGLISH),
            'inputSchema' => self::schema($task),
            'annotations' => $task->kind() === Task::READS ? ['readOnlyHint' => true] : ['destructiveHint' => $task->destructive()],
        ];
    }
}
