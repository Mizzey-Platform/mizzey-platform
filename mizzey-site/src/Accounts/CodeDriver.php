<?php
/** @package MizzeySite */
declare(strict_types=1);
namespace MizzeySite\Accounts;
defined('ABSPATH') || exit;

/** A code step's subject and storage. CodeStep owns the common actions and presentation state (068 FR-006/007). */
interface CodeDriver
{
    /** The address, code record, ownership and view state, or null when no step belongs to this browser/account. */
    public function step(): ?array;
    public function keep(array $step): void;
    public function send(array $step): void;
    public function verify(array $step, string $input): CodeOutcome;
    public function cancel(array $step): void;
    public function finish(array $step, CodeOutcome $outcome): void;
    public function url(array $step): string;
}
