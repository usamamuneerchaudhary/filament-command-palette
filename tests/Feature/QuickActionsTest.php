<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Exceptions\CommandNotAuthorized;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Support\RecordReference;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\QuickActionsResource;

beforeEach(function () {
    config()->set('command-palette.include_publish_views_command', false);
    config()->set('command-palette.cache.ttl', 0);
    config()->set('command-palette.record_search.min_characters', 1);

    $this->actingAsPaletteUser();
    Filament::getPanel('admin')->resources([QuickActionsResource::class]);
    QuickActionsResource::$archived = [];

    $this->ada = PaletteUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    $this->adaId = RecordReference::id(QuickActionsResource::class, $this->ada->getKey());
});

test('a record action runs on its own record, not a same-named command on the open page', function () {
    Livewire::test(CommandPalette::class)
        ->instance()
        ->runCommand('archive', 'ada', QuickActionsResource::class, null, $this->adaId);

    expect(QuickActionsResource::$archived)->toBe(['Ada']);
});

test('a record action for a record that is gone runs nothing', function () {
    $this->ada->delete();

    expect(fn () => Livewire::test(CommandPalette::class)
        ->instance()
        ->runCommand('archive', 'ada', QuickActionsResource::class, null, $this->adaId))
        ->toThrow(CommandNotAuthorized::class);

    expect(QuickActionsResource::$archived)->toBe([]);
});
