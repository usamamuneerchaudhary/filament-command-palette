<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

/**
 * A user whose URLs use the email address instead of the primary key.
 */
class RouteKeyedUser extends PaletteUser
{
    public function getRouteKeyName(): string
    {
        return 'email';
    }
}
