<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Client;

use RefactorCircus\Keystone\Http\Client\SafeToRepeat;
use Saloon\Enums\Method;
use Saloon\Http\Request;

final class SearchStockRequest extends Request implements SafeToRepeat
{
    protected Method $method = Method::POST;

    public function resolveEndpoint(): string
    {
        return '/stock/search';
    }
}
