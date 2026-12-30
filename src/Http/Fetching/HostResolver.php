<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Fetching;

interface HostResolver
{
    /**
     * Every address the host answers with, IPv4 and IPv6: a host that also
     * answers with an internal address has to be refused.
     *
     * @return list<string>
     */
    public function resolve(string $host): array;
}
