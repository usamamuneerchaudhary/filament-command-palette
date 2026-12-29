<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support;

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Caps how often one user can make the server search records.
 */
class SearchLimiter
{
    /** Searches made by typing in the palette. */
    public const string SEARCH = 'search';

    /** Searches made to find a command again when it runs. Counted apart, so fast typing never blocks a command. */
    public const string LOOKUP = 'lookup';

    /**
     * Counts one search, or returns false when the user has none left this minute.
     */
    public static function attempt(Panel $panel, string $bucket): bool
    {
        $key = self::key($panel, $bucket);

        if (RateLimiter::tooManyAttempts($key, PaletteSettings::for($panel)->recordSearchMaxAttemptsPerMinute())) {
            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }

    protected static function key(Panel $panel, string $bucket): string
    {
        $userKey = 'guest';

        try {
            $userKey = (string) (Filament::auth()->id() ?? 'guest');
        } catch (\Throwable) {
            // Auth may not be resolvable outside a request.
        }

        return implode(':', ['command-palette', $bucket, $panel->getId(), $userKey]);
    }
}
