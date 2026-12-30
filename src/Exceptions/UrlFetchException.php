<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Exceptions;

use RefactorCircus\Keystone\Http\Fetching\FetchFailure;
use Throwable;

/**
 * A URL that was refused, or whose fetch did not finish.
 *
 * The messages are safe to show the caller: none says which address a host
 * resolved to, or whether it resolved at all.
 */
final class UrlFetchException extends PackageException
{
    protected int $status = 422;

    private function __construct(string $message, public readonly FetchFailure $failure, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function malformed(): self
    {
        return new self('The URL is not one that can be fetched.', FetchFailure::Refused);
    }

    public static function notPublic(): self
    {
        return new self('The URL does not lead to a public address.', FetchFailure::Refused);
    }

    public static function failed(?Throwable $previous = null): self
    {
        return new self('The URL could not be fetched.', FetchFailure::Failed, $previous);
    }

    public static function tooLarge(): self
    {
        return new self('The file at the URL is too large.', FetchFailure::TooLarge);
    }

    public static function tooManyRedirects(): self
    {
        return new self('The URL redirected too many times.', FetchFailure::TooManyRedirects);
    }
}
