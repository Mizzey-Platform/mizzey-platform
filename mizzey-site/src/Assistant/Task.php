<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

/**
 * One task the connection offers. It names what it needs, and it holds that and nothing more while it runs (FR-012).
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
interface Task
{
    public const READS   = 'read';
    public const CHANGES = 'change';

    /** Lower case letters and underscores. Its words are `task_<name>` and `about_<name>` in Words. */
    public function name(): string;

    /** READS or CHANGES. */
    public function kind(): string;

    /** @return list<string> The permissions the same act needs in the admin. */
    public function permissions(): array;

    /** Whether it sends an email or cannot be undone. */
    public function destructive(): bool;

    /** @return array<string,array<string,mixed>> The inputs besides `language`, as JSON schema properties. */
    public function inputs(): array;

    /**
     * The fields a change is about to write, with their values now. Nothing is changed here.
     *
     * @param array<string,mixed> $input
     * @return list<array<string,mixed>>
     */
    public function before(array $input): array;

    /**
     * @param array<string,mixed> $input
     * @return array{text:string,orders?:list<int>,products?:list<int>,changes?:list<array<string,mixed>>}
     */
    public function run(array $input, string $language): array;
}
