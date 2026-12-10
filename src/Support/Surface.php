<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Support;

use Illuminate\Auth\AuthManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\TransientToken;
use RefactorCircus\Keystone\Packages\PackageRegistry;

/**
 * Which surface the current call came through: `api`, `web`, `mcp`, `cli`,
 * `code`, one a package or host names for its routes with `route()` (`scim`,
 * a dashboard's own), or one a caller enters around its own calls (an agent
 * runtime calling tools in process).
 *
 * A surface entered with `using()` or `enter()` wins, the innermost first; the
 * MCP request base enters `mcp` unless a caller already entered one.
 * Otherwise the route decides: a package's `{key}.*` routes are its JSON API,
 * unless a package or host named a more specific prefix. A call to a
 * package's JSON API is `web` when a browser made it, signed in by Passport's
 * `CreateFreshApiToken` cookie, and `api` when an API client did, with a
 * Passport access token, or when no one signed in. Any other call is `cli` in
 * the console, else `code`.
 */
final class Surface
{
    /**
     * @var list<string>
     */
    private array $stack = [];

    /**
     * @var array<string, string>
     */
    private array $routes = [];

    /**
     * The route prefixes, most specific first, built on first use and
     * rebuilt when a prefix is named or a package registers.
     *
     * @var array<string, string>|null
     */
    private ?array $prefixes = null;

    private int $packageCount = 0;

    public function __construct(
        private readonly Application $app,
        private readonly PackageRegistry $packages,
    ) {}

    /**
     * Name the surface for routes whose name starts with `$prefix`.
     */
    public function route(string $prefix, string $surface): self
    {
        $this->routes[$prefix] = $surface;
        $this->prefixes = null;

        return $this;
    }

    /**
     * Mark everything inside the callback as coming from `$surface`.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function using(string $surface, callable $callback): mixed
    {
        $this->enter($surface);

        try {
            return $callback();
        } finally {
            $this->leave();
        }
    }

    /**
     * Mark everything from now until the matching `leave()` as coming from
     * `$surface`, for callers that only hear when a call starts and ends.
     */
    public function enter(string $surface): void
    {
        $this->stack[] = $surface;
    }

    public function leave(): void
    {
        array_pop($this->stack);
    }

    /**
     * The innermost surface entered with `enter()` or `using()`, or null when
     * none is: a surface that only comes from the route name, the console or
     * the `code` fallback is not entered.
     */
    public function entered(): ?string
    {
        return $this->stack === [] ? null : $this->stack[array_key_last($this->stack)];
    }

    public function current(): string
    {
        $entered = $this->entered();

        if ($entered !== null) {
            return $entered;
        }

        $name = $this->request()?->route()?->getName();

        if (is_string($name)) {
            $surface = $this->forRoute($name);

            if ($surface === 'api' && $this->fromBrowser()) {
                return 'web';
            }

            if ($surface !== null) {
                return $surface;
            }
        }

        return $this->app->runningInConsole() ? 'cli' : 'code';
    }

    /**
     * The signed-in user, from the default guard - also outside HTTP, e.g.
     * code running for a queued job that authenticated with `Auth::login()`.
     */
    public function actor(): ?Model
    {
        $user = $this->app->make('auth')->user();

        return $user instanceof Model ? $user : null;
    }

    public function request(): ?Request
    {
        $request = $this->app->bound('request') ? $this->app->make('request') : null;

        return $request instanceof Request ? $request : null;
    }

    /**
     * Whether a browser made the request: Passport signed its user in from
     * the `CreateFreshApiToken` cookie, which gives the user a transient
     * token, where an API client's bearer token is a stored access token.
     * Only a guard that already resolved its user is asked, so a route that
     * never authenticated counts as an API call.
     */
    private function fromBrowser(): bool
    {
        $auth = $this->app->make(AuthManager::class);

        if (! $auth->hasResolvedGuards() || ! $auth->guard()->hasUser()) {
            return false;
        }

        $user = $auth->guard()->user();

        return $user instanceof OAuthenticatable && $user->currentAccessToken() instanceof TransientToken;
    }

    private function forRoute(string $name): ?string
    {
        foreach ($this->prefixes() as $prefix => $surface) {
            if (str_starts_with($name, $prefix)) {
                return $surface;
            }
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function prefixes(): array
    {
        $packages = $this->packages->all();

        if ($this->prefixes !== null && count($packages) === $this->packageCount) {
            return $this->prefixes;
        }

        $prefixes = $this->routes;

        foreach ($packages as $package) {
            $prefixes[$package->key.'.'] ??= 'api';
        }

        // The most specific prefix wins: `roster.scim.` before `roster.`.
        uksort($prefixes, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        $this->packageCount = count($packages);

        return $this->prefixes = $prefixes;
    }
}
