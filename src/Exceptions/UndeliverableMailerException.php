<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Exceptions;

use LogicException;

/**
 * A message was about to go through a mailer that keeps it instead of
 * sending it.
 */
final class UndeliverableMailerException extends LogicException
{
    public static function forMailer(string $mailer, string $keeping): self
    {
        return new self($mailer === $keeping
            ? "The mailer [{$mailer}] does not deliver mail, so nothing was sent."
            : "The mailer [{$mailer}] can hand a message to [{$keeping}], which does not deliver mail, so nothing was sent.");
    }
}
