<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

use MizzeySite\Admin\StoreSection;

use MizzeySite\Emails\StaffMail;

defined('ABSPATH') || exit;

/**
 * Who hears of the store's limits, and how (spec 070, FR-014): the people holding the roles Mizzey names on the Limits
 * screen, never a developer. Each message goes out as a CoreX notification and one staff email (StaffMail), in the manner
 * of the store's other staff alerts (ErpAlert). A message holds limit names and counts only (SC-003).
 *
 * A role that runs the store may be named and still not open the Limits screen, so the link to it goes only to people who
 * can; the others get the same figures without it. A notification goes only to people who can see CoreX's notifications,
 * and counts as told only then.
 *
 * Only roles that run the store or its settings may be named, so a shopper's role never hears of an attack. With no
 * valid role kept, the owner's role (Administrator, ROLE-08) is told.
 *
 * The notification is staff text, English only (ADM-159); the email is in its reader's language (NOTF-13). Register ids:
 * NFR-05, NFR-10. See specs/070-launch-security, slice 6, and specs/077-emails-invoice-as-drawn, slice 6 (S6-7).
 */
final class SecurityAlerts
{
    public const OPTION  = 'mizzey_security_alert_roles';
    public const DEFAULT = ['administrator'];
    /** The people told at most, so a role held by many never makes a message to all of them. */
    private const MOST = 50;
    private const TYPE = 'mizzey' . '.security';

    /** @var callable|null A stand-in for CoreX's notifications, for the tests: given the message and the people's ids, says whether it was told. */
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
     * Tells the named people. Each channel is tried apart, so either still works when the other fails, and nothing that
     * fails here is thrown: the caller learns that nobody was told and may try again.
     *
     * @param list<string> $lines The message, a paragraph each; the notification shows the first.
     * @param callable(): array<string, mixed> $facts The same for the email, asked in each reader's language (StaffWords).
     * @param string $key What this message is about; the same key is one notification.
     * @return bool whether at least one channel took it
     */
    public static function send(string $kind, string $title, array $lines, string $key, callable $facts): bool
    {
        $told  = false;
        $email = 'not sent';
        try {
            $people = self::people();
            try {
                $told = self::notify(['kind' => $kind, 'title' => $title, 'body' => $lines[0] ?? '', 'key' => $key], $people);
            } catch (\Throwable $e) {
                unset($e);
            }
            $email = self::email($people, $kind, $facts);
        } catch (\Throwable $e) {
            unset($e);
        }
        try {
            if ((! $told || $email !== 'sent') && function_exists('wc_get_logger')) {
                wc_get_logger()->warning(sprintf('security alert "%s": notification %s, email %s', $kind, $told ? 'sent' : 'not sent', $email), ['source' => 'mizzey-security']);
            }
        } catch (\Throwable $e) {
            unset($e);
        }

        return $told || $email !== 'not sent';
    }

    /**
     * One email to the people who can open the Limits screen, with its link, and one without it to the others.
     *
     * @param list<object> $people
     * @param callable(): array<string, mixed> $facts
     * @return string 'sent', 'sent to some' or 'not sent'
     */
    private static function email(array $people, string $kind, callable $facts): string
    {
        $people = array_filter($people, static fn (object $user): bool => (bool) is_email((string) $user->user_email));
        $site   = (string) get_option('admin_email', '');
        if ($people === [] && is_email($site)) { // Nobody holds the role: the site's address, as the ERP alert does.
            $user   = get_user_by('email', $site);
            $people = [(object) ['ID' => is_object($user) ? (int) $user->ID : 0, 'user_email' => $site]];
        }
        $groups = ['link' => [], 'plain' => []];
        foreach ($people as $user) {
            $groups[user_can((int) $user->ID, LimitsScreen::CAP) ? 'link' : 'plain'][] = (string) $user->user_email;
        }
        $sent = [];
        foreach (array_filter($groups) as $group => $to) {
            $url  = $group === 'link' ? self::screen() : '';
            $sent = [...$sent, ...StaffMail::deliver(array_values(array_unique($to)), $kind, static fn (): array => ['url' => $url] + $facts())];
        }
        if (! in_array(true, $sent, true)) {
            return 'not sent';
        }

        return in_array(false, $sent, true) ? 'sent to some' : 'sent';
    }

    /**
     * One CoreX notification for the people who can see CoreX's notifications; CoreX shows its link only to those who can
     * open the Limits screen.
     *
     * @param array{kind:string,title:string,body:string,key:string} $entry
     * @param list<object> $people
     */
    private static function notify(array $entry, array $people): bool
    {
        $people = array_map(static fn (object $user): int => (int) $user->ID, $people);
        $people = array_values(array_filter($people, static fn (int $id): bool => user_can($id, \Corex\Access\CorexAbility::MANAGE_NOTIFICATIONS)));
        if ($people === []) {
            return false;
        }
        if (is_callable(self::$sink)) {
            return (bool) (self::$sink)($entry, $people);
        }
        if (! class_exists('\Corex\Boot') || ! \Corex\Boot::booted() || ! class_exists('\Corex\Notifications\Notification')) {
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
            action: \Corex\Notifications\NotificationAction::to(self::TYPE . '.limits', self::screen(), LimitsScreen::CAP, __('Open the limits', 'mizzey-site')),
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
        return StoreSection::address(LimitsScreen::PAGE, 'limits');
    }
}
