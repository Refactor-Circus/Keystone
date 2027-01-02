<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Contracts;

use Throwable;

/**
 * Fired when an action throws after its starting event, before the exception
 * reaches the caller. It carries what the starting event carried.
 *
 * Dispatched immediately: a failure usually rolls the surrounding transaction
 * back, so an event that waited for the commit would never fire. For the same
 * reason, what a listener writes on that connection inside the caller's
 * transaction is rolled back with it.
 *
 * An action that runs another one may fail because the inner one did; then
 * both fire their failed event. Use `DispatchesFailure` to dispatch it.
 * Listen to this interface to see every action fail.
 */
interface ActionFailedEvent
{
    public Throwable $exception { get; }
}
