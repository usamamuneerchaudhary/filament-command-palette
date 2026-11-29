<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Support;

use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Reports a palette failure without flooding your error tracker.
 *
 * The palette deliberately swallows provider failures so one broken resource
 * doesn't take the whole palette down. But the palette runs on every open and
 * every (debounced) keystroke, and each provider and resource is wrapped on
 * its own, so a single misconfigured resource used to report the same error
 * on every search, for every user. That burns Sentry, Nightwatch or Flare
 * quota fast.
 *
 * Now the same failure (same exception class, thrown from the same place) is
 * reported at most once per `error_reporting.throttle` seconds. Set it to 0 to
 * report every occurrence.
 */
final class ErrorReporter
{
    public static function report(Throwable $exception): void
    {
        $seconds = (int) config('command-palette.error_reporting.throttle', 3600);

        if ($seconds <= 0) {
            report($exception);

            return;
        }

        $key = 'command-palette:reported:'.self::fingerprint($exception);

        try {
            $isFirst = Cache::add($key, true, $seconds);
        } catch (Throwable) {
            // No working cache: report rather than risk losing the error.
            $isFirst = true;
        }

        if ($isFirst) {
            report($exception);
        }
    }

    /**
     * The same bug, wherever and however often it happens: the exception class
     * and the place it was thrown. The message is left out because it often
     * carries record IDs or search terms that differ on every occurrence.
     */
    public static function fingerprint(Throwable $exception): string
    {
        return sha1($exception::class.'|'.$exception->getFile().':'.$exception->getLine());
    }
}
