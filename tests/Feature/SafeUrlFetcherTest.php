<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RefactorCircus\Keystone\Exceptions\UrlFetchException;
use RefactorCircus\Keystone\Http\Fetching\DnsHostResolver;
use RefactorCircus\Keystone\Http\Fetching\FetchedUrl;
use RefactorCircus\Keystone\Http\Fetching\FetchFailure;
use RefactorCircus\Keystone\Http\Fetching\FetchLimits;
use RefactorCircus\Keystone\Http\Fetching\HostResolver;
use RefactorCircus\Keystone\Http\Fetching\PublicAddress;
use RefactorCircus\Keystone\Http\Fetching\SafeUrlFetcher;
use RefactorCircus\Keystone\Testing\FakeHostResolver;

const PUBLIC_IP = '93.184.215.14';

beforeEach(function (): void {
    $this->hosts = new FakeHostResolver([
        'files.example.com' => [PUBLIC_IP, '2606:2800:21f:cb07:6820:80da:af6b:8b2c'],
        'cdn.example.com' => ['93.184.215.15'],
        'six.example.com' => ['2606:2800:21f:cb07:6820:80da:af6b:8b2c'],
        'internal.example.com' => ['10.0.0.5'],
        'mixed.example.com' => [PUBLIC_IP, '169.254.169.254'],
    ]);
    $this->app->instance(HostResolver::class, $this->hosts);
});

function fetchUrl(string $url, FetchLimits $limits = new FetchLimits, ?Closure $vet = null): FetchedUrl
{
    return app(SafeUrlFetcher::class)->fetch($url, $limits, $vet);
}

function fetchFailure(string $url, FetchLimits $limits = new FetchLimits): ?FetchFailure
{
    try {
        fetchUrl($url, $limits);
    } catch (UrlFetchException $e) {
        return $e->failure;
    }

    return null;
}

it('fetches a public url, pinned to the address it checked', function (): void {
    $options = [];
    Http::fake(function (Request $request, array $sent) use (&$options) {
        $options = $sent;

        return Http::response('body', 200, ['Content-Type' => 'Application/PDF; charset=binary']);
    });

    $fetched = fetchUrl('https://files.example.com/a.pdf?x=1#page');

    expect($fetched->url)->toBe('https://files.example.com/a.pdf?x=1')
        ->and($fetched->body)->toBe('body')
        ->and($fetched->mimeType)->toBe('application/pdf')
        ->and($options['curl'][CURLOPT_RESOLVE])->toBe(['files.example.com:443:'.PUBLIC_IP])
        ->and($options['allow_redirects'])->toBeFalse()
        ->and($options['decode_content'])->toBeFalse()
        ->and($options['proxy'])->toBe('')
        ->and($options['timeout'])->toBeLessThanOrEqual(15)
        ->and($options['connect_timeout'])->toBe(5.0);
});

it('pins an ipv6 address in brackets', function (): void {
    $options = [];
    Http::fake(function (Request $request, array $sent) use (&$options) {
        $options = $sent;

        return Http::response('body');
    });

    expect(fetchUrl('https://six.example.com/')->mimeType)->toBeNull()
        ->and($options['curl'][CURLOPT_RESOLVE])->toBe(['six.example.com:443:[2606:2800:21f:cb07:6820:80da:af6b:8b2c]']);
});

it('sends nothing to a url it refuses', function (string $url): void {
    Http::fake();

    expect(fetchFailure($url))->toBe(FetchFailure::Refused);

    Http::assertNothingSent();
})->with([
    'plain http' => 'http://files.example.com/',
    'another scheme' => 'file:///etc/passwd',
    'no scheme' => '//files.example.com/',
    'another port' => 'https://files.example.com:8443/',
    'credentials' => 'https://user:pass@files.example.com/',
    'a line break' => "https://files.example.com/\r\nX: y",
    'a backslash' => 'https://files.example.com\\@internal.example.com/',
    'an unparseable url' => 'https:///path',
    'a trailing dot' => 'https://files.example.com./',
    'a non-ascii host' => 'https://fïles.example.com/',
    'a decimal host' => 'https://2130706433/',
    'a hex host' => 'https://0x7f000001/',
    'a short host' => 'https://127.1/',
    'loopback' => 'https://127.0.0.1/',
    'ipv6 loopback' => 'https://[::1]/',
    'a mapped address' => 'https://[::ffff:169.254.169.254]/',
    'the metadata address' => 'https://169.254.169.254/latest/meta-data/',
    'a host on a private address' => 'https://internal.example.com/',
    'a host with one private address' => 'https://mixed.example.com/',
    'a host that does not resolve' => 'https://missing.example.com/',
]);

it('says the same of a private host and one that does not resolve', function (): void {
    $messages = array_map(function (string $url): string {
        try {
            fetchUrl($url);
        } catch (UrlFetchException $e) {
            return $e->getMessage();
        }

        return '';
    }, ['https://internal.example.com/', 'https://missing.example.com/']);

    expect($messages)->toBe(array_fill(0, 2, 'The URL does not lead to a public address.'));
});

it('allows http and other ports when asked to', function (): void {
    $pins = [];
    Http::fake(function (Request $request, array $sent) use (&$pins) {
        $pins[] = $sent['curl'][CURLOPT_RESOLVE][0];

        return Http::response('body');
    });
    $limits = new FetchLimits(schemes: ['http', 'https'], ports: [80, 8443]);

    fetchUrl('http://files.example.com/', $limits);
    fetchUrl('https://files.example.com:8443/', $limits);

    expect($pins)->toBe(['files.example.com:80:'.PUBLIC_IP, 'files.example.com:8443:'.PUBLIC_IP]);
});

