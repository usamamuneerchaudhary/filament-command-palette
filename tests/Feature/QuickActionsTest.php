<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Exceptions;
use Livewire\Livewire;
use RuntimeException;
use Usamamuneerchaudhary\CommandPalette\Exceptions\CommandNotAuthorized;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;
use Usamamuneerchaudhary\CommandPalette\Support\RecordReference;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\FailingRecordActionsResource;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\QuickActionsResource;

beforeEach(function () {
    config()->set('command-palette.include_publish_views_command', false);
    config()->set('command-palette.cache.ttl', 0);
    config()->set('command-palette.record_search.min_characters', 1);

    $this->actingAsPaletteUser();
    Filament::getPanel('admin')->resources([QuickActionsResource::class]);
    QuickActionsResource::$log = [];

    $this->ada = PaletteUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.com']);
    $this->adaId = RecordReference::id(QuickActionsResource::class, $this->ada->getKey());
});

test('record results carry the quick actions the user may run', function (?string $scope) {
    $results = Livewire::test(CommandPalette::class)->instance()->searchRecords('Ada', $scope);
    $ada = collect($results)->firstWhere('id', $this->adaId);

    // Export is not quick, Purge is denied, and Assign role is a submenu, which a button cannot run.
    expect(collect($ada['quickActions'])->pluck('label')->all())->toBe(['Archive', 'Suspend']);
})->with([
    'every resource' => [null],
    'one resource' => [fn (): string => RecordReference::hash(QuickActionsResource::class)],
]);

test('the panel gate applies to quick actions', function () {
    config()->set('command-palette.authorize', fn (CommandItem $item): bool => $item->label !== 'Archive');

    $results = Livewire::test(CommandPalette::class)->instance()->searchRecords('Ada');
    $ada = collect($results)->firstWhere('id', $this->adaId);

    expect(collect($ada['quickActions'])->pluck('label')->all())->toBe(['Suspend']);
});

test('a quick action runs on its own record, not a same-named command on the open page', function () {
    Livewire::test(CommandPalette::class)
        ->instance()
        ->runCommand('archive', 'ada', QuickActionsResource::class, null, $this->adaId);

    expect(QuickActionsResource::$log)->toBe(['Ada']);
});

test('a quick action for a record that is gone runs nothing', function () {
    $this->ada->delete();

    expect(fn () => Livewire::test(CommandPalette::class)
        ->instance()
        ->runCommand('archive', 'ada', QuickActionsResource::class, null, $this->adaId))
        ->toThrow(CommandNotAuthorized::class);

    expect(QuickActionsResource::$log)->toBe([]);
});

test('a denied quick action cannot be run by id', function () {
    Livewire::test(CommandPalette::class)->instance()->runCommand('purge', 'ada', null, null, $this->adaId);
})->throws(CommandNotAuthorized::class);

test('a hidden record action cannot be run by id', function () {
    expect(fn () => Livewire::test(CommandPalette::class)->instance()->runCommand('hidden', null, null, null, $this->adaId))
        ->toThrow(CommandNotAuthorized::class);

    expect(QuickActionsResource::$log)->toBe([]);
});

test('the panel gate stops a command from running, not just from being listed', function (string $denied) {
    config()->set('command-palette.authorize', fn (CommandItem $item): bool => $item->label !== $denied);

    expect(fn () => Livewire::test(CommandPalette::class)->instance()->runCommand('archive', null, null, null, $this->adaId))
        ->toThrow(CommandNotAuthorized::class);

    expect(QuickActionsResource::$log)->toBe([]);
})->with([
    'the action is denied' => ['Archive'],
    'its record is denied' => ['Ada'],
]);

test('the panel gate stops a denied record from being opened', function () {
    config()->set('command-palette.authorize', fn (CommandItem $item): bool => $item->label !== 'Ada');

    Livewire::test(CommandPalette::class)->instance()->loadChildren($this->adaId);
})->throws(CommandNotAuthorized::class);

test('record actions that fail part way do not take record search down', function () {
    Exceptions::fake();
    Filament::getPanel('admin')->resources([FailingRecordActionsResource::class]);

    $results = Livewire::test(CommandPalette::class)->instance()->searchRecords('Ada');
    $failing = collect($results)->firstWhere('id', RecordReference::id(FailingRecordActionsResource::class, $this->ada->getKey()));

    expect(array_column($results, 'id'))->toContain($this->adaId)
        ->and($failing['quickActions'])->toBe([]);

    Exceptions::assertReported(RuntimeException::class);
});

test('a submenu inside a record opens and its commands run on that record', function () {
    $instance = Livewire::test(CommandPalette::class)->instance();

    $children = $instance->loadChildren('assign', null, null, $this->adaId);
    $instance->runCommand($children['commands'][0]['id'], null, null, null, $this->adaId);

    expect(array_column($children['commands'], 'label'))->toBe(['Admin'])
        ->and(QuickActionsResource::$log)->toBe(['Ada is admin']);
});

test('a quick action that asks first runs on its record only after confirming', function () {
    $component = Livewire::test(CommandPalette::class)
        ->call('mountPaletteAction', 'suspend', 'ada', null, null, $this->adaId)
        ->assertActionMounted(CommandPalette::PALETTE_ACTION);

    expect(QuickActionsResource::$log)->toBe([]);

    $component->callMountedAction();

    expect(QuickActionsResource::$log)->toBe(['Ada suspended']);
});
