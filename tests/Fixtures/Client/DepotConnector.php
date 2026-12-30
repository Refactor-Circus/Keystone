<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Client;

use RefactorCircus\Keystone\Http\Client\ClientCredentials;
use RefactorCircus\Keystone\Http\Client\ClientCredentialsAuthenticator;
use RefactorCircus\Keystone\Http\Client\ClientSettings;
use RefactorCircus\Keystone\Http\Client\Connector;
use Saloon\Contracts\Authenticator;

final class DepotConnector extends Connector
{
    public function __construct(ClientSettings $settings, private readonly ?ClientCredentials $credentials = null)
    {
        parent::__construct($settings);
    }

    public function name(): string
    {
        return 'depot';
    }

    protected function defaultAuth(): ?Authenticator
    {
        return $this->credentials === null ? null : new ClientCredentialsAuthenticator($this->credentials);
    }
}
