<?php

/**
 * @package MizzeySite
 */

declare(strict_types=1);

namespace MizzeySite\Stock\Erp;

defined('ABSPATH') || exit;

/**
 * The ERP over HTTP, built to the operations proposed in the ERP Technical Requirements (section 11): a sale as a
 * commitment (OP6), a restoration (OP7), a staff change as an adjustment by a signed amount (OP9), the paged snapshot
 * (OP2) and the health check (OP12). Paths and fields are the proposal's and change here only, once PRE-09 records
 * the ERP's real interface.
 *
 * HTTPS only, through `wp_safe_remote_request`, with a short timeout. Every request carries a correlation id and every
 * write the change's key as its `Idempotency-Key`. Each request is logged with its status and correlation id, never
 * the key. An answer is read as the error table of section 11.4 says: a refused key or no usable answer pauses the
 * queue, an error the ERP marks retryable too, and any other refusal parks the change.
 *
 * See specs/079-erp-stock-exchange, FR-003.
 */
final class HttpErpAdapter implements ErpAdapter
{
    public const TIMEOUT = 10;

    /** @var callable(string,string): void|null */
    private $logger;

    public function __construct(
        private readonly string $baseUrl,
        #[\SensitiveParameter] private readonly string $key,
        ?callable $log = null,
        private readonly int $timeout = self::TIMEOUT,
    ) {
        $this->logger = $log;
    }

    public function send(ErpChange $change): ErpAnswer
    {
        $line = [['sku' => $change->sku, 'quantity' => abs($change->quantity)]];
        [$path, $body] = match ($change->reason) {
            ErpChange::SALE        => ['/stock/commitments', ['orderReference' => $change->orderReference, 'lines' => $line]],
            ErpChange::RESTORATION => ['/stock/restorations', ['orderReference' => $change->orderReference, 'originalId' => $change->originalId, 'reason' => $change->erpReason !== '' ? $change->erpReason : 'CANCELLED', 'lines' => $line]],
            default                => ['/stock/adjustments', ['sku' => $change->sku, 'type' => 'ADJUST', 'quantity' => $change->quantity, 'reasonCode' => 'STORE_ADJUSTMENT', 'note' => $change->note, 'userReference' => (string) $change->userId]],
        };
        $answer = $this->call('POST', $path, $body, $change->key);
        if (! is_array($answer)) {
            return $answer;
        }

        return ErpAnswer::sent((string) ($answer['commitmentId'] ?? $answer['restorationId'] ?? $answer['adjustmentId'] ?? ''));
    }

    public function snapshot(string $cursor, int $pageSize): ErpSnapshot
    {
        $query  = ($cursor !== '' ? 'cursor=' . rawurlencode($cursor) . '&' : '') . 'pageSize=' . max(1, $pageSize);
        $answer = $this->call('GET', '/stock/availability' . '?' . $query);
        if (! is_array($answer)) {
            return ErpSnapshot::failed($answer);
        }
        $items = [];
        foreach ((array) ($answer['items'] ?? []) as $item) {
            if (is_array($item) && isset($item['sku'])) {
                $items[] = ['sku' => (string) $item['sku'], 'status' => (string) ($item['status'] ?? ''), 'available' => isset($item['available']) ? (int) $item['available'] : null];
            }
        }
        $next = $answer['nextCursor'] ?? null;

        return new ErpSnapshot($items, is_string($next) && $next !== '' ? $next : null);
    }

    public function health(): ErpAnswer
    {
        $answer = $this->call('GET', '/health');
        if (! is_array($answer)) {
            return $answer;
        }
        $status = (string) ($answer['status'] ?? '');
        $line   = trim($status . ' ' . (string) ($answer['environment'] ?? '') . ' ' . (string) ($answer['version'] ?? ''));

        return $status === 'DOWN' ? ErpAnswer::paused('DOWN', $line) : ErpAnswer::sent('', $line);
    }

    /**
     * One request. Returns the decoded body of a success, or the answer that stands for the failure.
     *
     * @param array<string,mixed>|null $body
     * @return array<string,mixed>|ErpAnswer
     */
    private function call(string $method, string $path, ?array $body = null, string $idempotencyKey = ''): array|ErpAnswer
    {
        $parts = parse_url($this->baseUrl);
        if (! is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || ($parts['host'] ?? '') === '' || $this->key === '') {
            return ErpAnswer::paused('NOT_CONFIGURED', 'no https address or no key is set');
        }
        $correlation = wp_generate_uuid4();
        $headers     = ['Authorization' => 'Bearer ' . $this->key, 'X-Correlation-Id' => $correlation, 'Accept' => 'application/json'];
        if ($idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }
        $args = ['method' => $method, 'headers' => $headers, 'timeout' => $this->timeout, 'redirection' => 0];
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $args['headers']         = $headers;
            $args['body']            = wp_json_encode($body);
        }
        $response = wp_safe_remote_request(rtrim($this->baseUrl, '/') . $path, $args);
        if (is_wp_error($response)) {
            $this->log('warning', sprintf('erp %s %s no answer %s: %s', $method, strtok($path, '?'), $correlation, $response->get_error_message()));

            return ErpAnswer::paused('NO_ANSWER', $response->get_error_message());
        }
        $status  = (int) wp_remote_retrieve_response_code($response);
        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);
        $decoded = is_array($decoded) ? $decoded : [];
        $this->log($status >= 200 && $status < 300 ? 'info' : 'warning', sprintf('erp %s %s %d %s', $method, strtok($path, '?'), $status, $correlation));
        if ($status >= 200 && $status < 300) {
            return $decoded;
        }
        $code    = is_string($decoded['code'] ?? null) && $decoded['code'] !== '' ? $decoded['code'] : 'HTTP_' . $status;
        $message = is_string($decoded['message'] ?? null) ? $decoded['message'] : '';
        if ($status === 401 || $status === 403) {
            return ErpAnswer::paused('UNAUTHORIZED', $message);
        }
        if ($status === 429 || $status >= 500 || $status < 400 || ($decoded['retryable'] ?? false) === true) {
            return ErpAnswer::paused($code, $message);
        }

        return ErpAnswer::refused($code, $message);
    }

    private function log(string $level, string $line): void
    {
        if (is_callable($this->logger)) {
            ($this->logger)($level, $line);
        }
    }
}
