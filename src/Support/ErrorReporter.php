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
 * Now the same failure (same exception class, caused by the same code, in the
 * same provider or resource) is reported at most once per
 * `error_reporting.throttle` seconds. Set it to 0 to report every occurrence.
 */
final class ErrorReporter
{
    /**
     * Report the exception unless the same failure was reported within the window.
     *
     * @param  string|null  $context  the provider, resource or page class that failed, so
     *                                two broken resources never hide each other
     */
    public static function report(Throwable $exception, ?string $context = null): void
    {
        $seconds = (int) config('command-palette.error_reporting.throttle', 3600);

        if ($seconds <= 0) {
            report($exception);

            return;
        }

        $key = 'command-palette:reported:'.self::fingerprint($exception, $context);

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
     * The same bug, wherever and however often it happens: the exception class,
     * the code that caused it and the provider or resource it came from.
     *
     * Both the throw site and the first frame outside vendor/ count. Framework
     * exceptions are thrown from one place inside vendor/ (every QueryException
     * from Connection.php), so the caller tells those apart. In an app the
     * palette itself lives in vendor/, so the caller can be public/index.php for
     * every failure, and then the throw site tells them apart. The message is
     * left out because it often carries record IDs or search terms that differ
     * on every occurrence.
     */
    public static function fingerprint(Throwable $exception, ?string $context = null): string
    {
        $throwSite = $exception->getFile().':'.$exception->getLine();

        return sha1($exception::class.'|'.$throwSite.'|'.self::origin($exception).'|'.($context ?? ''));
    }

    /**
     * The first file and line outside vendor/, or the throw site when every frame is in vendor/.
     */
    protected static function origin(Throwable $exception): string
    {
        $frames = [['file' => $exception->getFile(), 'line' => $exception->getLine()], ...$exception->getTrace()];
        $vendor = DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR;

        foreach ($frames as $frame) {
            $file = $frame['file'] ?? null;

            if (is_string($file) && ! str_contains($file, $vendor)) {
                return $file.':'.($frame['line'] ?? 0);
            }
        }

        return $exception->getFile().':'.$exception->getLine();
    }
}
