<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Fetching;

/**
 * What one fetch may use. The time covers the whole fetch, redirects
 * included, in seconds.
 */
final readonly class FetchLimits
{
    /**
     * @param  list<string>  $schemes
     * @param  list<int>  $ports
     */
    public function __construct(
        public int $maxBytes = 10 * 1024 * 1024,
        public float $timeout = 15,
        public float $connectTimeout = 5,
        public int $maxRedirects = 3,
        public array $schemes = ['https'],
        public array $ports = [443],
    ) {}
}
