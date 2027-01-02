<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Packages;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Tool;
use RefactorCircus\Keystone\Features\Features;

/**
 * One package of the suite, as the shared runtime knows it.
 *
 * The key names the package's config file, its route names and the source
 * listeners such as an audit log record (`showroom`); the namespace is how a
 * class is traced back to the package that owns it, so base classes find
 * their package without being told.
 *
 *     Package::make('showroom', 'RefactorCircus\Showroom')
 *         ->label('Showroom')
 *         ->server(ShowroomServer::class);
 */
final class Package
{
    public private(set) string $label;

    /**
     * The package's MCP server, when it has one.
     *
     * @var class-string<Server>|null
     */
    public private(set) ?string $server = null;

    /**
     * Whether calls are authorized when the package's `authorization.enabled`
     * config key is not set: on unless the package says otherwise.
     */
    public private(set) bool $authorization = true;

    /**
     * The features the package declares, each with the config switch it
     * falls back to.
     *
     * @var array<string, array{config: string, default: bool, everyone: bool, strict: bool}>
     */
    public private(set) array $features = [];

    private function __construct(
        public private(set) string $key,
        public private(set) string $namespace,
    ) {
        $this->namespace = trim($namespace, '\\');
        $this->label = Str::headline($key);
    }

    public static function make(string $key, string $namespace): self
    {
        return new self($key, $namespace);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * @param  class-string<Server>  $server
     */
    public function server(string $server): self
    {
        $this->server = $server;

        return $this;
    }

    /**
     * Declare a feature that can be turned on and off: with Laravel Pennant
     * by the flag `{key}.{name}`, without it by the config switch under the
     * package's config file. The default is the switch's value when the
     * config leaves it out.
     *
     *     ->feature('transfers', config: 'transfers.enabled', default: true)
     *
     * Each package declares its own, and only its own: nothing declares a
     * feature for another package. `loadApiRoutesFrom()` and
     * `registerMcpServer()` ask the features named `api` and `mcp`. Keep a
     * security setting, such as `authorization.enabled`, a plain config
     * switch.
     *
     * Pass `everyone: true` for a feature that cannot differ per user, such
     * as a public API: it always takes the value for everyone, and its routes
     * check it before any other middleware runs.
     *
     * Pass `strict: true` for a switch that must be exactly `true` in the
     * config to count as on, so the env string `"true"` does not.
     */
    public function feature(string $name, string $config, bool $default, bool $everyone = false, bool $strict = false): self
    {
        if (preg_match('/^[a-z0-9]+([.-][a-z0-9]+)*$/', $name) !== 1) {
            throw new InvalidArgumentException("The feature name [{$name}] must be lowercase words joined by dots or hyphens.");
        }

        $this->features[$name] = ['config' => $config, 'default' => $default, 'everyone' => $everyone, 'strict' => $strict];

        return $this;
    }

    /**
     * Whether the package declared the feature, for a package that extends
     * others and reads a feature they may not have.
     */
    public function declares(string $feature): bool
    {
        return isset($this->features[$feature]);
    }

    /**
     * Whether one of the package's features is on for the signed-in user, or
     * for everyone when no one is signed in (see `Features`).
     */
    public function active(string $feature): bool
    {
        return app(Features::class)->active($this->key.'.'.$feature);
    }

    /**
     * Whether one of the package's features is on for the given user; null
     * asks the value for everyone.
     */
    public function activeFor(string $feature, mixed $user): bool
    {
        return app(Features::class)->activeFor($this->key.'.'.$feature, $user);
    }

    /**
     * The value a declared feature's config switch gives it, whatever its
     * Pennant flag says. Ask `active()` whether the feature is on.
     */
    public function configuredFeature(string $feature): bool
    {
        $declared = $this->features[$feature] ?? throw new InvalidArgumentException("The package [{$this->key}] declares no feature [{$feature}].");

        if ($declared['strict']) {
            return app(Repository::class)->get($this->configKey($declared['config']), $declared['default']) === true;
        }

        return $this->flag($declared['config'], $declared['default']);
    }

    /**
     * The fallback for `authorizes()` when the config says nothing. Passing
     * false does not make the package's surfaces safe for guests: it turns
     * the ability checks off, and only the route middleware authenticates.
     */
    public function authorization(bool $authorization = true): self
    {
        $this->authorization = $authorization;

        return $this;
    }

    /**
     * Whether the package checks its policies and abilities: its
     * `authorization.enabled` config key, or a plain `authorization` bool
     * from a config published before v2.1. On when neither is set, unless
     * the package's definition turned the fallback off with
     * `authorization(false)`. Off, every caller passes the package's ability
     * checks and `Authorizer::authenticated()`, guests included: the route
     * middleware is the only authentication, so never turn it off on a
     * surface served without authentication middleware.
     */
    public function authorizes(): bool
    {
        $value = app(Repository::class)->get($this->configKey('authorization'));

        if (is_array($value)) {
            return self::toBool($value['enabled'] ?? null, $this->authorization);
        }

        return self::toBool($value, $this->authorization);
    }

    /**
     * A boolean switch under the package's config file, such as
     * `routes.enabled`: env strings like `"false"` read as false, and an
     * absent or unreadable value falls back to the default.
     */
    public function flag(string $path, bool $default): bool
    {
        return self::toBool(app(Repository::class)->get($this->configKey($path)), $default);
    }

    /**
     * The full config key for a path under the package's config file.
     */
    public function configKey(string $path): string
    {
        return $this->key.'.'.$path;
    }

    /**
     * The path prefix of the package's JSON API routes: its `routes.prefix`
     * config key when that is a string - an empty one mounts the routes at
     * the root - else the package key.
     */
    public function routePrefix(): string
    {
        $prefix = app(Repository::class)->get($this->configKey('routes.prefix'));

        return is_string($prefix) ? $prefix : $this->key;
    }

    /**
     * The middleware of the package's JSON API routes: its
     * `routes.middleware` config key when that is a list of strings, else
     * `api` and `auth:api`. A single string, a keyed array or a list holding
     * anything but strings falls back to the default rather than guessing.
     *
     * @return list<string>
     */
    public function routeMiddleware(): array
    {
        $middleware = app(Repository::class)->get($this->configKey('routes.middleware'));

        if (! is_array($middleware) || ! array_is_list($middleware)) {
            return ['api', 'auth:api'];
        }

        $names = [];

        foreach ($middleware as $name) {
            if (! is_string($name)) {
                return ['api', 'auth:api'];
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * The tools the package's MCP server declares in its `TOOLS` constant;
     * none when the package has no server or the server declares no `TOOLS`.
     *
     * @return list<class-string<Tool>>
     */
    public function tools(): array
    {
        if ($this->server === null || ! defined($this->server.'::TOOLS')) {
            return [];
        }

        $tools = constant($this->server.'::TOOLS');

        if (! is_array($tools)) {
            return [];
        }

        $declared = [];

        foreach ($tools as $tool) {
            if (is_string($tool) && is_a($tool, Tool::class, true)) {
                $declared[] = $tool;
            }
        }

        return $declared;
    }

    private static function toBool(mixed $value, bool $default): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (! is_scalar($value)) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /**
     * Whether a class lives in the package's namespace.
     *
     * @param  object|class-string  $class
     */
    public function owns(object|string $class): bool
    {
        $name = ltrim(is_object($class) ? $class::class : $class, '\\');

        return str_starts_with($name, $this->namespace.'\\');
    }
}
