<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Exceptions\CommandNotAuthorized;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Support\PaletteContext;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\GuardedCreateUserPage;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\GuardedEditUserPage;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\GuardedToolsPage;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\GuardedUserResource;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\RouteKeyedUserResource;

beforeEach(function () {
    config()->set('command-palette.providers', []);
    config()->set('command-palette.search_providers', []);

    GuardedUserResource::$allowed = [];
    GuardedEditUserPage::$log = [];
    GuardedToolsPage::$allowed = false;

    $this->actingAsPaletteUser();
    $this->record = PaletteUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.com']);

    Filament::getPanel('admin')->pages([GuardedToolsPage::class]);
    Filament::getPanel('admin')->resources([GuardedUserResource::class, RouteKeyedUserResource::class]);
});

function contextCommandIds(string $pageClass, mixed $recordKey = null): array
{
    return array_column(
        Livewire::test(CommandPalette::class)->instance()->loadCommands($pageClass, $recordKey)['commands'],
        'id',
    );
}

function runContextCommand(string $id, string $pageClass, mixed $recordKey = null): void
{
    Livewire::test(CommandPalette::class)->instance()->runCommand($id, null, $pageClass, $recordKey);
}

test('commands of a page the user cannot open are not listed', function () {
    expect(contextCommandIds(GuardedToolsPage::class))->toBe([]);

    GuardedToolsPage::$allowed = true;

    expect(contextCommandIds(GuardedToolsPage::class))->toBe(['context:pdf']);
});

test('commands of a page the user cannot open do not run', function () {
    runContextCommand('context:pdf', GuardedToolsPage::class);
})->throws(CommandNotAuthorized::class);

test('an edit page command does not run on a record the user cannot edit', function (array $allowed) {
    GuardedUserResource::$allowed = $allowed;

    expect(fn () => runContextCommand('guarded:regenerate', GuardedEditUserPage::class, $this->record->getKey()))
        ->toThrow(CommandNotAuthorized::class)
        ->and(GuardedEditUserPage::$log)->toBe([]);
})->with([
    'no abilities' => [[]],
    'the resource only' => [['access']],
    'view but not edit' => [['access', 'view']],
    'edit without the resource' => [['edit']],
]);

test('an edit page command runs on a record the user can edit', function () {
    GuardedUserResource::$allowed = ['access', 'edit'];

    runContextCommand('guarded:regenerate', GuardedEditUserPage::class, $this->record->getKey());

    expect(GuardedEditUserPage::$log)->toBe(['Ada']);
});

test('an edit page has no commands without its record', function () {
    GuardedUserResource::$allowed = ['access', 'edit'];

    expect(contextCommandIds(GuardedEditUserPage::class))->toBe([])
        ->and(contextCommandIds(GuardedEditUserPage::class, 999))->toBe([]);
});

test('create page commands need the create ability', function () {
    GuardedUserResource::$allowed = ['access'];

    expect(contextCommandIds(GuardedCreateUserPage::class))->toBe([]);

    GuardedUserResource::$allowed = ['access', 'create'];

    expect(contextCommandIds(GuardedCreateUserPage::class))->toBe(['guarded:import']);
});

test('the record is found by the primary key Livewire sends, not the route key', function () {
    $context = PaletteContext::resolve(Filament::getPanel('admin'), RouteKeyedUserResource::class, $this->record->getKey());

    expect($context->record()?->getKey())->toBe($this->record->getKey());
});

test('the current record is loaded once per request', function () {
    GuardedUserResource::$allowed = ['access', 'edit'];
    $component = Livewire::test(CommandPalette::class)->instance();

    DB::enableQueryLog();
    $component->runCommand('guarded:regenerate', null, GuardedEditUserPage::class, $this->record->getKey());

    expect(DB::getQueryLog())->toHaveCount(1);
});
