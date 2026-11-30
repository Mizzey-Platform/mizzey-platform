<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Signups;

defined('ABSPATH') || exit;

/**
 * The sign-up list in WordPress's personal data tools (Tools, Export Personal Data and Erase Personal Data), and so
 * also in what SecondRelease\PrivacyRequests runs, which applies the same filters.
 *
 * The export gives the record of the address. The erasure removes the row, its queued welcome and the counter kept for
 * the address, under the record's lock, so no welcome is being sent while it goes; its leave token then answers as an
 * unknown one. The network address's counter is not keyed to the email and expires by itself. The messages an
 * exception carries name no address: they may be logged.
 *
 * Register id: HOME-09. See specs/066-stage-2-shop-front, slice 5.
 */
final class SignupPrivacy
{
    public const KEY = 'mizzey-signups';

    public static function register(): void
    {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'exporters']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'erasers']);
    }

    /**
     * @param mixed $exporters
     * @return mixed
     */
    public static function exporters($exporters)
    {
        if (is_array($exporters)) {
            $exporters[self::KEY] = ['exporter_friendly_name' => __('Home page sign-up', 'mizzey-site'), 'callback' => [self::class, 'export']];
        }

        return $exporters;
    }

    /**
     * @param mixed $erasers
     * @return mixed
     */
    public static function erasers($erasers)
    {
        if (is_array($erasers)) {
            $erasers[self::KEY] = ['eraser_friendly_name' => __('Home page sign-up', 'mizzey-site'), 'callback' => [self::class, 'erase']];
        }

        return $erasers;
    }

    /**
     * @param mixed $email
     * @return array{data:list<array<string,mixed>>,done:bool}
     */
    public static function export($email): array
    {
        $record = self::find((string) $email);
        if ($record === null) {
            return ['data' => [], 'done' => true];
        }
        $agreed = (int) $record['consent'] === 1;
        $rows   = [
            [__('Email address', 'mizzey-site'), $record['email']],
            [__('Language', 'mizzey-site'), strtoupper((string) $record['language'])],
            [__('Where it signed up', 'mizzey-site'), $record['source']],
            [__('Signed up', 'mizzey-site'), self::date($record['created_at'])],
            [__('Status', 'mizzey-site'), $record['status'] === SignupStore::LEFT ? __('Left', 'mizzey-site') : __('Subscribed', 'mizzey-site')],
            [__('Left the list', 'mizzey-site'), self::date($record['left_at'])],
            [__('News and offers', 'mizzey-site'), $agreed ? __('Yes', 'mizzey-site') : __('No', 'mizzey-site')],
            [__('Version of the words agreed to', 'mizzey-site'), $record['consent_version']],
            [__('Agreed', 'mizzey-site'), self::date($record['consent_at'])],
            [__('Welcome email sent', 'mizzey-site'), self::date($record['welcomed_at'])],
        ];
        $data = [];
        foreach ($rows as [$name, $value]) {
            if ((string) $value !== '') {
                $data[] = ['name' => $name, 'value' => (string) $value];
            }
        }

        return [
            'data' => [[
                'group_id'    => self::KEY,
                'group_label' => __('Home page sign-up', 'mizzey-site'),
                'item_id'     => self::KEY . '-' . (int) $record['id'],
                'data'        => $data,
            ]],
            'done' => true,
        ];
    }

    /**
     * @param mixed $email
     * @return array{items_removed:bool,items_retained:bool,messages:list<string>,done:bool}
     */
    public static function erase($email): array
    {
        $email  = SignupService::normalise((string) $email);
        $record = self::find($email);
        $free   = true;
        if ($record !== null) {
            $id   = (int) $record['id'];
            $free = Welcome::locked($id, Welcome::LOCK_WAIT, static function () use ($id): void {
                Welcome::drop($id);
                try {
                    SignupStore::delete($id);
                } catch (SignupStoreError) {
                    throw new \RuntimeException('the sign-up could not be erased');
                }
            });
        }
        if ($free) {
            SignupService::forgetEmail($email);
        }

        return [
            'items_removed'  => $record !== null && $free,
            'items_retained' => ! $free,
            'messages'       => $free ? [] : [__('The welcome email of this sign-up is being sent just now. Please run the erasure again in a minute.', 'mizzey-site')],
            'done'           => true,
        ];
    }

    /** @return array<string,mixed>|null */
    private static function find(string $email): ?array
    {
        try {
            return SignupStore::find(SignupService::normalise($email));
        } catch (SignupStoreError) {
            throw new \RuntimeException('the sign-up list could not be read');
        }
    }

    private static function date(mixed $utc): string
    {
        return is_string($utc) && $utc !== '' ? (string) wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) strtotime($utc . ' UTC')) : '';
    }
}
