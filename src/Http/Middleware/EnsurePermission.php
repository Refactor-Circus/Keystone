<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use RefactorCircus\Keystone\Authorization\Contracts\Permissions;
use Symfony\Component\HttpFoundation\Response;

/**
 * `keystone.permission:{ability}`: the signed-in user must hold the ability
 * globally. With several, separated by commas, they must hold every one.
 *
 * It closes a whole surface (an API, an MCP server) ahead of the policies that
 * decide each action in it. Laravel's `can` runs after route model binding, so
 * a refused user would learn which records exist; this runs before it. An
 * ability held only in an organization or a team does not count.
 *
 * Put it behind an authentication middleware: a guest is refused with a 401.
 */
final readonly class EnsurePermission
{
    public const string ALIAS = 'keystone.permission';

    public function __construct(private Permissions $permissions) {}

    /**
     * @param  Closure(Request): Response  $next
     *
     * @throws AuthenticationException for a guest
     * @throws AuthorizationException when an ability is missing
     */
    public function handle(Request $request, Closure $next, string $ability, string ...$abilities): Response
    {
        $user = $request->user();

        if (! $user instanceof Authenticatable) {
            throw new AuthenticationException;
        }

        foreach ([$ability, ...$abilities] as $required) {
            if (! $this->permissions->allows($user, $required)) {
                throw new AuthorizationException;
            }
        }

        return $next($request);
    }
}
