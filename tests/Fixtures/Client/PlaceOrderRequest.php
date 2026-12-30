<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Client;

use Saloon\Contracts\Body\HasBody;
use Saloon\Enums\Method;
use Saloon\Http\Request;
use Saloon\Traits\Body\HasJsonBody;

final class PlaceOrderRequest extends Request implements HasBody
{
    use HasJsonBody;

    protected Method $method = Method::POST;

    public function resolveEndpoint(): string
    {
        return '/orders';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultBody(): array
    {
        return ['card' => 'body-secret'];
    }
}
