<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * Wires the security baseline's site-level controls. Each control acts only through a hook and writes no setting
 * another component owns (FR-009).
 *
 * Register id: NFR-05. See specs/007-security-baseline and docs/security-baseline.md.
 */
final class Security
{
    public static function register(): void
    {
        Disclosure::register();
        XmlRpc::register();
        AccountDiscovery::register();
        ApplicationPasswords::register();
        SignInMessages::register();
        RecoveryLimiter::register();
        RefusalLog::register();
        TooManyRequests::register();
        LimitsScreen::register();
        RequestCounts::register();
        RequestLimits::register();
        CatalogueLimit::register();
        InputLengths::register();
        SecuritySummary::register();
        OrderLimits::register();
        OrderLimitsPanel::register();
        OrderLimitsPrivacy::register();
        Turnstile::register();
        SignInNetwork::register();
        ReservedUsernames::register();
        CommentSurface::register();
        TwoFactor::register();
        TwoFactorIssuer::register();
        SignupRoutes::register();
        StaffDoor::register();

        if (defined('WP_CLI') && WP_CLI) {
            \WP_CLI::add_command('mizzey security', Cli\SecurityCommand::class);
        }
    }
}
