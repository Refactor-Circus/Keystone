<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use RefactorCircus\Keystone\Contracts\ActionFailedEvent;
use RefactorCircus\Keystone\Tests\Fixtures\Events\WidgetShippingFailedActionEvent;

it('reaches listeners of the contract with the exception', function (): void {
    $heard = [];
    Event::listen(ActionFailedEvent::class, function (ActionFailedEvent $event) use (&$heard): void {
        $heard[] = $event;
    });

    $exception = new RuntimeException('Out of boxes.');
    WidgetShippingFailedActionEvent::dispatch($exception, 'W-1');

    expect($heard)->toHaveCount(1)
        ->and($heard[0]->exception)->toBe($exception)
        ->and($heard[0])->toHaveProperty('widget', 'W-1');
});

it('fires inside a transaction that is then rolled back', function (): void {
    $heard = 0;
    Event::listen(ActionFailedEvent::class, function () use (&$heard): void {
        $heard++;
    });

    expect(fn () => DB::transaction(function (): never {
        $exception = new RuntimeException('Out of boxes.');
        WidgetShippingFailedActionEvent::dispatch($exception, 'W-1');

        throw $exception;
    }))->toThrow(RuntimeException::class, 'Out of boxes.')
        ->and($heard)->toBe(1);
});

it('reports a listener that throws instead of passing it on', function (): void {
    Exceptions::fake();
    Event::listen(ActionFailedEvent::class, fn () => throw new LogicException('The listener broke.'));

    WidgetShippingFailedActionEvent::dispatch(new RuntimeException('Out of boxes.'), 'W-1');

    Exceptions::assertReported(fn (LogicException $exception): bool => $exception->getMessage() === 'The listener broke.');
});
