<?php

declare(strict_types=1);

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use RefactorCircus\Keystone\Exceptions\ClientSignInException;
use RefactorCircus\Keystone\Http\Client\ClientCredentials;
use RefactorCircus\Keystone\Http\Client\ClientSettings;
use RefactorCircus\Keystone\Http\Client\ConcurrentRequests;
use RefactorCircus\Keystone\Http\Client\TokenRequest;
use RefactorCircus\Keystone\Testing\HttpClients;
use RefactorCircus\Keystone\Tests\Fixtures\Client\DepotConnector;
use RefactorCircus\Keystone\Tests\Fixtures\Client\GetStockRequest;
use RefactorCircus\Keystone\Tests\Fixtures\Client\PlaceOrderRequest;
use RefactorCircus\Keystone\Tests\Fixtures\Client\SearchStockRequest;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Exceptions\Request\Statuses\ServiceUnavailableException;
use Saloon\Exceptions\Request\Statuses\UnauthorizedException;
use Saloon\Exceptions\StrayRequestException;
use Saloon\Http\Faking\MockResponse;
use Saloon\Http\PendingRequest;
use Saloon\Http\Response;
use Saloon\RateLimitPlugin\Exceptions\RateLimitReachedException;

afterEach(fn () => HttpClients::reset());

function depotCredentials(string $secret = 'client-secret'): ClientCredentials
{
    return new ClientCredentials(new ClientSettings('https://login.test/oauth/token', tries: 2), 'depot-client', $secret, 'stock.read');
}

function depot(int $tries = 1, ?int $perMinute = null, ?ClientCredentials $credentials = null): DepotConnector
{
    return new DepotConnector(new ClientSettings('https://depot.test/v1', tries: $tries, requestsPerMinute: $perMinute), $credentials);
}

function neverAnswers(): MockResponse
{
    return MockResponse::make()->throw(fn (PendingRequest $request): FatalRequestException => new FatalRequestException(new RuntimeException('Timed out.'), $request));
}

/**
 * @return Closure(): list<MessageLogged>
 */
function recordedLogs(): Closure
{
    $logs = new ArrayObject;
    Event::listen(MessageLogged::class, fn (MessageLogged $log) => $logs->append($log));

    return fn (): array => array_values($logs->getArrayCopy());
}

it('answers with the response of an accepted request', function (): void {
    HttpClients::fake([GetStockRequest::class => MockResponse::make(['on_hand' => 4])]);

    expect(depot()->send(new GetStockRequest)->json('on_hand'))->toBe(4);
});

it('throws on every answer that is not a success, redirects included', function (int $status): void {
    HttpClients::fake([MockResponse::make(['message' => 'No.'], $status)]);

    expect(fn () => depot()->send(new PlaceOrderRequest))->toThrow(RequestException::class, 'No.');
})->with([302, 400, 422, 500]);

it('retries a request that is safe to repeat', function (string $request, MockResponse $failure): void {
    // In turn, so the second answer proves a second request.
    HttpClients::fake([$failure, MockResponse::make(['ok' => true])]);

    expect(depot(tries: 3)->send(new $request)->json('ok'))->toBeTrue();
})->with([
    'a GET' => [GetStockRequest::class],
    'a POST marked safe' => [SearchStockRequest::class],
])->with([
    'after a 503' => [fn () => MockResponse::make([], 503)],
    'after no answer' => [fn () => neverAnswers()],
]);

it('never repeats a request that could act twice, nor one the service refused', function (string $request, int $status): void {
    $mock = HttpClients::fake([MockResponse::make([], $status), MockResponse::make(['ok' => true])]);

    expect(fn () => depot(tries: 3)->send(new $request))->toThrow(RequestException::class);
    $mock->assertSentCount(1);
})->with([
    'an order after a 503' => [PlaceOrderRequest::class, 503],
    'a lookup after a 422' => [GetStockRequest::class, 422],
]);

it('signs in once and shares the encrypted token', function (): void {
    $mock = HttpClients::fake([GetStockRequest::class => MockResponse::make([])]);
    $credentials = depotCredentials();

    depot(credentials: $credentials)->send(new GetStockRequest);
    $response = depot(credentials: $credentials)->send(new GetStockRequest);

    expect($response->getPendingRequest()->headers()->get('Authorization'))->toBe('Bearer fake-token')
        ->and(app(Repository::class)->get($credentials->cacheKey()))->toBeString()->not->toContain('fake-token');

    $mock->assertSentCount(1, TokenRequest::class);
    $mock->assertSent(fn ($request, $response): bool => $request instanceof TokenRequest && $response->getPendingRequest()->body()?->all() === [
        'grant_type' => 'client_credentials',
        'client_id' => 'depot-client',
        'client_secret' => 'client-secret',
        'scope' => 'stock.read',
    ]);
});

it('signs in again once the token is about to expire, or the secret changes', function (): void {
    $mock = HttpClients::fake([GetStockRequest::class => MockResponse::make([])]);

    depot(credentials: depotCredentials())->send(new GetStockRequest);
    $this->travel(3301)->seconds();
    depot(credentials: depotCredentials())->send(new GetStockRequest);
    $mock->assertSentCount(2, TokenRequest::class);

    depot(credentials: depotCredentials('rotated'))->send(new GetStockRequest);
    $mock->assertSentCount(3, TokenRequest::class);
});

it('renews a refused token and sends the request once more', function (int $status): void {
    $answers = [MockResponse::make([], $status), MockResponse::make(['ok' => true])];
    $mock = HttpClients::fake([PlaceOrderRequest::class => function () use (&$answers): MockResponse {
        return array_shift($answers) ?? MockResponse::make([], 500);
    }]);

    expect(depot(credentials: depotCredentials())->send(new PlaceOrderRequest)->json('ok'))->toBeTrue();
    $mock->assertSentCount(2, TokenRequest::class);
})->with([401, 403]);

