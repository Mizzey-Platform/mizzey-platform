<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Assistant;

defined('ABSPATH') || exit;

use MizzeySite\Security\Limiter;
use MizzeySite\Security\RequestLimits;
use MizzeySite\Security\StaffActivityLog;
use MizzeySite\Security\WindowCounter;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The one address of the assistant connection: `POST /wp-json/mizzey/v1/assistant`, the Model Context Protocol over
 * plain JSON, with no event stream and no session (FR-001, FR-002).
 *
 * Off by default (FR-004). While it is off the route is not registered at all, so WordPress answers as it does for an
 * address that does not exist; MIZZEY_ASSISTANT_OFF in the site's configuration keeps it off whatever is saved.
 *
 * The key is read from this request's own header, here and nowhere else, so it signs in no other route (FR-010). In
 * order: the method, HTTPS, the size, the Origin, the key, then the account at every call (Runner), then the message.
 *
 * Three revisions are spoken: 2025-06-18 and 2025-11-25, which open with `initialize`, and 2026-07-28, which has no
 * opening and names its revision and its method in every request's headers.
 *
 * Register id: D-30. See specs/065-assistant-connection, slice 1.
 */
final class Endpoint
{
    public const SWITCH = 'mizzey_assistant_on';
    public const SPACE  = 'mizzey/v1';
    public const ROUTE  = '/assistant';

    /** The most bytes a request may have. */
    public const BYTES = 65536;

    public const MODERN = '2026-07-28';
    public const LEGACY = ['2025-11-25', '2025-06-18'];

    /** The apps' own sites, which may name themselves in Origin besides the store. */
    public const ORIGINS = ['https://claude.ai', 'https://claude.com', 'https://chatgpt.com'];

    private const META = 'io.modelcontextprotocol/';

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function on(): bool
    {
        return ! self::heldOff() && get_option(self::SWITCH, 'no') === 'yes';
    }

    /** Whether the site's configuration keeps it off. */
    public static function heldOff(): bool
    {
        return defined('MIZZEY_ASSISTANT_OFF') && (bool) constant('MIZZEY_ASSISTANT_OFF');
    }

    public static function routes(): void
    {
        if (! self::on()) {
            return;
        }
        register_rest_route(self::SPACE, self::ROUTE, [
            'methods'             => 'GET,POST,PUT,PATCH,DELETE', // All but POST are answered 405 in handle().
            'callback'            => [self::class, 'handle'],
            // The account is judged in handle(), by its key: no one is signed in to WordPress here.
            'permission_callback' => '__return_true',
            'show_in_index'       => false,
        ]);
        add_filter('rest_pre_dispatch', [self::class, 'broken'], 10, 3);
    }

    /**
     * WordPress answers broken JSON itself, before any route is asked, so a request with no key would be told of its
     * JSON. Here such a request takes the same steps as every other.
     *
     * @param mixed $result
     * @param mixed $server
     * @return mixed
     */
    public static function broken($result, $server, WP_REST_Request $request)
    {
        if ($result !== null || $request->get_method() !== 'POST' || strcasecmp($request->get_route(), '/' . self::SPACE . self::ROUTE) !== 0) {
            return $result;
        }
        json_decode((string) $request->get_body(), true);

        return json_last_error() === JSON_ERROR_NONE ? $result : self::handle($request);
    }

    public static function handle(WP_REST_Request $request): WP_REST_Response
    {
        try {
            $response = self::on() ? self::answer($request) : new WP_REST_Response(['code' => 'rest_no_route', 'message' => __('No route was found matching the URL and request method.', 'mizzey-site'), 'data' => ['status' => 404]], 404);
        } catch (Throwable $error) {
            // The error's own message may hold a path or a query: only its kind is logged, and none of it is told.
            wc_get_logger()->error('assistant: request not answered: ' . $error::class, ['source' => 'mizzey-assistant']);
            $response = self::error(500, -32603, 'internal');
        }
        $response->header('Cache-Control', 'no-store');

        return $response;
    }

