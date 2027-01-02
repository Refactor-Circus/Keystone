<?php

declare(strict_types=1);

namespace RefactorCircus\Keystone\Events;

use Throwable;

/**
 * Dispatches an `ActionFailedEvent`, in place of Laravel's `Dispatchable`.
 *
 * The caller is about to rethrow the action's exception, and must get that
 * one: a listener that throws is reported instead. A listener that cannot
 * reach the database would otherwise hide why the action failed.
 *
 *     try {
 *         $widget = $this->perform($data);
 *     } catch (Throwable $exception) {
 *         WidgetCreatingFailedActionEvent::dispatch($exception, $data);
 *
 *         throw $exception;
 *     }
 */
trait DispatchesFailure
{
    public static function dispatch(mixed ...$arguments): void
    {
        try {
            event(new self(...$arguments)); // @phpstan-ignore argument.type
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
