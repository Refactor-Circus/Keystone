<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Client;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasFormBody;

/**
 * Asks for a token with the client credentials grant.
 */
final class TokenRequest extends Request implements HasBody, SafeToRepeat
{
    use HasFormBody;

    protected Method $method = Method::POST;

    public function __construct(private readonly ClientCredentials $credentials) {}

    public function resolveEndpoint(): string
    {
        return '';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBody(): array
    {
        return [
            ...$this->credentials->parameters,
            'grant_type' => 'client_credentials',
            'client_id' => $this->credentials->clientId,
            'client_secret' => $this->credentials->clientSecret,
            ...($this->credentials->scope === null ? [] : ['scope' => $this->credentials->scope]),
        ];
    }
}
