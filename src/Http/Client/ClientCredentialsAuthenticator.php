<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Client;

use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\StringEncrypter;
use RefactorCircus\Keystone\Exceptions\ClientSignInException;
use Saloon\Contracts\Authenticator;
use Saloon\Exceptions\SaloonException;
use Saloon\Http\PendingRequest;

/**
 * Signs requests with a bearer token from the client credentials grant.
 *
 * The token is cached, encrypted, until five minutes before the service says
 * it expires. A connector renews it early when the service refuses it.
 */
final readonly class ClientCredentialsAuthenticator implements Authenticator
{
    /**
     * Seconds a token is dropped before it expires.
     */
    private const int MARGIN = 300;

    /**
     * Seconds a token is taken to last when the service does not say.
     */
    private const int DEFAULT_LIFETIME = 3600;

    public function __construct(private ClientCredentials $credentials) {}

    /**
     * @throws ClientSignInException when the service gives no token
     */
    public function set(PendingRequest $pendingRequest): void
    {
        $pendingRequest->headers()->add('Authorization', 'Bearer '.$this->token());
    }

    public function forget(): void
    {
        $this->cache()->forget($this->credentials->cacheKey());
    }

    private function token(): string
    {
        return $this->cachedToken() ?? $this->newToken();
    }

    private function cachedToken(): ?string
    {
        $cached = $this->cache()->get($this->credentials->cacheKey());

        if (! is_string($cached)) {
            return null;
        }

        try {
            return $this->encrypter()->decryptString($cached);
        } catch (DecryptException) {
            return null;
        }
    }

    private function newToken(): string
    {
        $connector = new TokenConnector($this->credentials->settings);

        try {
            $answer = $connector->send(new TokenRequest($this->credentials))->array();
        } catch (SaloonException $exception) {
            throw ClientSignInException::refused($connector->name(), $exception);
        }

        $token = $answer['access_token'] ?? null;

        if (! is_string($token) || $token === '') {
            throw ClientSignInException::withoutToken($connector->name());
        }

        $lifetime = is_numeric($answer['expires_in'] ?? null) ? (int) $answer['expires_in'] : self::DEFAULT_LIFETIME;
        $seconds = $lifetime > self::MARGIN * 2 ? $lifetime - self::MARGIN : intdiv($lifetime, 2);

        if ($seconds > 0) {
            $this->cache()->put($this->credentials->cacheKey(), $this->encrypter()->encryptString($token), $seconds);
        }

        return $token;
    }

    private function cache(): Repository
    {
        return Container::getInstance()->make(Repository::class);
    }

    private function encrypter(): StringEncrypter
    {
        return Container::getInstance()->make(StringEncrypter::class);
    }
}
