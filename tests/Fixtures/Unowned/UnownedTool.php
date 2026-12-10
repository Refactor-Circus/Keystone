<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Tests\Fixtures\Unowned;

use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use RefactorCircus\Keystone\Mcp\Tool;

/**
 * A tool in a namespace no registered package owns.
 */
#[Description('Declared unowned description.')]
final class UnownedTool extends Tool
{
    public function handle(): Response
    {
        return Response::text('unowned');
    }
}
