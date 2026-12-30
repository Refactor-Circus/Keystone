<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Client;

use SensitiveParameter;

/**
 * An OAuth 2 client that signs in as itself (the client credentials grant).
 *
 * `parameters` are sent with the token request as they are, for services
 * that want more than a scope, such as an `audience`.
 */
final readonly class ClientCredentials
{
    /**
     * @param  array<string, string>  $parameters
     */
    public function __construct(
        public ClientSettings $settings,
        public string $clientId,
        #[SensitiveParameter]
        public string $clientSecret,
        public ?string $scope = null,
        public array $parameters = [],
    ) {}

    /**
     * Where the token is cached: the same for every connector that signs in
     * as this client for this scope, and another once any of it changes.
     */
    public function cacheKey(): string
    {
        return 'keystone:client-token:'.hash('sha256', serialize([
            $this->settings->baseUrl,
            $this->clientId,
            $this->clientSecret,
            $this->scope,
            $this->parameters,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['settings' => $this->settings, 'clientId' => $this->clientId, 'clientSecret' => '********', 'scope' => $this->scope];
    }
}
