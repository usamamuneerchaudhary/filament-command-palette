<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\ScoutUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\ScoutUserResource;

beforeEach(function () {
    if (! trait_exists('Laravel\\Scout\\Searchable')) {
        require_once __DIR__.'/../Fixtures/scout/Searchable.php';
    }

    config()->set('command-palette.providers', []);
    config()->set('command-palette.scout.enabled', true);
    config()->set('command-palette.record_search.max_results', 3);

    ScoutUser::$scoutTakes = [];
    $this->actingAsPaletteUser();
    Filament::getPanel('admin')->resources([ScoutUserResource::class]);
});

function scoutLabels(): array
{
    return array_column(Livewire::test(CommandPalette::class)->instance()->searchRecords('user'), 'label');
}

test('scout results outside the resource query do not use up the limit', function () {
    foreach (range(1, 10) as $i) {
        PaletteUser::query()->create(['name' => "Theirs {$i}", 'email' => "{$i}@theirs.test"]);
    }

    foreach (range(1, 4) as $i) {
        PaletteUser::query()->create(['name' => "Mine {$i}", 'email' => "{$i}@mine.test"]);
    }

    expect(scoutLabels())->toBe(['Mine 1', 'Mine 2', 'Mine 3']);
});

test('scout is asked once when the first page is enough', function () {
    PaletteUser::query()->delete();

    foreach (range(1, 4) as $i) {
        PaletteUser::query()->create(['name' => "Mine {$i}", 'email' => "{$i}@mine.test"]);
    }

    expect(scoutLabels())->toHaveCount(3)
        ->and(ScoutUser::$scoutTakes)->toBe([3]);
});
