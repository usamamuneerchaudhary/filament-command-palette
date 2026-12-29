<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Support\RecordReference;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\CuratedSearchResource;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;

beforeEach(function () {
    config()->set('command-palette.providers', []);

    $this->actingAsPaletteUser();
    $this->ada = PaletteUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    PaletteUser::query()->create(['name' => 'Ada Secret', 'email' => 'secret@example.com']);
    Filament::getPanel('admin')->resources([CuratedSearchResource::class]);

    $this->results = Livewire::test(CommandPalette::class)->instance()->searchRecords('Ada');
});

test('a resource that replaces getGlobalSearchResults decides what is found', function () {
    expect(array_column($this->results, 'label'))->toBe(['Curated Ada', 'People report']);
});

test('a curated result for a record keeps its submenu', function () {
    expect($this->results[0]['id'])->toBe(RecordReference::id(CuratedSearchResource::class, $this->ada->getKey()))
        ->and($this->results[0]['drillable'])->toBeTrue();
});

test('a curated result without a record is a plain link', function () {
    expect($this->results[1])
        ->url->toBe('/reports/people')
        ->preview->toBe(['Period' => 'May'])
        ->drillable->toBeFalse();
});
