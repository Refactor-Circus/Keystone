<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Packages;

use Closure;
use RefactorCircus\Keystone\Exceptions\UnknownPackageException;

/**
 * Every package of the suite that is installed, by key.
 *
 * Each package registers itself from its service provider. Base classes then
 * find the package a class belongs to by namespace, and listeners such as an
 * audit log can name the package a change came from.
 */
final class PackageRegistry
{
    /**
     * @var array<string, Package>
     */
    private array $packages = [];

    /**
     * The package each class looked up so far belongs to, cleared whenever a
     * package registers: base classes ask on every request, tool and entry.
     *
     * @var array<string, ?Package>
     */
    private array $owners = [];

    /**
     * The callbacks given to `each()`, in the order they were added.
     *
     * @var list<Closure(Package): void>
     */
    private array $callbacks = [];

    /**
     * Store a package under its key. A new key is handed to every `each()`
     * callback, in the order they were added; a key already registered is
     * replaced without calling them again.
     */
    public function register(Package $package): Package
    {
        $this->owners = [];
        $new = ! isset($this->packages[$package->key]);
        $this->packages[$package->key] = $package;

        if ($new) {
            foreach ($this->callbacks as $callback) {
                $callback($package);
            }
        }

        return $package;
    }

    /**
     * Call back once for every package registered so far, in registration
     * order, and once for each package registered later under a new key -
     * so another package can add something to every package, whichever
     * provider runs first. A package the callback itself registers reaches
     * it too.
     *
     * Replacing a package under a key it already has does not call back
     * again, so a callback that needs the package later should keep its key
     * and resolve it through the registry, not hold on to the instance.
     *
     * @param  Closure(Package): void  $callback
     */
    public function each(Closure $callback): void
    {
        $visited = [];

        // Walk the live list until nothing is left, so a package registered
        // during the walk is reached once, in registration order.
        do {
            $pending = array_diff_key($this->packages, $visited);

            foreach (array_keys($pending) as $key) {
                $visited[$key] = true;
                $callback($this->packages[$key]);
            }
        } while ($pending !== []);

        $this->callbacks[] = $callback;
    }

    public function has(string $key): bool
    {
        return isset($this->packages[$key]);
    }

    public function find(string $key): ?Package
    {
        return $this->packages[$key] ?? null;
    }

    public function get(string $key): Package
    {
        return $this->find($key) ?? throw UnknownPackageException::forKey($key);
    }

    /**
     * The package a class belongs to: the one with the longest matching
     * namespace, so `Acme\Shop` never claims a class of `Acme\ShopPlus`.
     *
     * @param  object|class-string  $class
     */
    public function for(object|string $class): ?Package
    {
        $name = is_object($class) ? $class::class : $class;

        if (array_key_exists($name, $this->owners)) {
            return $this->owners[$name];
        }

        $match = null;

        foreach ($this->packages as $package) {
            if ($package->owns($name) && strlen($package->namespace) > strlen($match->namespace ?? '')) {
                $match = $package;
            }
        }

        return $this->owners[$name] = $match;
    }

    /**
     * @param  object|class-string  $class
     */
    public function forOrFail(object|string $class): Package
    {
        return $this->for($class) ?? throw UnknownPackageException::forClass(is_object($class) ? $class::class : $class);
    }

    /**
     * @return array<string, Package>
     */
    public function all(): array
    {
        return $this->packages;
    }
}
