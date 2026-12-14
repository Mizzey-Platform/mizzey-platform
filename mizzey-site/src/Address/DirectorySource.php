<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Address;

defined('ABSPATH') || exit;

/**
 * Where the store's address list is refreshed from (SHIP-08: the carrier behind an abstraction layer). A source answers
 * with the list in the directory's own shape (as `BostaZoningSource::normalise()` writes it), an empty list when it has
 * none, or throws a `\RuntimeException` when it could not be reached.
 */
interface DirectorySource
{
    public function id(): string;

    public function available(): bool;

    /**
     * @return array<string,array<string,mixed>> governorate code => governorate, or [] on an empty answer.
     * @throws \RuntimeException when the source could not be reached
     */
    public function fetch(): array;
}
