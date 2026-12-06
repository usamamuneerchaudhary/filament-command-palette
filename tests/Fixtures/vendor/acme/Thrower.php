<?php

declare(strict_types=1);

namespace Acme;

use RuntimeException;

/**
 * Stands in for a package installed under vendor/: two different failures of
 * the same exception class, thrown from two different lines.
 */
final class Thrower
{
    public static function first(): never
    {
        throw new RuntimeException('first');
    }

    public static function second(): never
    {
        throw new RuntimeException('second');
    }
}
