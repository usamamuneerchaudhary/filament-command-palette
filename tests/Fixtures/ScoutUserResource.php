<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;

/** Only sees part of a shared search index, like a tenant-scoped resource. */
class ScoutUserResource extends SearchableUserResource
{
    protected static ?string $model = ScoutUser::class;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('email', 'like', '%@mine.test');
    }
}
