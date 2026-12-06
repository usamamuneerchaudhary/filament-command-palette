<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;
use Usamamuneerchaudhary\CommandPalette\Support\RecordReference;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\RouteKeyedUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\RouteKeyedUserResource;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\SearchableUserResource;

beforeEach(function () {
    config()->set('command-palette.include_publish_views_command', false);
    config()->set('command-palette.cache.ttl', 0);

    $this->actingAsPaletteUser();
});

test('a copy command serializes its text and type', function () {
    $array = CommandItem::make('Copy API base URL')->copy('https://api.example.com')->toArray();

    expect($array['type'])->toBe(CommandItem::TYPE_COPY)
        ->and($array['copyText'])->toBe('https://api.example.com');
});

test('stepping into a record offers copy link and copy id', function () {
    Filament::getPanel('admin')->resources([SearchableUserResource::class]);

    $user = PaletteUser::query()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $children = collect(Livewire::test(CommandPalette::class)
        ->instance()
        ->loadChildren(RecordReference::id(SearchableUserResource::class, $user->getKey()))['commands'])
        ->keyBy('id');

    $link = $children->get(RecordReference::childId(SearchableUserResource::class, $user->getKey(), 'copy-link'));
    $id = $children->get(RecordReference::childId(SearchableUserResource::class, $user->getKey(), 'copy-id'));
    $firstPage = $children->first(fn (array $command): bool => filled($command['url']));

    expect($link)->not->toBeNull()
        ->and($link['type'])->toBe(CommandItem::TYPE_COPY)
        ->and($link['copyText'])->toBe($firstPage['url'])
        ->and($id['copyText'])->toBe((string) $user->getKey());
});

test('copy id copies the route key the app uses in its URLs', function () {
    Filament::getPanel('admin')->resources([RouteKeyedUserResource::class]);

    $user = RouteKeyedUser::query()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $children = collect(Livewire::test(CommandPalette::class)
        ->instance()
        ->loadChildren(RecordReference::id(RouteKeyedUserResource::class, $user->getKey()))['commands'])
        ->keyBy('id');

    $id = $children->get(RecordReference::childId(RouteKeyedUserResource::class, $user->getKey(), 'copy-id'));

    expect($id)->not->toBeNull()
        ->and($id['copyText'])->toBe('ada@example.com');
});

test('record copy commands can be turned off', function () {
    config()->set('command-palette.built_in_commands.copy', false);
    Filament::getPanel('admin')->resources([SearchableUserResource::class]);

    $user = PaletteUser::query()->create(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

    $types = collect(Livewire::test(CommandPalette::class)
        ->instance()
        ->loadChildren(RecordReference::id(SearchableUserResource::class, $user->getKey()))['commands'])
        ->pluck('type');

    expect($types)->not->toContain(CommandItem::TYPE_COPY);
});