    private static function answer(WP_REST_Request $request): WP_REST_Response
    {
        if ($request->get_method() !== 'POST') {
            $response = self::error(405, -32600, 'only_post');
            $response->header('Allow', 'POST');

            return $response;
        }
        if (! is_ssl() && wp_get_environment_type() !== 'local') {
            return self::error(403, -32600, 'https');
        }
        $body = (string) $request->get_body();
        if (strlen($body) > self::BYTES) {
            return self::error(413, -32600, 'too_large');
        }
        if (! self::origin($request->get_header('origin'))) {
            return self::error(403, -32600, 'origin');
        }
        if (preg_match('~^application/json\s*(?:;|$)~i', (string) $request->get_header('content-type')) !== 1) {
            return self::error(415, -32600, 'json');
        }

        $key   = preg_match('/^Bearer\s+(\S+)\s*$/i', (string) $request->get_header('authorization'), $match) === 1 ? $match[1] : '';
        $check = $key === '' ? ['approval' => null, 'reason' => '', 'user_id' => 0] : Keys::check($key);
        $user  = $check['approval'] === null ? false : get_userdata($check['approval']['user_id']);
        if ($check['approval'] === null || ! $user instanceof \WP_User) {
            return self::noKey($key !== '', $check['reason'] !== '' ? $check['reason'] : 'no_account', $check['user_id']);
        }

        $refusal = Runner::refusal($user);
        $refuse  = static function (string $asked, $id) use ($user, $check, $refusal): WP_REST_Response {
            Runner::refused($user, $check['approval'], $refusal, $asked);

            return self::refused($refusal, $id);
        };
        $message = self::message($body);
        $wrong   = $message instanceof WP_REST_Response ? $message : self::revision($request, $message);
        if ($wrong instanceof WP_REST_Response) {
            return $refusal === null ? $wrong : $refuse(is_array($message) ? $message['method'] : 'message', null);
        }
        $id     = $message['id'] ?? null;
        $params = $message['params'] ?? [];
        $modern = $request->get_header('mcp-protocol-version') === self::MODERN;
        if ($refusal !== null && ($id === null || $message['method'] !== 'tools/call')) {
            return $refuse($message['method'], $id);
        }
        if ($id === null) {
            return new WP_REST_Response(null, 202);
        }

        switch ($message['method']) {
            case 'ping':
                return self::result($id, [], $modern);
            case 'tools/list':
                return self::result($id, ['tools' => array_map([Tasks::class, 'tool'], Runner::tasks($user, $check['approval']))], $modern, 60000);
            case 'tools/call':
                return self::call($user, $check['approval'], $params, $refusal, $id, $modern);
            case 'initialize':
                if (! $modern) {
                    $asked = $params['protocolVersion'] ?? '';

                    return self::result($id, [
                        'protocolVersion' => in_array($asked, self::LEGACY, true) ? $asked : self::LEGACY[0],
                        'capabilities'    => ['tools' => (object) []],
                        'serverInfo'      => self::server(),
                        'instructions'    => Words::say('instructions', Words::ENGLISH),
                    ], false);
                }
                break;
            case 'server/discover':
                if ($modern) {
                    return self::result($id, [
                        'supportedVersions' => [self::MODERN, ...self::LEGACY],
                        'capabilities'      => ['tools' => (object) []],
                        'instructions'      => Words::say('instructions', Words::ENGLISH),
                        '_meta'             => [self::META . 'serverInfo' => self::server()],
                    ], true, 60000);
                }
                break;
        }

        return self::error($modern ? 404 : 200, -32601, 'method', $id);
    }

    /**
     * @param array{id:int,user_id:int,app:string,reads_only:int} $approval
     * @param array<array-key,mixed> $params
     * @param array{outcome:string,reason:string,wait:int}|null $refusal
     * @param int|string $id
     */
    private static function call(\WP_User $user, array $approval, array $params, ?array $refusal, $id, bool $modern): WP_REST_Response
    {
        $name  = $params['name'] ?? '';
        $input = $params['arguments'] ?? [];
        if (! is_string($name) || ! is_array($input)) {
            if ($refusal === null) {
                return self::error(200, -32602, 'message', $id);
            }
            Runner::refused($user, $approval, $refusal, 'tools/call');

            return self::refused($refusal, $id);
        }
        $done = Runner::call($user, $approval, $name, $input, $refusal);
        if ($done['unknown']) {
            return self::reply(200, ['error' => ['code' => -32602, 'message' => $done['text']]], $id);
        }

        return self::result($id, ['content' => [['type' => 'text', 'text' => $done['text']]], 'isError' => $done['error']], $modern);
    }

    /** No Origin is an app's own server; a browser names one, and only these are answered (FR-003). */
    private static function origin(?string $origin): bool
    {
        if ($origin === null || $origin === '') {
            return true;
        }
        $home  = wp_parse_url(home_url());
        $store = strtolower(($home['scheme'] ?? '') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : ''));

