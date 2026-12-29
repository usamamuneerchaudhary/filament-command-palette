<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Support\RecordReference;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\ResultActionsResource;

beforeEach(function () {
    config()->set('command-palette.providers', []);

    $this->actingAsPaletteUser();
    $this->record = PaletteUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    Filament::getPanel('admin')->resources([ResultActionsResource::class]);
    $this->palette = Livewire::test(CommandPalette::class)->instance();
});

function drillDownUrls(object $test): array
{
    $commands = $test->palette->loadChildren(RecordReference::id(ResultActionsResource::class, $test->record->getKey()))['commands'];

    return array_column($commands, 'url', 'label');
}

test('hidden and denied result actions are left out when stepping into a record', function () {
    expect(drillDownUrls($this))
        ->toHaveKey('Invoices', '/invoices')
        ->not->toHaveKeys(['Hidden export'])
        ->not->toHaveKeys(['Denied export']);
});

test('a result action with a script url is left out when stepping into a record', function () {
    expect(drillDownUrls($this))->not->toHaveKeys(['Website']);
});

test('result action closures receive the record', function () {
    $url = '/statements/'.$this->record->getKey();
    $preview = $this->palette->searchRecords('Ada')[0]['resultActions'];

    expect(drillDownUrls($this))->toHaveKey('Statement', $url)
        ->and(array_column($preview, 'url', 'label'))->toBe(['Invoices' => '/invoices', 'Statement' => $url]);
});