it('follows redirects, checking and pinning each hop', function (): void {
    $pins = [];
    Http::fake(function (Request $request, array $sent) use (&$pins) {
        $pins[$request->url()] = $sent['curl'][CURLOPT_RESOLVE][0];

        return match ($request->url()) {
            'https://files.example.com/a/start' => Http::response('', 302, ['Location' => '../next']),
            'https://files.example.com/next' => Http::response('', 307, ['Location' => '//cdn.example.com/end']),
            default => Http::response('done'),
        };
    });

    expect(fetchUrl('https://files.example.com/a/start')->url)->toBe('https://cdn.example.com/end')
        ->and($pins)->toBe([
            'https://files.example.com/a/start' => 'files.example.com:443:'.PUBLIC_IP,
            'https://files.example.com/next' => 'files.example.com:443:'.PUBLIC_IP,
            'https://cdn.example.com/end' => 'cdn.example.com:443:93.184.215.15',
        ]);
});

it('does not follow a redirect somewhere it would refuse', function (string $location): void {
    Http::fake(['files.example.com/*' => Http::response('', 302, ['Location' => $location])]);

    expect(fetchFailure('https://files.example.com/start'))->toBe(FetchFailure::Refused);

    Http::assertSentCount(1);
})->with(['https://internal.example.com/', 'http://files.example.com/', 'https://169.254.169.254/', 'file:///etc/passwd']);

it('stops after the last redirect it may follow', function (): void {
    Http::fake(['*' => Http::response('', 302, ['Location' => '/again'])]);

    expect(fetchFailure('https://files.example.com/', new FetchLimits(maxRedirects: 2)))->toBe(FetchFailure::TooManyRedirects);

    Http::assertSentCount(3);
});

it('lets the caller refuse a hop', function (): void {
    Http::fake(['*' => Http::response('', 302, ['Location' => 'https://cdn.example.com/'])]);
    $vet = fn (string $url) => str_contains($url, 'cdn') ? throw new DomainException($url) : null;

    expect(fn () => fetchUrl('https://files.example.com/', vet: $vet))->toThrow(DomainException::class, 'https://cdn.example.com/');

    Http::assertSentCount(1);
});

it('refuses a body over the cap', function (): void {
    Http::fake(['*' => Http::response('12345')]);

    expect(fetchFailure('https://files.example.com/', new FetchLimits(maxBytes: 4)))->toBe(FetchFailure::TooLarge)
        ->and(fetchFailure('https://files.example.com/', new FetchLimits(maxBytes: 5)))->toBeNull();
});

it('stops a transfer that passes the cap', function (): void {
    Http::fake(function (Request $request, array $sent) {
        try {
            $sent['progress'](0, 11, 0, 0);
        } catch (RuntimeException $e) {
            throw new ConnectionException('wrapped', 0, $e);
        }

        return Http::response('body');
    });

    expect(fetchFailure('https://files.example.com/', new FetchLimits(maxBytes: 10)))->toBe(FetchFailure::TooLarge)
        ->and(fetchFailure('https://files.example.com/', new FetchLimits(maxBytes: 11)))->toBeNull();
});

it('reports a fetch that fails', function (mixed $response): void {
    Http::fake(['*' => $response]);

    expect(fetchFailure('https://files.example.com/'))->toBe(FetchFailure::Failed);
})->with([
    'an error status' => fn () => Http::response('no', 404),
    'a redirect to nowhere' => fn () => Http::response('', 302),
    'a compressed body' => fn () => Http::response('x', 200, ['Content-Encoding' => 'gzip']),
    'no connection' => fn () => Http::failedConnection(),
]);

it('counts the time over the whole fetch', function (): void {
    Http::fake();

    expect(fetchFailure('https://files.example.com/', new FetchLimits(timeout: 0)))->toBe(FetchFailure::Failed);

    Http::assertNothingSent();
});

it('knows a public address', function (string $address, bool $public): void {
    expect(PublicAddress::allows($address))->toBe($public);
})->with([
    [PUBLIC_IP, true],
    ['2606:2800:21f:cb07:6820:80da:af6b:8b2c', true],
    ['0.0.0.0', false],
    ['10.0.0.1', false],
    ['100.64.0.1', false],
    ['100.100.100.200', false],
    ['127.0.0.1', false],
    ['168.63.129.16', false],
    ['169.254.169.254', false],
    ['172.16.0.1', false],
    ['192.0.0.192', false],
    ['192.168.1.1', false],
    ['198.18.0.1', false],
    ['224.0.0.1', false],
    ['255.255.255.255', false],
    ['::', false],
    ['::1', false],
    ['::ffff:93.184.215.14', false],
    ['::ffff:a9fe:a9fe', false],
    ['::127.0.0.1', false],
    ['64:ff9b::a9fe:a9fe', false],
    ['2001:0:a9fe:a9fe::1', false],
    ['2002:a9fe:a9fe::1', false],
    ['2001:db8::1', false],
    ['fc00::1', false],
    ['fd00:ec2::254', false],
    ['fe80::1', false],
    ['ff02::1', false],
    ['not an address', false],
]);

it('looks hosts up in dns unless the host says otherwise', function (): void {
    $this->app->forgetInstance(HostResolver::class);

    expect(app(HostResolver::class))->toBeInstanceOf(DnsHostResolver::class)
        ->and(app(HostResolver::class)->resolve('localhost'))->toContain('127.0.0.1');
});

it('answers a caller with a 422', function (): void {
    $response = UrlFetchException::notPublic()->render();

    expect($response->getStatusCode())->toBe(422)
        ->and((string) $response->getContent())->toBe('{"message":"The URL does not lead to a public address."}');
});
