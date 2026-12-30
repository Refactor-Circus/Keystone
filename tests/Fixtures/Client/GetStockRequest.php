<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Client;

use Saloon\Enums\Method;
use Saloon\Http\Request;

final class GetStockRequest extends Request
{
    protected Method $method = Method::GET;

    public function resolveEndpoint(): string
    {
        return '/stock';
    }

    /**
     * @return array<string, string>
     */
    protected function defaultQuery(): array
    {
        return ['key' => 'query-secret'];
    }
}
