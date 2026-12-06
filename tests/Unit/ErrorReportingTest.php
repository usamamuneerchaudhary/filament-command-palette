<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Unit;

use Acme\Thrower;
use Filament\Panel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use RuntimeException;
use Throwable;
use Usamamuneerchaudhary\CommandPalette\Contracts\CommandProvider;
use Usamamuneerchaudhary\CommandPalette\Support\CommandRegistry;
use Usamamuneerchaudhary\CommandPalette\Support\ErrorReporter;

/**
 * The palette runs on every open and keystroke. A broken provider used to
 * report the same error every time, for every user.
 */
beforeEach(function () {
    Exceptions::fake();

    config()->set('command-palette.providers', [new AlwaysBrokenProvider]);
    config()->set('command-palette.search_providers', []);
    config()->set('command-palette.include_publish_views_command', false);
    config()->set('command-palette.cache.ttl', 0);
});

function openPalette(int $times): void
{
    foreach (range(1, $times) as $ignored) {
        (new CommandRegistry)->all(Panel::make()->id('testing')->path('testing'));
    }
}

test('the same failure is reported once, however often the palette opens', function () {
    openPalette(25);

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'Resource is misconfigured');
});

test('it is reported again once the throttle window has passed', function () {
    openPalette(3);
    Cache::flush(); // the window expiring

    openPalette(3);

    Exceptions::assertReportedCount(2);
});

test('different failures are each reported', function () {
    ErrorReporter::report(new RuntimeException('first'));
    ErrorReporter::report(new RuntimeException('second, thrown from another line'));

    Exceptions::assertReportedCount(2);
});

test('a throttle of 0 reports every occurrence', function () {
    config()->set('command-palette.error_reporting.throttle', 0);

    openPalette(5);

    Exceptions::assertReportedCount(5);
});

test('it still reports when the cache is unavailable', function () {
    Cache::shouldReceive('add')->andThrow(new RuntimeException('cache is down'));

    openPalette(2);

    Exceptions::assertReportedCount(2);
});

test('the same bug matches even when the message differs', function () {
    $make = fn (int $id) => new RuntimeException("Record {$id} not found");

    expect(ErrorReporter::fingerprint($make(1)))->toBe(ErrorReporter::fingerprint($make(2)));
});

test('the same failure in two providers is reported for each of them', function () {
    config()->set('command-palette.providers', [new BrokenPostsProvider, new BrokenOrdersProvider]);

    openPalette(5);

    Exceptions::assertReportedCount(2);
});

test('a framework exception is told apart by the code that triggered it', function () {
    $first = rescue(fn () => collect()->firstMissingMacro(), fn (Throwable $e) => $e, false);
    $second = rescue(fn () => collect()->secondMissingMacro(), fn (Throwable $e) => $e, false);

    expect($first->getFile())->toContain(DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)
        ->and($first->getFile().':'.$first->getLine())->toBe($second->getFile().':'.$second->getLine())
        ->and(ErrorReporter::fingerprint($first))->not->toBe(ErrorReporter::fingerprint($second));
});

test('two different vendor failures reached from the same caller are told apart', function () {
    require_once __DIR__.'/../Fixtures/vendor/acme/Thrower.php';

    $call = fn (string $method): Throwable => rescue(fn () => Thrower::{$method}(), fn (Throwable $e) => $e, false);

    $first = $call('first');
    $second = $call('second');

    expect($first->getFile())->toContain(DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)
        ->and($first->getLine())->not->toBe($second->getLine())
        ->and(ErrorReporter::fingerprint($first))->not->toBe(ErrorReporter::fingerprint($second));
});

final class AlwaysBrokenProvider implements CommandProvider
{
    public function commands(Panel $panel): iterable
    {
        throw new RuntimeException('Resource is misconfigured');
    }
}

abstract class BrokenBySharedCode implements CommandProvider
{
    public function commands(Panel $panel): iterable
    {
        throw new RuntimeException('Column "title" does not exist');
    }
}

final class BrokenPostsProvider extends BrokenBySharedCode {}

final class BrokenOrdersProvider extends BrokenBySharedCode {}
