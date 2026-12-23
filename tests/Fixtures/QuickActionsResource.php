<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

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
                ->action(function () use ($record): void {
                    static::$archived[] = $record->name;
                }),
        ];
    }
}
