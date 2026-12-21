<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Accounts;

defined('ABSPATH') || exit;

/**
 * The sentences under the phone field with the +20 box (C1-Components, final round of 19 December 2026), one place
 * for every form that shows the field: the checkout, Complete your profile, the Profile and the address book. Too
 * short or too long reads "Enter the 10 digits after +20."; a number that is not on a mobile network (a landline,
 * another prefix) reads "Enter a mobile number that starts with 10, 11, 12 or 15."; a number another account holds
 * reads "This number is already used by another account." The phone is for delivery and contact only, so no sentence
 * speaks of signing in with it.
 */
final class PhoneWords
{
    /** The sentence for a number the store cannot take, chosen by the rule it broke. */
    public static function refused(string $typed): string
    {
        return CustomerKey::network($typed) ? self::start() : self::digits();
    }

    /** Too short or too long. */
    public static function digits(): string
    {
        return __('Enter the 10 digits after +20.', 'mizzey-site');
    }

    /** Not 10, 11, 12 or 15 after +20. */
    public static function start(): string
    {
        return __('Enter a mobile number that starts with 10, 11, 12 or 15.', 'mizzey-site');
    }

    /** Another account holds the number. */
    public static function taken(): string
    {
        return __('This number is already used by another account.', 'mizzey-site');
    }
}
