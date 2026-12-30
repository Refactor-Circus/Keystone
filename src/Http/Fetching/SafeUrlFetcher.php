<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Http\Fetching;

use Closure;
use GuzzleHttp\Exception\TransferException;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use Psr\Http\Message\UriInterface;
use RefactorCircus\Keystone\Exceptions\UrlFetchException;
use RuntimeException;

/**
 * Fetches a URL someone else supplied, without being sent to an internal
 * address.
 *
 * A host checked by name and then handed to an HTTP client is looked up
 * twice, and a short-lived record can answer the two differently. Here the
 * host is resolved once, every address it answers with has to be public, and
 * the connection is pinned to one of those. Redirects are followed by hand, so
 * each hop is checked and pinned before it is connected.
 */
final readonly class SafeUrlFetcher
{
    public function __construct(private Factory $http, private HostResolver $hosts) {}

    /**
     * @param  (Closure(string): void)|null  $vet  a further check of every URL before it is connected, throwing to refuse it
     *
     * @throws UrlFetchException
     */
    public function fetch(string $url, FetchLimits $limits = new FetchLimits, ?Closure $vet = null): FetchedUrl
    {
        $deadline = microtime(true) + $limits->timeout;
        $uri = $this->parse($url);

        for ($hop = 0; $hop <= $limits->maxRedirects; $hop++) {
            if ($vet instanceof Closure) {
                $vet((string) $uri);
            }

            $address = $this->addressFor($uri, $limits);
            $response = $this->request($uri, $address, $limits, $deadline - microtime(true));
            $location = trim($response->header('Location'));

            if (! in_array($response->status(), [301, 302, 303, 307, 308], true) || $location === '') {
                return $this->result($uri, $response);
            }

            $uri = $this->parse($location, $uri);
        }

        throw UrlFetchException::tooManyRedirects();
    }

    private function parse(string $url, ?UriInterface $base = null): UriInterface
    {
        // Whitespace, control characters and backslashes are read differently
        // by different URL parsers.
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $url) === 1) {
            throw UrlFetchException::malformed();
        }

        try {
            $uri = new Uri($url);

            return ($base instanceof UriInterface ? UriResolver::resolve($base, $uri) : $uri)->withFragment('');
        } catch (MalformedUriException|InvalidArgumentException) {
            throw UrlFetchException::malformed();
        }
    }

    /**
     * The one address the connection may use.
     */
    private function addressFor(UriInterface $uri, FetchLimits $limits): string
    {
        $host = $uri->getHost();
        $port = $this->port($uri);

        if ($uri->getUserInfo() !== '' || ! in_array($uri->getScheme(), $limits->schemes, true) || ! in_array($port, $limits->ports, true)) {
            throw UrlFetchException::malformed();
        }

        $literal = trim($host, '[]');

        if (filter_var($literal, FILTER_VALIDATE_IP) !== false) {
            return PublicAddress::allows($literal) ? $literal : throw UrlFetchException::notPublic();
        }

        // The pin below only holds for a name libcurl keeps as it is: it
        // rewrites a trailing dot, a non-ASCII name and a numeric host such as
        // 2130706433 or 0x7f.1, and would look those up itself.
        if (preg_match('/^(?:[a-z0-9_](?:[a-z0-9_-]*[a-z0-9_])?\.)*[a-z](?:[a-z0-9-]*[a-z0-9])?$/i', $host) !== 1) {
            throw UrlFetchException::malformed();
        }

        $addresses = $this->hosts->resolve($host);

        if ($addresses === [] || ! array_all($addresses, PublicAddress::allows(...))) {
            throw UrlFetchException::notPublic();
        }

        return $addresses[0];
    }

    private function port(UriInterface $uri): int
    {
        return $uri->getPort() ?? ($uri->getScheme() === 'http' ? 80 : 443);
    }

    private function request(UriInterface $uri, string $address, FetchLimits $limits, float $secondsLeft): Response
    {
        if ($secondsLeft <= 0) {
            throw UrlFetchException::failed();
        }

        $tooLarge = false;
        $pinned = str_contains($address, ':') ? "[{$address}]" : $address;

        try {
            $response = $this->http
                ->withOptions([
                    'allow_redirects' => false,
                    // A compressed body could unpack to far more than the cap.
                    'decode_content' => false,
                    // A proxy would look the host up again, past the pin.
                    'proxy' => '',
                    'curl' => [CURLOPT_RESOLVE => ["{$uri->getHost()}:{$this->port($uri)}:{$pinned}"]],
                    'progress' => function (int|float $total, int|float $received) use ($limits, &$tooLarge): void {
                        if ($total > $limits->maxBytes || $received > $limits->maxBytes) {
                            $tooLarge = true;

                            throw new RuntimeException('The body passed the size cap.');
                        }
                    },
                ])
                ->withHeaders(['Accept-Encoding' => 'identity'])
                ->timeout($secondsLeft)
                ->connectTimeout(min($limits->connectTimeout, $secondsLeft))
                ->get((string) $uri);
        } catch (ConnectionException|TransferException $e) {
            throw $tooLarge ? UrlFetchException::tooLarge() : UrlFetchException::failed($e);
        }

        // Not every handler reports progress.
        if (strlen($response->body()) > $limits->maxBytes) {
            throw UrlFetchException::tooLarge();
        }

        return $response;
    }

    private function result(UriInterface $uri, Response $response): FetchedUrl
    {
        $encoding = strtolower(trim($response->header('Content-Encoding')));

        if (! $response->successful() || ! in_array($encoding, ['', 'identity'], true)) {
            throw UrlFetchException::failed();
        }

        $mimeType = trim(explode(';', $response->header('Content-Type'))[0]);

        return new FetchedUrl((string) $uri, $response->body(), $mimeType === '' ? null : strtolower($mimeType));
    }
}
