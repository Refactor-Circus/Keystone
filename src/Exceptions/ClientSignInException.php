<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Exceptions;

use RuntimeException;
use Throwable;

/**
 * An outside service gave a client no token, so nothing was sent to it.
 */
final class ClientSignInException extends RuntimeException
{
    public static function refused(string $service, Throwable $previous): self
    {
        return new self("Could not sign in to [{$service}].", 0, $previous);
    }

    public static function withoutToken(string $service): self
    {
        return new self("[{$service}] answered the sign-in without a token.");
    }
}
