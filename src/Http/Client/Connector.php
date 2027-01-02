<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Client;

use GuzzleHttp\RequestOptions;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;
use Saloon\Contracts\Sender;
use Saloon\Enums\Method;
use Saloon\Exceptions\Request\FatalRequestException;
use Saloon\Exceptions\Request\RequestException;
use Saloon\Http\Connector as SaloonConnector;
use Saloon\Http\Faking\MockClient;
use Saloon\Http\PendingRequest;
use Saloon\Http\Request;
use Saloon\Http\Response;
use Saloon\RateLimitPlugin\Contracts\RateLimitStore;
use Saloon\RateLimitPlugin\Helpers\RetryAfterHelper;
use Saloon\RateLimitPlugin\Limit;
use Saloon\RateLimitPlugin\Stores\LaravelCacheStore;
use Saloon\RateLimitPlugin\Traits\HasRateLimits;
use Saloon\Traits\Plugins\AcceptsJson;
use Saloon\Traits\Plugins\AlwaysThrowOnErrors;
use Saloon\Traits\Plugins\HasTimeout;

/**
 * The base of every client for an outside service, on Saloon.
 *
 * A subclass names its service in `name()` and, when the service signs in
 * with client credentials, returns a `ClientCredentialsAuthenticator` from
 * `defaultAuth()`. Every client then behaves the same way:
 *
 * - A refused request throws. Any status from 300 up is a failure, so a
 *   caller that gets a response got an answer. Redirects are not followed:
 *   they could carry the token to another host.
 * - Connection failures, 408 and 5xx answers are retried up to
 *   `ClientSettings::$tries`, but only for requests that are safe to repeat:
 *   GET, HEAD, and those marked `SafeToRepeat`.
 * - A 401 or 403 renews a cached token and sends the request once more. The
 *   service turned it away before acting on it, so any request may repeat.
 * - A 429 throws `RateLimitReachedException`, and so does every later call,
 *   without being sent, until the service's `Retry-After` has passed.
 * - Each answer is logged with its service, method, path, status and time.
 *   Headers, query strings and bodies never are.
 */
abstract class Connector extends SaloonConnector
{
    use AcceptsJson, AlwaysThrowOnErrors, HasRateLimits, HasTimeout;

    /**
     * The sender every connector shares, so requests to different services
     * can run at the same time (see `ConcurrentRequests`).
     */
    public const string SENDER = 'keystone.http.sender';

    /**
     * Seconds to hold off after a 429 that has no `Retry-After`.
     */
    private const int DEFAULT_RETRY_AFTER = 10;

    private const array RETRIED_STATUSES = [408, 500, 502, 503, 504];

    public function __construct(protected readonly ClientSettings $settings)
    {
        $this->tries = max(1, $settings->tries);
        $this->retryInterval = $settings->retryInterval;
        $this->useExponentialBackoff = true;
    }

    /**
     * The service's name in logs and rate limits, such as `depot`.
     */
    abstract public function name(): string;

    public function resolveBaseUrl(): string
    {
        return $this->settings->baseUrl;
    }

    public function getConnectTimeout(): float
    {
        return $this->settings->connectTimeout;
    }

    public function getRequestTimeout(): float
    {
        return $this->settings->timeout;
    }

    public function boot(PendingRequest $pendingRequest): void
    {
        $started = hrtime(true);

        $pendingRequest->config()->add(RequestOptions::ALLOW_REDIRECTS, false);

        $pendingRequest->middleware()
            ->onResponse(function (Response $response) use ($started): void {
                $this->log($response->getPendingRequest(), $response->status(), $started);
            })
            ->onFatalException(function (FatalRequestException $exception) use ($started): void {
                $this->log($exception->getPendingRequest(), null, $started);
            });
    }

    public function send(Request $request, ?MockClient $mockClient = null, ?callable $handleRetry = null): Response
    {
        try {
            return parent::send($request, $mockClient, $handleRetry);
        } catch (RequestException $exception) {
            if (! $this->renewsTokenAfter($exception)) {
                throw $exception;
            }

            return parent::send($request, $mockClient, $handleRetry);
        }
    }

    /**
     * Whether a failed request is worth sending again, and safe to.
     */
    public function handleRetry(FatalRequestException|RequestException $exception, Request $request): bool
    {
        $repeatable = $request instanceof SafeToRepeat || in_array($request->getMethod(), [Method::GET, Method::HEAD], true);

        return $repeatable
            && ($exception instanceof FatalRequestException || in_array($exception->getStatus(), self::RETRIED_STATUSES, true));
    }

    /**
     * Forget the cached token when the service refused it. False when it
     * refused something else, or the connector has no token to renew.
     *
     * @internal
     */
    public function renewsTokenAfter(RequestException $exception): bool
    {
        $authenticator = $this->getAuthenticator();

        if (! $authenticator instanceof ClientCredentialsAuthenticator || ! in_array($exception->getStatus(), [401, 403], true)) {
            return false;
        }

        $authenticator->forget();

        return true;
    }

    public function hasRequestFailed(Response $response): bool
    {
        return $response->status() >= 300;
    }

    protected function defaultSender(): Sender
    {
        $sender = $this->defaultSender === '' ? Container::getInstance()->make(self::SENDER) : null;

        return $sender instanceof Sender ? $sender : parent::defaultSender();
    }

    protected function getLimiterPrefix(): string
    {
        return $this->name();
    }

    /**
     * @return array<int, Limit>
     */
    protected function resolveLimits(): array
    {
        return $this->settings->requestsPerMinute === null
            ? []
            : [Limit::allow($this->settings->requestsPerMinute)->everyMinute()];
    }

    protected function resolveRateLimitStore(): RateLimitStore
    {
        return new LaravelCacheStore(Container::getInstance()->make(Repository::class));
    }

    /**
     * Saloon runs this before any other response middleware and throws right
     * after it, so a 429 is logged here.
     */
    protected function handleTooManyAttempts(Response $response, Limit $limit): void
    {
        if ($response->status() !== 429) {
            return;
        }

        $header = $response->header('Retry-After');
        $retryAfter = RetryAfterHelper::parse(is_string($header) ? $header : null);

        $limit->exceeded(releaseInSeconds: $retryAfter !== null && $retryAfter > 0 ? $retryAfter : self::DEFAULT_RETRY_AFTER);

        $this->log($response->getPendingRequest(), 429);
    }

    private function log(PendingRequest $pendingRequest, ?int $status, ?int $started = null): void
    {
        Log::log(
            $status !== null && $status < 300 ? 'debug' : 'warning',
            $status === null ? 'Outside service did not answer.' : 'Outside service answered.',
            [
                'service' => $this->name(),
                'method' => $pendingRequest->getMethod()->value,
                'path' => (string) parse_url($pendingRequest->getUrl(), PHP_URL_PATH),
                'status' => $status,
                ...($started === null ? [] : ['duration_ms' => (int) round((hrtime(true) - $started) / 1_000_000)]),
            ],
        );
    }
}
