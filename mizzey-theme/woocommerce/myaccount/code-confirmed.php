<?php

/**
 * The confirmed moment of Create an account (specs/068, slice 4, FR-002), shown once on the signed-in account page in
 * place of WooCommerce's my-account.php, right after the right code: the seal is pressed on the member card, the
 * card glides to the top and Complete your profile rises under it (the owner's ruling of 13 December 2026; nothing
 * moves under reduced motion). Save and continue or Skip for now goes on to the page the visitor came from, else My account (CompleteProfile). MizzeySite\Theme\Account\confirmed_template() picks it.
 *
 * Register ids: AUTH-05, AUTH-08. See specs/068-email-code-sign-in, slice 4.
 *
 * @package MizzeySite
 */

declare(strict_types=1);

use function MizzeySite\Theme\Account\confirmed_card;

defined('ABSPATH') || exit;

// The moment once, right after the code; again after a refused Complete your profile, with the values typed.
$mizzey_moment = class_exists(MizzeySite\Accounts\CodeStep::class) ? MizzeySite\Accounts\CodeStep::confirmed() : null;
if (null === $mizzey_moment && class_exists(MizzeySite\Accounts\CompleteProfile::class)) {
    $mizzey_moment = MizzeySite\Accounts\CompleteProfile::moment();
}
if (null === $mizzey_moment) {
    return;
}
echo confirmed_card($mizzey_moment); // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