        return in_array(strtolower($origin), [$store, ...self::ORIGINS], true);
    }

    /** No key, or one that opens nothing: counted by address, and a key that was sent is in the staff log. */
    private static function noKey(bool $sent, string $reason, int $userId): WP_REST_Response
    {
        $verdict = Limiter::attempt(RequestLimits::ASSISTANT_KEYS);
        if (! $verdict->allowed) {
            return self::refused(['outcome' => Record::LIMIT, 'reason' => '', 'wait' => $verdict->retryAfter], null);
        }
        $now = time();
        // One line an hour for each account and reason: guessing cannot bury what else the log holds.
        if ($sent && WindowCounter::claim('assistant_key_' . $userId . '_' . $reason, $now, $now + HOUR_IN_SECONDS)) {
            StaffActivityLog::assistantFailed($userId, $reason);
        }
        $response = self::error(401, -32000, 'no_key');
        $response->header('WWW-Authenticate', 'Bearer resource_metadata="' . home_url('/.well-known/oauth-protected-resource/wp-json/' . self::SPACE . self::ROUTE) . '"');

        return $response;
    }

    /** @return array{method:string,id?:int|string,params?:array<array-key,mixed>}|WP_REST_Response */
    private static function message(string $body)
    {
        $message = json_decode($body, true, 32);
        if ($message === null && json_last_error() !== JSON_ERROR_NONE) {
            return self::error(400, -32700, 'json');
        }
        // A list is a batch, which no revision here has.
        if (! is_array($message) || array_is_list($message)) {
            return self::error(400, -32600, 'message');
        }
        $id = $message['id'] ?? null;
        if (($message['jsonrpc'] ?? null) !== '2.0' || ! is_string($message['method'] ?? null) || ! is_array($message['params'] ?? [])
            || (array_key_exists('id', $message) && ! is_int($id) && ! is_string($id))) {
            return self::error(400, -32600, 'message');
        }

        return $message;
    }

    /**
     * What is wrong with the revision a request names, or null. The newest one says it in a header and in the message,
     * and its method (and the task's name) in headers of their own, which must all agree.
     *
     * @param array{method:string,id?:int|string,params?:array<array-key,mixed>} $message
     */
    private static function revision(WP_REST_Request $request, array $message): ?WP_REST_Response
    {
        $id     = $message['id'] ?? null;
        $params = $message['params'] ?? [];
        $header = $request->get_header('mcp-protocol-version');
        $meta   = is_array($params['_meta'] ?? null) ? ($params['_meta'][self::META . 'protocolVersion'] ?? null) : null;
        foreach ([$header, $meta] as $asked) {
            if ($asked !== null && ! in_array($asked, [self::MODERN, ...self::LEGACY], true)) {
                return self::error(400, -32022, 'revision', $id, ['supported' => [self::MODERN, ...self::LEGACY], 'requested' => is_string($asked) ? mb_substr($asked, 0, 20) : '']);
            }
        }
        if ($header !== self::MODERN && $meta !== self::MODERN) {
            return null;
        }
        $agree = $header === $meta && $request->get_header('mcp-method') === $message['method']
            && ($message['method'] !== 'tools/call' || self::plain((string) $request->get_header('mcp-name')) === ($params['name'] ?? null));

        if (! $agree) {
            return self::error(400, -32020, 'headers', $id);
        }

        return $id === null || is_array($params['_meta'][self::META . 'clientCapabilities'] ?? null) ? null : self::error(400, -32602, 'message', $id);
    }

    /** A header's value; one that is not plain ASCII is sent as `=?base64?...?=`. */
    private static function plain(string $value): string
    {
        return preg_match('/^=\?base64\?([A-Za-z0-9+\/=]*)\?=$/', $value, $match) === 1 ? (string) base64_decode($match[1], true) : $value;
    }

    /** @return array{name:string,title:string,version:string} */
    private static function server(): array
    {
        return ['name' => 'mizzey-store', 'title' => (string) get_bloginfo('name'), 'version' => '1.0'];
    }

    /**
     * @param array{outcome:string,reason:string,wait:int} $refusal
     * @param int|string|null $id
     */
    private static function refused(array $refusal, $id): WP_REST_Response
    {
        $limited  = $refusal['outcome'] === Record::LIMIT;
        $response = self::reply($limited ? 429 : 403, ['error' => ['code' => -32000, 'message' => Runner::sentence($refusal, Words::ENGLISH)]], $id);
        if ($limited) {
            $response->header('Retry-After', (string) $refusal['wait']);
        }

        return $response;
    }

    /**
     * @param int|string $id
     * @param array<string,mixed> $result
     * @param int $fresh How long the newest revision may keep the answer, in milliseconds; 0 for one that is not kept.
     */
    private static function result($id, array $result, bool $modern, int $fresh = 0): WP_REST_Response
    {
        if ($modern) {
            $result += ['resultType' => 'complete'] + ($fresh > 0 ? ['ttlMs' => $fresh, 'cacheScope' => 'private'] : []);
        }

        return self::reply(200, ['result' => $result === [] ? (object) [] : $result], $id);
    }

    /**
     * @param string $word The sentence of Words that says what is wrong.
     * @param int|string|null $id
     * @param array<string,mixed> $data
     */
    private static function error(int $status, int $code, string $word, $id = null, array $data = []): WP_REST_Response
    {
        return self::reply($status, ['error' => ['code' => $code, 'message' => Words::sentence($word, Words::ENGLISH)] + ($data === [] ? [] : ['data' => $data])], $id);
    }

    /**
     * @param array<string,mixed> $part
     * @param int|string|null $id Left out when it is not known.
     */
    private static function reply(int $status, array $part, $id): WP_REST_Response
    {
        return new WP_REST_Response(['jsonrpc' => '2.0'] + ($id === null ? [] : ['id' => $id]) + $part, $status);
    }
}
