<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

class GuardedToolsPage extends ContextualToolsPage
{
    public static bool $allowed = false;

    public static function canAccess(): bool
    {
        return static::$allowed;
    }
}
