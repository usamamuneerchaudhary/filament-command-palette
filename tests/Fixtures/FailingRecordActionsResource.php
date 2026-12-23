<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;
use Usamamuneerchaudhary\CommandPalette\Contracts\HasPaletteRecordActions;
use Usamamuneerchaudhary\CommandPalette\Support\CommandItem;

class FailingRecordActionsResource extends SearchableUserResource implements HasPaletteRecordActions
{
    public static function getPaletteRecordActions(Model $record): iterable
    {
        yield CommandItem::make('First')->quick()->action(fn () => null);

        throw new RuntimeException('Broken record actions');
    }
}
