<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Security;

defined('ABSPATH') || exit;

use WP_Error;
use WP_HTTP_Response;
use WP_REST_Response;

/**
 * The answer to a request a limit refused: HTTP 429 with a Retry-After header in seconds, and the limit's sentence for
 * the shopper (spec 070, FR-005 "HTTP 429 with Retry-After"). One form for each way a request arrives: a REST route
 * (a response, or an error a route or a `rest_pre_dispatch` filter returns) and WordPress's AJAX. There is no page
 * form: a shopper never sees a bare error page (no stopgap look); a limit on a page waits for a drawn 429 page or the
 * drawn notice (slice 4).
 *
 * Register id: NFR-05. See specs/070-launch-security, slice 1.
 */
final class TooManyRequests
{
    public const CODE   = 'mizzey_limited';
    public const STATUS = 429;

    public static function register(): void
    {
        add_filter('rest_post_dispatch', [self::class, 'header'], 10, 1);
    }

    /** The REST answer, ready to return from a route or from `rest_pre_dispatch`. */
    public static function response(LimitVerdict $verdict): WP_REST_Response
    {
        return new WP_REST_Response(
            ['code' => self::CODE, 'message' => $verdict->message, 'data' => ['status' => self::STATUS, 'retry_after' => $verdict->retryAfter]],
            self::STATUS,
            self::headers($verdict),
        );
    }

    /** The same answer as an error, for a permission callback or a validation step; `header()` adds Retry-After. */
    public static function error(LimitVerdict $verdict): WP_Error
    {
        return new WP_Error(self::CODE, $verdict->message, ['status' => self::STATUS, 'retry_after' => $verdict->retryAfter]);
    }

    /**
     * Adds Retry-After to a REST response built from `error()`.
     *
     * @param mixed $response
     * @return mixed
     */
    public static function header($response)
    {
        if (! $response instanceof WP_HTTP_Response || $response->get_status() !== self::STATUS) {
            return $response;
        }
        $data = $response->get_data();
        if (is_array($data) && in_array($data['code'] ?? '', [self::CODE, OrderLimits::LIMITED], true) && isset($data['data']['retry_after']) && ! isset($response->get_headers()['Retry-After'])) {
            $response->header('Retry-After', (string) max(1, (int) $data['data']['retry_after']));
        }

        return $response;
    }

    /** The answer to WordPress's AJAX; ends the request. */
    public static function ajax(LimitVerdict $verdict): void
    {
        if (! headers_sent()) {
            nocache_headers();
            foreach (self::headers($verdict) as $name => $value) {
                header($name . ': ' . $value);
            }
        }
        wp_send_json_error(['code' => self::CODE, 'message' => $verdict->message, 'retry_after' => $verdict->retryAfter], self::STATUS);
    }

    /**
     * The headers a refused request carries besides the no-cache ones.
     *
     * @return array<string,string>
     */
    public static function headers(LimitVerdict $verdict): array
    {
        return ['Retry-After' => (string) max(1, $verdict->retryAfter)];
    }
}
