<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Testing;

use RefactorCircus\Keystone\Http\Fetching\HostResolver;

/**
 * Answers host lookups from a list, since `Http::fake()` fakes the request
 * but not the lookup before it. A host that is not listed does not resolve.
 *
 *     $this->app->instance(HostResolver::class, new FakeHostResolver(['example.com' => ['93.184.215.14']]));
 */
final class FakeHostResolver implements HostResolver
{
    /**
     * Every host asked for, in order.
     *
     * @var list<string>
     */
    public array $asked = [];

    /**
     * @param  array<string, list<string>>  $hosts
     */
    public function __construct(private readonly array $hosts = []) {}

    /**
     * @return list<string>
     */
    public function resolve(string $host): array
    {
        $this->asked[] = $host;

        return $this->hosts[$host] ?? [];
    }
}
