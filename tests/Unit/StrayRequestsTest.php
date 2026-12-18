<?php

declare(strict_types=1);

use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;

it('fails a test that makes an HTTP request nothing fakes', function (): void {
    expect(fn () => Http::get('https://example.test/unfaked'))->toThrow(StrayRequestException::class);
});

it('still answers a faked request', function (): void {
    Http::fake(['example.test/*' => Http::response(['ok' => true])]);

    expect(Http::get('https://example.test/faked')->json('ok'))->toBeTrue();
});
