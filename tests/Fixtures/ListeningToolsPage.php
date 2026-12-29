<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Fixtures;

use Usamamuneerchaudhary\CommandPalette\Concerns\ListensForPaletteActions;

class ListeningToolsPage extends ContextualToolsPage
{
    use ListensForPaletteActions;
}
