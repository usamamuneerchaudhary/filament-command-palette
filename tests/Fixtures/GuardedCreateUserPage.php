<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Filament\Resources\Pages\CreateRecord;
use Usamamuneerchaudhary\CommandPalette\Contracts\HasPaletteCommands;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;

class GuardedCreateUserPage extends CreateRecord implements HasPaletteCommands
{
    protected static string $resource = GuardedUserResource::class;

    public static function getPaletteCommands(): iterable
    {
        return [CommandItem::make('Import users')->id('guarded:import')->action(fn () => null)];
    }
}
