<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support;

use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;

class PanelAccess
{
    public static function check(Panel $panel, mixed $user = null): bool
    {
        if ($user === null) {
            try {
                $user = Filament::auth()->user();
            } catch (\Throwable) {
                return false;
            }
        }

        if ($user === null) {
            return false;
        }

        if (! $user instanceof FilamentUser) {
            return ! self::usesFilamentAuth($panel) || config('app.env') === 'local';
        }

        try {
            return $user->canAccessPanel($panel);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Filament's own middleware turns away users without FilamentUser outside
     * local. A panel with other auth middleware makes that decision itself.
     */
    protected static function usesFilamentAuth(Panel $panel): bool
    {
        foreach ($panel->getAuthMiddleware() as $middleware) {
            if (is_string($middleware) && is_a($middleware, Authenticate::class, true)) {
                return true;
            }
        }

        return false;
    }
}
