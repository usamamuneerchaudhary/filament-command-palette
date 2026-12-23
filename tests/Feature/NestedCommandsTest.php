<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Panel;
use Livewire\Livewire;

use function Livewire\store;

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

    $this->actingAsPaletteUser();
});

test('children load from the server and leaves execute', function () {
    $parent = CommandItem::make('Assign role')
        ->id('assign-role')
        ->children([
            CommandItem::make('Admin')
                ->id('assign-role:admin')
                ->action(fn (): string => '/assigned-admin'),
        ]);

    nestedUseCommands([$parent]);

    $instance = Livewire::test(CommandPalette::class)->instance();
    $children = $instance->loadChildren('assign-role');

    $this->assertSame('assign-role:admin', $children['commands'][0]['id']);
    $this->assertArrayHasKey('icons', $children);

    $instance->runCommand('assign-role:admin');

    $this->assertSame('/assigned-admin', store($instance)->get('redirect'));
});

test('a nested command shown for the current record runs on that record', function () {
    Filament::getPanel('admin')->resources([ContextualUserResource::class]);
    $user = PaletteUser::query()->create(['name' => 'Ada', 'email' => 'ada@example.com']);

    nestedUseCommands([
        CommandItem::make('Tools')->id('tools')->children([
            CommandItem::make('Greet')
                ->id('tools:greet')
                ->visible(fn (CommandItem $command, PaletteUser $record): bool => $record->name === 'Ada')
                ->action(fn (CommandItem $command, PaletteUser $record): string => '/greeted/'.$record->name),
        ]),
    ]);

    $instance = Livewire::test(CommandPalette::class)->instance();
    $children = $instance->loadChildren('tools', ContextualUserResource::class, $user->getKey());
    $instance->runCommand('tools:greet', null, ContextualUserResource::class, $user->getKey(), 'tools');

    expect(array_column($children['commands'], 'id'))->toBe(['tools:greet'])
        ->and(store($instance)->get('redirect'))->toBe('/greeted/Ada');
});

test('loading children for an unknown id is rejected', function () {
    nestedUseCommands([CommandItem::make('Dashboard', '/dashboard')]);

    $this->expectException(CommandNotAuthorized::class);

    Livewire::test(CommandPalette::class)->instance()->loadChildren('missing');
});

test('submenu depth is capped', function () {
    $leaf = CommandItem::make('Leaf')->id('depth:9')->action(fn (): string => '/leaf');
    $current = $leaf;

    for ($depth = 8; $depth >= 0; $depth--) {
        $current = CommandItem::make('Level '.$depth)
            ->id('depth:'.$depth)
            ->children([$current]);
    }

    nestedUseCommands([$current]);

    $instance = Livewire::test(CommandPalette::class)->instance();
    $atCap = $instance->loadChildren('depth:7');

    $this->assertSame('depth:8', $atCap['commands'][0]['id']);
    $this->assertFalse($atCap['commands'][0]['hasChildren']);

    $this->expectException(CommandNotAuthorized::class);

    $instance->runCommand('depth:9');
});

function nestedUseCommands(array $items): void
{
    config()->set('command-palette.providers', [new NestedCommandProvider($items)]);
}

class NestedCommandProvider implements CommandProvider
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