it('gives up when the renewed token is refused too', function (): void {
    $mock = HttpClients::fake([PlaceOrderRequest::class => MockResponse::make([], 401)]);

    expect(fn () => depot(credentials: depotCredentials())->send(new PlaceOrderRequest))->toThrow(UnauthorizedException::class);
    $mock->assertSentCount(2, PlaceOrderRequest::class);
});

it('sends nothing when it cannot sign in', function (MockResponse $answer): void {
    $mock = HttpClients::fake([TokenRequest::class => $answer]);

    expect(fn () => depot(credentials: depotCredentials())->send(new GetStockRequest))->toThrow(ClientSignInException::class);
    $mock->assertNotSent(GetStockRequest::class);
})->with([
    'refused' => [fn () => MockResponse::make(['error' => 'invalid_client'], 401)],
    'no token in the answer' => [fn () => MockResponse::make(['token_type' => 'Bearer'])],
]);

it('holds off after a 429 until the service allows it', function (): void {
    $mock = HttpClients::fake([
        MockResponse::make([], 429, ['Retry-After' => '30']),
        MockResponse::make(['ok' => true]),
    ]);

    expect(fn () => depot(tries: 3)->send(new GetStockRequest))->toThrow(RateLimitReachedException::class)
        ->and(fn () => depot()->send(new GetStockRequest))->toThrow(RateLimitReachedException::class);
    $mock->assertSentCount(1);
});

it('keeps to its own limit per minute', function (): void {
    $mock = HttpClients::fake([GetStockRequest::class => MockResponse::make([])]);

    depot(perMinute: 2)->send(new GetStockRequest);
    depot(perMinute: 2)->send(new GetStockRequest);

    expect(fn () => depot(perMinute: 2)->send(new GetStockRequest))->toThrow(RateLimitReachedException::class);
    $mock->assertSentCount(2);
});

it('logs each answer without secrets', function (MockResponse $answer, string $level, ?int $status): void {
    HttpClients::fake([GetStockRequest::class => $answer]);
    $logs = recordedLogs();

    try {
        depot(credentials: depotCredentials())->send(new GetStockRequest);
    } catch (Throwable) {
        // Only the log matters here.
    }

    $log = collect($logs())->sole(fn (MessageLogged $log): bool => $log->context['service'] === 'depot');

    expect($log->level)->toBe($level)
        ->and($log->context)->toMatchArray(['method' => 'GET', 'path' => '/v1/stock', 'status' => $status])
        ->and(json_encode($logs()))->not->toContain('query-secret', 'client-secret', 'fake-token');
})->with([
    'accepted' => [fn () => MockResponse::make([]), 'debug', 200],
    'refused' => [fn () => MockResponse::make([], 422), 'warning', 422],
    'too many' => [fn () => MockResponse::make([], 429), 'warning', 429],
    'no answer' => [fn () => neverAnswers(), 'warning', null],
]);

it('sends requests together and keeps each outcome apart', function (): void {
    HttpClients::fake([
        GetStockRequest::class => MockResponse::make(['on_hand' => 4]),
        PlaceOrderRequest::class => MockResponse::make([], 503),
    ]);
    $credentials = depotCredentials();

    $outcomes = ConcurrentRequests::send([
        'stock' => [depot(credentials: $credentials), new GetStockRequest],
        'order' => [depot(tries: 3, credentials: $credentials), new PlaceOrderRequest],
    ]);

    expect($outcomes['stock'])->toBeInstanceOf(Response::class)
        ->and($outcomes['order'])->toBeInstanceOf(ServiceUnavailableException::class);
});

it('applies the same rules to requests sent together', function (int $tries, array $answers, bool $answered, int $sent, int $signIns): void {
    $queue = $answers;
    $mock = HttpClients::fake([GetStockRequest::class => function () use (&$queue): MockResponse {
        return MockResponse::make([], array_shift($queue) ?? 500);
    }]);

    [$outcome] = ConcurrentRequests::send([[depot(tries: $tries, credentials: depotCredentials()), new GetStockRequest]]);

    expect($outcome instanceof Response)->toBe($answered);
    $mock->assertSentCount($sent, GetStockRequest::class);
    $mock->assertSentCount($signIns, TokenRequest::class);
})->with([
    'renews a refused token' => [1, [401, 200], true, 2, 2],
    'retries within its tries' => [3, [503, 503, 200], true, 3, 1],
    'stops at its tries' => [2, [503, 503, 200], false, 2, 1],
]);

it('holds off after a 429 to a request sent together', function (): void {
    $mock = HttpClients::fake([MockResponse::make([], 429), MockResponse::make([])]);

    [$outcome] = ConcurrentRequests::send([[depot(), new GetStockRequest]]);

    expect($outcome)->toBeInstanceOf(RateLimitReachedException::class)
        ->and(fn () => depot()->send(new GetStockRequest))->toThrow(RateLimitReachedException::class);
    $mock->assertSentCount(1);
});

it('refuses a real request in a test', function (): void {
    HttpClients::fake();
    HttpClients::reset();

    depot()->send(new GetStockRequest);
})->throws(StrayRequestException::class);

it('reads its settings from config and needs an absolute URL', function (): void {
    $settings = ClientSettings::fromArray(['base_url' => 'https://depot.test', 'timeout' => '15', 'tries' => 2, 'requests_per_minute' => null]);

    expect($settings)->toEqual(new ClientSettings('https://depot.test', timeout: 15, tries: 2))
        ->and(fn () => ClientSettings::fromArray([]))->toThrow(InvalidArgumentException::class)
        ->and(print_r(depotCredentials(), true))->not->toContain('client-secret');
});
