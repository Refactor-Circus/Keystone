<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Features\Http;

use Closure;
use Illuminate\Http\Request;
use RefactorCircus\Keystone\Features\Features;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers 404 while a package's feature is off for the request's user, as if
 * the route were never registered. `Features::middleware()` names it.
 */
final class EnsureFeatureIsActive
{
    public function __construct(private readonly Features $features) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless($this->features->activeFor($feature, $request->user()), 404, __('Not found.'));

        return $next($request);
    }
}
