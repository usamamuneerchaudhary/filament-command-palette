<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Panel;
use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Contracts\CommandProvider;
use Usamamuneerchaudhary\CommandPalette\Exceptions\CommandNotAuthorized;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\ContextualUserResource;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;

beforeEach(function () {
    config()->set('command-palette.include_publish_views_command', false);
    config()->set('command-palette.search_providers', []);
    config()->set('command-palette.cache.ttl', 0);

    ConfirmationSpy::$runs = 0;
    ConfirmationSpy::$record = null;

    $this->actingAsPaletteUser();
});

test('a confirmed action is sent to the browser as a palette action', function () {
    $item = CommandItem::make('Clear cache')
        ->id('confirm:clear')
        ->action(fn () => ConfirmationSpy::$runs++)
        ->requiresConfirmation();

    expect($item->getType())->toBe(CommandItem::TYPE_FILAMENT_ACTION)
        ->and($item->toArray()['requiresConfirmation'])->toBeTrue();
});

test('requiring confirmation without an action changes nothing', function () {
    $item = CommandItem::make('Dashboard', '/dashboard')->requiresConfirmation();

    expect($item->getType())->toBe(CommandItem::TYPE_LINK)
        ->and($item->toArray()['requiresConfirmation'])->toBeFalse();
});

test('the action runs only after the modal is confirmed', function () {
    $item = CommandItem::make('Clear cache')
        ->id('confirm:clear')
        ->action(fn () => ConfirmationSpy::$runs++)
        ->requiresConfirmation(heading: 'Clear the cache?', description: 'Everyone gets a cold cache.');

    config()->set('command-palette.providers', [new ConfirmationProvider([$item])]);

    $component = Livewire::test(CommandPalette::class);
    $component->call('mountPaletteAction', $item->getId());
    $component->assertActionMounted(CommandPalette::PALETTE_ACTION);

    expect(ConfirmationSpy::$runs)->toBe(0);

    $component->callMountedAction();

    expect(ConfirmationSpy::$runs)->toBe(1);
});

test('run command mounts the confirmation instead of running the action', function () {
    $item = CommandItem::make('Clear cache')
        ->id('confirm:clear')
        ->action(fn () => ConfirmationSpy::$runs++)
        ->requiresConfirmation();

    config()->set('command-palette.providers', [new ConfirmationProvider([$item])]);

    Livewire::test(CommandPalette::class)
        ->call('runCommand', $item->getId())
        ->assertActionMounted(CommandPalette::PALETTE_ACTION);

    expect(ConfirmationSpy::$runs)->toBe(0);
});

test('a string returned after confirming redirects', function () {
    $item = CommandItem::make('Reset')
        ->id('confirm:reset')
        ->action(fn (): string => '/admin/after-reset')
        ->requiresConfirmation();

    config()->set('command-palette.providers', [new ConfirmationProvider([$item])]);

    Livewire::test(CommandPalette::class)
        ->call('mountPaletteAction', $item->getId())
        ->callMountedAction()
        ->assertRedirect('/admin/after-reset');
});

test('a confirmed command on a record page receives that record', function () {
    Filament::getPanel('admin')->resources([ContextualUserResource::class]);

    $user = PaletteUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.com']);

    $item = CommandItem::make('Archive')
        ->id('confirm:archive')
        ->action(function (CommandItem $item, ?PaletteUser $record = null): void {
            ConfirmationSpy::$record = $record;
        })
        ->requiresConfirmation();

    config()->set('command-palette.providers', [new ConfirmationProvider([$item])]);

    $component = Livewire::test(CommandPalette::class);
    $component->call('mountPaletteAction', $item->getId(), null, ContextualUserResource::class, $user->getKey());
    $component->callMountedAction();

    expect(ConfirmationSpy::$record?->getKey())->toBe($user->getKey());
});

test('an unauthorized confirmed action cannot be mounted', function () {
    $item = CommandItem::make('Forbidden')
        ->id('confirm:forbidden')
        ->action(fn () => ConfirmationSpy::$runs++)
        ->requiresConfirmation()
        ->authorize(false);

    config()->set('command-palette.providers', [new ConfirmationProvider([$item])]);

    $this->expectException(CommandNotAuthorized::class);

    Livewire::test(CommandPalette::class)->instance()->mountPaletteAction($item->getId());
});

class ConfirmationProvider implements CommandProvider
{
    /**
     * @param  array<int, CommandItem>  $items
     */
    public function __construct(protected array $items) {}

    public function commands(Panel $panel): iterable
    {
        return $this->items;
    }
}

class ConfirmationSpy
{
    public static int $runs = 0;

    public static ?PaletteUser $record = null;
}
