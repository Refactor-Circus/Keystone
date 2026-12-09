<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Event;
use RefactorCircus\Keystone\Contracts\Trackable;
use RefactorCircus\Keystone\Tests\Fixtures\Tracking\Readme\CheckoutCompletedActionEvent;

function trackingPackageFile(string $path): string
{
    return (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);
}

function trackingReadmeSection(string $heading): string
{
    $readme = trackingPackageFile('README.md');
    $start = strpos($readme, "\n## {$heading}\n");

    expect($start)->not->toBeFalse();

    $section = substr($readme, (int) $start + strlen("\n## {$heading}\n"));
    $next = strpos($section, "\n## ");

    return $next === false ? $section : substr($section, 0, $next);
}

it('runs the readme example, whose trackAs() overrides the trait', function (): void {
    $actor = new GenericUser(['id' => 1]);
    $event = new CheckoutCompletedActionEvent('ord_1', 49.5, 'EUR', $actor);

    expect($event)->toBeInstanceOf(Trackable::class)
        ->and($event->trackAs())->toBe('Order Completed')
        ->and($event->trackProperties())->toBe(['order_id' => 'ord_1', 'total' => 49.5, 'currency' => 'EUR'])
        ->and($event->trackUser())->toBe($actor);
});

it('shows the readme example exactly as the tested class', function (): void {
    $fixture = trackingPackageFile('tests/Fixtures/Tracking/Readme/CheckoutCompletedActionEvent.php');
    $section = trackingReadmeSection('Tracking seams');

    preg_match_all('/^use [^;]+;$/m', $fixture, $imports);
    $class = substr($fixture, (int) strpos($fixture, 'final readonly class'));

    expect($imports[0])->not->toBeEmpty()
        ->and($section)->toContain(trim($class))
        ->toContain('return TrackedEventName::OrderCompleted->value;');

    foreach ($imports[0] as $import) {
        expect($section)->toContain($import);
    }
});

it('requires nothing beyond php and laravel/framework', function (): void {
    /** @var array{require: array<string, string>} $composer */
    $composer = json_decode(trackingPackageFile('composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($composer['require'])->toBe([
        'php' => '^8.5',
        'laravel/framework' => '^13.35',
    ]);
});

it('registers no listener for Trackable events', function (): void {
    expect(Event::getRawListeners())->not->toHaveKey(Trackable::class);
});

it('lists the tracking seams in the readme table', function (): void {
    $table = trackingReadmeSection('What it provides');

    expect($table)
        ->toContain('| `Contracts\Trackable`')
        ->toContain('| `Concerns\TracksEvent`')
        ->toContain('| `Enums\TrackedEventName`');
});

it('documents the tracking seams right after the audit seams', function (): void {
    $readme = trackingPackageFile('README.md');
    $audit = strpos($readme, "\n## Audit seams\n");
    $tracking = strpos($readme, "\n## Tracking seams\n");

    expect($audit)->not->toBeFalse()
        ->and($tracking)->not->toBeFalse()
        ->and(strpos($readme, "\n## ", (int) $audit + 1))->toBe($tracking);

    expect(trackingReadmeSection('Tracking seams'))
        ->toContain('Contracts\Trackable')
        ->toContain('Concerns\TracksEvent')
        ->toContain('Enums\TrackedEventName')
        ->toContain('implements ActionFinishedEvent, Trackable')
        ->toContain('refactor-circus/spotlight');
});

it('records the tracking seams as added in the unreleased changelog', function (): void {
    $changelog = trackingPackageFile('CHANGELOG.md');
    $heading = '## [Unreleased](https://github.com/Refactor-Circus/Keystone/compare/v2.1.0...main)';
    $start = strpos($changelog, $heading);

    expect($start)->not->toBeFalse();

    $unreleased = substr($changelog, (int) $start + strlen($heading));
    $unreleased = substr($unreleased, 0, (int) strpos($unreleased, "\n## ["));

    expect($unreleased)
        ->toContain('### Added')
        ->toContain('Contracts\Trackable')
        ->toContain('Concerns\TracksEvent')
        ->toContain('Enums\TrackedEventName')
        ->toContain('2.2.x-dev');
});

it('aliases the main branch to 2.2.x-dev', function (): void {
    /** @var array{extra: array{branch-alias: array{dev-main: string}}} $composer */
    $composer = json_decode(trackingPackageFile('composer.json'), true, flags: JSON_THROW_ON_ERROR);

    expect($composer['extra']['branch-alias']['dev-main'])->toBe('2.2.x-dev');
});
