<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Packages;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Laravel\Mcp\Server;
use RefactorCircus\Keystone\Audit\Contracts\AuditTrail;

/**
 * One package of the suite, as the shared runtime knows it.
 *
 * The key names the package's config file, route names and audit source
 * (`showroom`); the namespace is how a class is traced back to the package
 * that owns it, so base classes find their package without being told.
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
     * The package's own rule for who may read its history, in place of the
     * subject's `view` policy and the `viewAuditLog` ability.
     *
     * @var (Closure(?Authenticatable, Model|class-string<Model>|null): bool)|null
     */
    private ?Closure $historyCheck = null;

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

    public function authorization(bool $authorization = true): self
    {
        $this->authorization = $authorization;

        return $this;
    }

    /**
     * Decide who may read the package's history with the package's own rule,
     * such as the permission that guards the rest of its API, for a package
     * that does not authorize through policies. The check receives the user
     * and the subject asked about: a model, its class once the model is gone,
     * or null for the whole history.
     *
     * @param  Closure(?Authenticatable, Model|class-string<Model>|null): bool  $check
     */
    public function authorizeHistory(Closure $check): self
    {
        $this->historyCheck = $check;

        return $this;
    }

    public function decidesHistory(): bool
    {
        return $this->historyCheck !== null;
    }

    /**
     * Whether the package's own history rule lets the user read about the
     * subject. Without a rule, it does.
     *
     * @param  Model|class-string<Model>|null  $subject
     */
    public function allowsHistory(?Authenticatable $user, Model|string|null $subject = null): bool
    {
        return $this->historyCheck === null || ($this->historyCheck)($user, $subject) === true;
    }

    /**
     * Whether the package records to and reads from the suite's audit log:
     * only while one is installed (refactor-circus/keen), and unless the
     * package's `audit.enabled` config key turns it off. While it does not,
     * its history route and tool are not offered at all.
     */
    public function audits(): bool
    {
        return $this->flag('audit.enabled', true) && app(AuditTrail::class)->available();
    }

    /**
     * Whether the package checks its policies and abilities: its
     * `authorization.enabled` config key, or a plain `authorization` bool
     * from a config published before v2.1. On when neither is set, unless
     * the package's definition turned the fallback off with
     * `authorization(false)`. Off, any signed-in caller passes the package's
     * ability checks; the route middleware still authenticates them.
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
