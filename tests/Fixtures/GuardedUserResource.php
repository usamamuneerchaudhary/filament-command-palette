<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;

/**
 * A resource whose abilities are switched on one by one in each test.
 */
class GuardedUserResource extends Resource
{
    /** @var array<int, string> */
    public static array $allowed = [];

    protected static ?string $model = PaletteUser::class;

    protected static bool $isScopedToTenant = false;

    protected static ?string $slug = 'guarded-users';

    public static function canAccess(): bool
    {
        return in_array('access', static::$allowed, true);
    }

    public static function canViewAny(): bool
    {
        return static::canAccess();
    }

    public static function canCreate(): bool
    {
        return in_array('create', static::$allowed, true);
    }

    public static function canView(Model $record): bool
    {
        return in_array('view', static::$allowed, true);
    }

    public static function canEdit(Model $record): bool
    {
        return in_array('edit', static::$allowed, true);
    }

    public static function getPages(): array
    {
        return [
            'create' => GuardedCreateUserPage::route('/create'),
            'edit' => GuardedEditUserPage::route('/{record}/edit'),
        ];
    }
}
