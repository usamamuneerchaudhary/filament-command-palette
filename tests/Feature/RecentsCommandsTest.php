<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;

beforeEach(function () {
    config()->set('command-palette.include_publish_views_command', false);
    config()->set('command-palette.cache.ttl', 0);

    $this->actingAsPaletteUser();
});

test('clear recents is offered only while recents are enabled', function () {
    $ids = fn (): array => collect(Livewire::test(CommandPalette::class)->instance()->loadCommands()['commands'])
        ->pluck('id')
        ->all();

    expect($ids())->toContain('action:clear-recents');

    config()->set('command-palette.recents.enabled', false);

    expect($ids())->not->toContain('action:clear-recents');
});

test('clear recents fires a browser event', function () {
    $command = collect(Livewire::test(CommandPalette::class)->instance()->loadCommands()['commands'])
        ->firstWhere('id', 'action:clear-recents');

    expect($command['type'])->toBe(CommandItem::TYPE_EVENT)
        ->and($command['event'])->toBe('command-palette-clear-recents');
});
