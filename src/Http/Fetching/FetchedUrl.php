<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Fetching;

final readonly class FetchedUrl
{
    /**
     * @param  string  $url  where the body came from, after redirects
     * @param  string|null  $mimeType  what the server declared, which is not proof of what the body is
     */
    public function __construct(
        public string $url,
        public string $body,
        public ?string $mimeType,
    ) {}
}
