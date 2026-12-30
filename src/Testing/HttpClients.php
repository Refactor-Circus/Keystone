<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Testing;

use RefactorCircus\Keystone\Http\Client\TokenRequest;
use Saloon\Config;
use Saloon\Http\Faking\Fixture;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\Faking\MockResponse;

/**
 * Fakes for the clients built on `Http\Client\Connector`.
 */
final class HttpClients
{
    /**
     * Answer every client's requests from the given responses, by request
     * class, connector class or URL, or in turn when they have no key. A
     * request nothing answers fails the test, sign-ins succeed unless
     * `TokenRequest` says otherwise, and retries do not wait.
     *
     * @param  array<array-key, MockResponse|Fixture|callable>  $responses
     */
    public static function fake(array $responses = []): MockClient
    {
        self::reset();

        Config::preventStrayRequests();
        Config::sleepUsing(static fn (): null => null);

        return MockClient::global([
            TokenRequest::class => MockResponse::make(['access_token' => 'fake-token', 'expires_in' => 3600]),
            ...$responses,
        ]);
    }

    /**
     * Stop answering, but still refuse real requests. Call it after each
     * test: Saloon keeps its fakes for the whole process.
     */
    public static function reset(): void
    {
        MockClient::destroyGlobal();
        Config::sleepUsing(null);
    }
}
