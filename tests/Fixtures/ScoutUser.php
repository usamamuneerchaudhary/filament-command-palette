<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Laravel\Scout\Searchable;

class ScoutUser extends PaletteUser
{
    use Searchable;
}
