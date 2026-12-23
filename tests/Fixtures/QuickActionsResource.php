<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Usamamuneerchaudhary\CommandPalette\Contracts\HasPaletteCommands;
use Usamamuneerchaudhary\CommandPalette\Contracts\HasPaletteRecordActions;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;

class QuickActionsResource extends SearchableUserResource implements HasPaletteCommands, HasPaletteRecordActions
{
    /** @var array<int, string> */
    public static array $archived = [];

    public static function getPaletteCommands(): iterable
    {
        return [
            CommandItem::make('Archive')
                ->id('archive')
                ->action(function (): void {
                    static::$archived[] = 'current page';
                }),
        ];
    }

    public static function getPaletteRecordActions(Model $record): iterable
    {
        return [
            CommandItem::make('Archive')
                ->id('archive')
                ->quick()
                ->action(function () use ($record): void {
                    static::$archived[] = $record->name;
                }),
            CommandItem::make('Suspend')
                ->id('suspend')
                ->quick()
                ->filamentAction(fn (): Action => Action::make('suspend')->requiresConfirmation()->action(fn () => null)),
            CommandItem::make('Export')->id('export')->action(fn () => null),
            CommandItem::make('Purge')->id('purge')->quick()->authorize(false)->action(fn () => null),
            CommandItem::make('Hidden')->id('hidden')->visible(false)->action(function (): void {
                static::$archived[] = 'hidden';
            }),
            CommandItem::make('Assign role')->id('assign')->quick()->children([
                CommandItem::make('Admin')->action(fn () => null),
            ]),
        ];
    }
}
