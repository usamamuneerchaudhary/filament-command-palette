<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;

class ResultActionsResource extends SearchableUserResource
{
    public static function getGlobalSearchResultActions(Model $record): array
    {
        return [
            Action::make('invoices')->label('Invoices')->url('/invoices'),
            Action::make('statement')->label('Statement')->url(fn (Model $record): string => '/statements/'.$record->getKey()),
            Action::make('hidden')->label('Hidden export')->url('/hidden-export')->visible(false),
            Action::make('denied')->label('Denied export')->url('/denied-export')->authorize(false),
            Action::make('website')->label('Website')->url('javascript:alert(1)'),
        ];
    }
}
