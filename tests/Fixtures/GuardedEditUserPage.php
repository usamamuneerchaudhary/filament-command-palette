<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Filament\Resources\Pages\EditRecord;
use Usamamuneerchaudhary\CommandPalette\Contracts\HasPaletteCommands;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;

class GuardedEditUserPage extends EditRecord implements HasPaletteCommands
{
    /** @var array<int, string> */
    public static array $log = [];

    protected static string $resource = GuardedUserResource::class;

    public static function getPaletteCommands(): iterable
    {
        return [
            CommandItem::make('Regenerate PDF')
                ->id('guarded:regenerate')
                ->action(function (CommandItem $command, PaletteUser $record): void {
                    static::$log[] = $record->name;
                }),
            CommandItem::make('Rebuild index')
                ->id('guarded:rebuild')
                ->action(function (): void {
                    static::$log[] = 'rebuilt';
                }),
        ];
    }
}
