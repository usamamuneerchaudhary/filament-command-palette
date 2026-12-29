<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Exceptions\CommandNotAuthorized;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\SearchableUserResource;

beforeEach(function () {
    config()->set('command-palette.providers', []);
    config()->set('command-palette.record_search.max_attempts_per_minute', 2);

    $this->actingAsPaletteUser();
    Filament::getPanel('admin')->resources([SearchableUserResource::class]);
    $this->palette = Livewire::test(CommandPalette::class)->instance();
});

function queriesForUnknownCommand(object $test, string $query, int $times): array
{
    DB::enableQueryLog();

    for ($i = 0; $i < $times; $i++) {
        try {
            $test->palette->runCommand('unknown', $query);
        } catch (CommandNotAuthorized) {
            // An unknown id is always refused.
        }
    }

    return DB::getQueryLog();
}

test('looking a command up by its search term is rate limited', function () {
    expect(queriesForUnknownCommand($this, 'ada', 5))->toHaveCount(2);
});

test('looking a command up shortens the search term', function () {
    config()->set('command-palette.record_search.max_characters', 10);

    $queries = queriesForUnknownCommand($this, str_repeat('ab ', 50), 1);

    expect(substr_count($queries[0]['query'], 'like'))->toBe(4);
});

test('typing in the palette does not use up command lookups', function () {
    $this->palette->searchRecords('ada');
    $this->palette->searchRecords('ada');

    expect($this->palette->searchRecords('Tester'))->toBe([])
        ->and(queriesForUnknownCommand($this, 'ada', 1))->toHaveCount(1);
});
