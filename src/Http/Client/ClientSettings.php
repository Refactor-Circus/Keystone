<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Client;

use InvalidArgumentException;

/**
 * How a connector reaches its service.
 *
 * - `timeout` and `connectTimeout` are in seconds, `retryInterval` in
 *   milliseconds; it doubles after each try.
 * - `tries` counts the first attempt, so 1 never retries. Only requests that
 *   are safe to repeat are retried (see `Connector`).
 * - `requestsPerMinute` is a limit this app keeps to; null sets none. A 429
 *   from the service is respected either way.
 */
final readonly class ClientSettings
{
    public function __construct(
        public string $baseUrl,
        public float $timeout = 30,
        public float $connectTimeout = 10,
        public int $tries = 1,
        public int $retryInterval = 500,
        public ?int $requestsPerMinute = null,
    ) {
        if (preg_match('#^https?://[^/]#i', $baseUrl) !== 1) {
            throw new InvalidArgumentException("A client needs an absolute http(s) base URL, [{$baseUrl}] given.");
        }
    }

    /**
     * Settings from a config array: `base_url`, `timeout`,
     * `connect_timeout`, `tries`, `retry_interval`, `requests_per_minute`.
     * A key left out, or null, keeps its default.
     *
     * @param  array<string, mixed>  $config
     */
    public static function fromArray(array $config): self
    {
        $number = static fn (string $key): int|float|null => is_numeric($config[$key] ?? null) ? $config[$key] + 0 : null;
        $baseUrl = $config['base_url'] ?? '';

        return new self(
            baseUrl: is_string($baseUrl) ? $baseUrl : '',
            timeout: (float) ($number('timeout') ?? 30),
            connectTimeout: (float) ($number('connect_timeout') ?? 10),
            tries: (int) ($number('tries') ?? 1),
            retryInterval: (int) ($number('retry_interval') ?? 500),
            requestsPerMinute: $number('requests_per_minute') === null ? null : (int) $number('requests_per_minute'),
        );
    }
}
