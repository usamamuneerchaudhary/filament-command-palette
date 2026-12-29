<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Usamamuneerchaudhary\CommandPalette\Filament\Pages\PublishCommandPaletteViewsPage;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;
use Usamamuneerchaudhary\CommandPalette\Support\CommandRegistry;

test('the publish views page is denied outside local', function () {
    config()->set('command-palette.include_publish_views_command', true);
    $this->app['env'] = 'testing';

    $this->assertFalse(PublishCommandPaletteViewsPage::canAccess());
});

test('the publish views page is allowed in local when enabled', function () {
    config()->set('command-palette.include_publish_views_command', true);
    $this->app['env'] = 'local';

    $this->assertTrue(PublishCommandPaletteViewsPage::canAccess());
});

test('the publish views page is denied when the command is disabled', function () {
    config()->set('command-palette.include_publish_views_command', false);
    $this->app['env'] = 'local';

    $this->assertFalse(PublishCommandPaletteViewsPage::canAccess());
});

test('the publish views page is listed once', function () {
    $this->app['env'] = 'local';
    config()->set('command-palette.include_publish_views_command', true);
    $this->actingAsPaletteUser();

    $ids = app(CommandRegistry::class)->all(Filament::getPanel('admin'))
        ->filter(fn (CommandItem $item): bool => str_contains((string) $item->url, 'command-palette-publish-views'))
        ->map(fn (CommandItem $item): string => $item->getId())
        ->values()
        ->all();

    $this->assertSame(['command-palette:publish-views'], $ids);
});
