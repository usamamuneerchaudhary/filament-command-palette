<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

class RouteKeyedUserResource extends SearchableUserResource
{
    protected static ?string $model = RouteKeyedUser::class;
}
