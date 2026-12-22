<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

/**
 * Who hears of the store's limits, and how (spec 070, FR-014): the people holding the roles Mizzey names on the Limits
 * screen, never a developer. Each message goes out as a CoreX notification and one plain email, in the manner of the
 * store's other staff alerts (ErpAlert). A message holds limit names and counts only (SC-003).
 *
 * Only roles that run the store or its settings may be named, so a shopper's role never hears of an attack. With no
 * valid role kept, the owner's role (Administrator, ROLE-08) is told.
 *
 * Staff text, English only (ADM-159). Register ids: NFR-05, NFR-10. See specs/070-launch-security, slice 6.
 */
final class SecurityAlerts
{
    public const OPTION  = 'mizzey_security_alert_roles';
    public const DEFAULT = ['administrator'];
    /** The people told at most, so a role held by many never makes a message to all of them. */
    private const MOST = 50;
    private const TYPE = 'mizzey' . '.security';

    /** @var callable|null A stand-in for CoreX's notifications, for the tests: given the message, says whether it was told. */
    public static $sink = null;

    /**
     * The roles the store may name: those that manage the shop or the site.
     *
     * @return array<string,string> role => its name
     */
    public static function offered(): array
    {
        $offered = [];
        foreach (wp_roles()->roles as $role => $details) {
            $can = (array) ($details['capabilities'] ?? []);
            if (! empty($can['manage_options']) || ! empty($can['manage_woocommerce'])) {
                $offered[(string) $role] = translate_user_role((string) ($details['name'] ?? $role));
            }
        }

        return $offered;
    }

    /** @return list<string> */
    public static function roles(): array
    {
        $kept = self::valid(get_option(self::OPTION, []));

        return $kept !== [] ? $kept : self::DEFAULT;
    }

    /** Keeps the roles a form sent; none, or none the store may name, returns to the owner's role. */
    public static function save(mixed $posted): void
    {
        $roles = self::valid($posted);
        if ($roles === [] || $roles === self::DEFAULT) {
            delete_option(self::OPTION);

            return;
        }
        update_option(self::OPTION, $roles, false);
    }

    /** @return list<object> each with ID and user_email */
    public static function people(): array
    {
        return array_values(get_users([
            'role__in' => self::roles(),
            'number'   => self::MOST,
            'orderby'  => 'ID',
            'fields'   => ['ID', 'user_email'],
        ]));
    }

    /**
     * Tells the named people. Each channel is tried apart, so either still works when the other fails.
     *
     * @param list<string> $lines The message, a paragraph each; the notification shows the first.
     * @param string $key What this message is about; the same key is one notification.
     * @return bool whether at least one channel took it
     */
    public static function send(string $kind, string $title, array $lines, string $key): bool
    {
        $people  = self::people();
        $told    = false;
        $emailed = false;
        try {
            $entry = ['kind' => $kind, 'title' => $title, 'body' => $lines[0] ?? '', 'key' => $key];
            $told  = self::notify($entry, array_map(static fn (object $user): int => (int) $user->ID, $people));
        } catch (\Throwable $e) {
            unset($e);
        }
        try {
            $to = array_map(static fn (object $user): string => (string) $user->user_email, $people);
            $to = array_values(array_unique(array_filter($to, static fn (string $address): bool => (bool) is_email($address))));
            if ($to === [] && is_email((string) get_option('admin_email', ''))) {
                $to = [(string) get_option('admin_email', '')]; // Nobody holds the role: the site's address, as the ERP alert does.
            }
            /* translators: %s: link to the Limits screen. */
            $lines[] = sprintf(__('Details: %s', 'mizzey-site'), self::screen());
            $emailed = $to !== [] && (bool) wp_mail($to, $title, implode("\n\n", $lines));
        } catch (\Throwable $e) {
            unset($e);
        }
        if ((! $told || ! $emailed) && function_exists('wc_get_logger')) {
            wc_get_logger()->warning(sprintf('security alert "%s": notification %s, email %s', $kind, $told ? 'sent' : 'not sent', $emailed ? 'sent' : 'not sent'), ['source' => 'mizzey-security']);
        }

        return $told || $emailed;
    }

    /**
     * @param array{kind:string,title:string,body:string,key:string} $entry
     * @param list<int> $people
     */
    private static function notify(array $entry, array $people): bool
    {
        if (is_callable(self::$sink)) {
            return (bool) (self::$sink)($entry);
        }
        if ($people === [] || ! class_exists('\Corex\Boot') || ! \Corex\Boot::booted() || ! class_exists('\Corex\Notifications\Notification')) {
            return false;
        }
        \Corex\Boot::app()->container()->make(\Corex\Notifications\NotificationService::class)->publish(\Corex\Notifications\Notification::create(
            type: self::TYPE . '.' . $entry['kind'],
            category: \Corex\Notifications\NotificationCategory::SECURITY,
            severity: \Corex\Notifications\NotificationSeverity::WARNING,
            sourceModule: 'operations',
            titleKey: self::TYPE . '.' . $entry['kind'] . '.title',
            messageKey: self::TYPE . '.' . $entry['kind'] . '.body',
            rendered: ['title' => $entry['title'], 'body' => $entry['body']],
            dedupKey: self::TYPE . '|' . md5($entry['kind'] . '|' . $entry['key']),
            recipient: \Corex\Notifications\NotificationRecipient::forUsers($people),
            occurredAt: new \DateTimeImmutable('now'),
            sourceType: 'mizzey_security',
            sourceId: $entry['key'],
            action: \Corex\Notifications\NotificationAction::to(self::TYPE . '.limits', self::screen(), null, __('Open the limits', 'mizzey-site')),
        ));

        return true;
    }

    /** @return list<string> */
    private static function valid(mixed $roles): array
    {
        $roles = array_filter(is_array($roles) ? $roles : [], 'is_string');

        return array_values(array_intersect(array_map('strval', array_keys(self::offered())), $roles));
    }

    private static function screen(): string
    {
        return admin_url('admin.php?page=' . LimitsScreen::PAGE);
    }
}
