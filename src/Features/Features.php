<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Features;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Laravel\Pennant\Contracts\FeatureScopeable;
use Laravel\Pennant\Contracts\FeatureScopeSerializeable;
use Laravel\Pennant\FeatureManager;
use RefactorCircus\Keystone\Features\Http\EnsureFeatureIsActive;
use RefactorCircus\Keystone\Packages\PackageRegistry;
use RefactorCircus\Keystone\Support\Surface;

/**
 * Whether a package's feature is on, by its full name: `showroom.transfers`
 * is the `transfers` feature the `showroom` package declared on its
 * definition.
 *
 * With Laravel Pennant installed, the Pennant flag of that name decides. The
 * flag's value for everyone starts at the feature's config switch, and a
 * user's follows the value for everyone. Pennant stores what it resolves, so
 * changing the config later does not move a flag that is already stored.
 * An application that defines the flag itself, in a provider's `boot()` or as
 * a feature class, keeps its own definition.
 *
 * Without Pennant, the config switch decides. Keystone never requires
 * Pennant: packages ask here, and never name Pennant themselves.
 *
 * A feature says whether something exists, not who may use it: permissions
 * are checked as well.
 */
final class Features
{
    public function __construct(private readonly PackageRegistry $packages) {}

    /**
     * Whether Pennant is installed and its provider registered.
     */
    public function usesPennant(): bool
    {
        return class_exists(FeatureManager::class) && $this->container()->bound(FeatureManager::class);
    }

    /**
     * Whether the feature is on for the signed-in user, or for everyone when
     * no one is signed in, as in a queued job.
     */
    public function active(string $name): bool
    {
        return $this->activeFor($name, $this->usesPennant() ? $this->container()->make(Surface::class)->actor() : null);
    }

    /**
     * Whether the feature is on for the user. Null, or a user Pennant cannot
     * hold a value for, asks the value for everyone.
     */
    public function activeFor(string $name, mixed $user): bool
    {
        $configured = $this->configured($name);

        if (! $this->usesPennant()) {
            return $configured;
        }

        $this->define($name);

        return $this->pennant()->for($this->scope($user))->active($name);
    }

    /**
     * Whether to register something that is wired up once, such as a route:
     * always with Pennant, whose flag can change at any time and differ per
     * user, so `middleware()` must guard it; otherwise the config switch.
     */
    public function registers(string $name): bool
    {
        $configured = $this->configured($name);

        return $this->usesPennant() || $configured;
    }

    /**
     * The middleware that answers 404 while the feature is off, for routes
     * registered because of `registers()`. Put it after the middleware that
     * signs the user in. Empty without Pennant, where a route whose feature
     * is off is never registered.
     *
     * @return list<string>
     */
    public function middleware(string $name): array
    {
        return $this->usesPennant() ? [EnsureFeatureIsActive::class.':'.$name] : [];
    }

    /**
     * Every feature the registered packages declare, by full name, with the
     * value its config switch gives it.
     *
     * @return array<string, bool>
     */
    public function all(): array
    {
        $features = [];

        foreach ($this->packages->all() as $package) {
            foreach (array_keys($package->features) as $feature) {
                $features[$package->key.'.'.$feature] = $package->configuredFeature($feature);
            }
        }

        return $features;
    }

    /**
     * Define a Pennant flag for every feature, so tools that list flags show
     * them before they are first checked. Flags already defined are kept.
     */
    public function defineAll(): void
    {
        if (! $this->usesPennant()) {
            return;
        }

        foreach (array_keys($this->all()) as $name) {
            $this->define($name);
        }
    }

    private function define(string $name): void
    {
        $pennant = $this->pennant();

        if (in_array($name, $pennant->defined(), true)) {
            return;
        }

        $pennant->define($name, fn (mixed $scope): bool => $scope === null
            ? $this->configured($name)
            : $this->pennant()->for(null)->active($name));
    }

    private function configured(string $name): bool
    {
        [$key, $feature] = array_pad(explode('.', $name, 2), 2, '');

        $package = $this->packages->find($key);

        if ($package === null || ! isset($package->features[$feature])) {
            throw new InvalidArgumentException("No registered package declares the feature [{$name}].");
        }

        return $package->configuredFeature($feature);
    }

    private function scope(mixed $user): mixed
    {
        return $user instanceof Model || $user instanceof FeatureScopeable || $user instanceof FeatureScopeSerializeable ? $user : null;
    }

    /**
     * The current container, asked each time: this instance is shared for the
     * process, while a long-lived server gives each request its own.
     */
    private function container(): Container
    {
        return Container::getInstance();
    }

    private function pennant(): FeatureManager
    {
        return $this->container()->make(FeatureManager::class);
    }
}
