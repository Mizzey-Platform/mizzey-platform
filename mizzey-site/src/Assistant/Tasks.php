<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

use MizzeySite\Assistant\Task\WhatCanYouDo;

/**
 * The fixed list of tasks (D-30 item 1). There is no filter on it: a task is added in this file and nowhere else.
 *
 * Each is registered as a WordPress ability, which checks its inputs. The ability is not shown in the REST API, and
 * its permission holds only while the Runner is running that very task, so nothing reaches a task past the checks.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
final class Tasks
{
    public const CATEGORY = 'mizzey-assistant';

    /** @var list<Task>|null */
    private static ?array $tasks = null;

    public static function register(): void
    {
        add_action('wp_abilities_api_categories_init', [self::class, 'category']);
        add_action('wp_abilities_api_init', [self::class, 'abilities']);
    }

    /** @return list<Task> */
    public static function all(): array
    {
        return self::$tasks ??= [new WhatCanYouDo()];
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

    public static function category(): void
    {
        if (Endpoint::on()) {
            wp_register_ability_category(self::CATEGORY, [
                'label'       => __('Mizzey assistant', 'mizzey-site'),
                'description' => __('The tasks the staff can ask an assistant to do in the store.', 'mizzey-site'),
            ]);
        }
    }

    public static function abilities(): void
    {
        if (! Endpoint::on()) {
            return;
        }
        foreach (self::all() as $task) {
            wp_register_ability(self::ability($task), [
                'label'               => Words::task($task->name(), Words::ENGLISH),
                'description'         => Words::about($task->name(), Words::ENGLISH),
                'category'            => self::CATEGORY,
                'input_schema'        => self::schema($task),
                'execute_callback'    => static fn ($input) => $task->run((array) $input, Words::language((array) $input)),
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
