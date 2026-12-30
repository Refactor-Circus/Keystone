<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Client;

/**
 * Reaches a service's token endpoint, which is its whole base URL.
 */
final class TokenConnector extends Connector
{
    public function name(): string
    {
        return 'token:'.parse_url($this->settings->baseUrl, PHP_URL_HOST);
    }
}
