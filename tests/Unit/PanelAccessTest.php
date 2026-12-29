<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Unit;

use Filament\Http\Middleware\Authenticate;
use Filament\Panel;
use Usamamuneerchaudhary\CommandPalette\Support\PanelAccess;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PlainUser;

test('guests are denied', function () {
    $this->assertFalse(PanelAccess::check(Panel::make()->id('admin')));
});

test('filament users must be allowed onto the panel', function () {
    $panel = Panel::make()->id('admin');
    $user = new PaletteUser;
    $user->allowedPanels = ['admin'];

    $this->assertTrue(PanelAccess::check($panel, $user));

    $user->allowedPanels = ['app'];

    $this->assertFalse(PanelAccess::check($panel, $user));
});

test('users without FilamentUser are let in only where Filament lets them in', function (string $environment, bool $allowed) {
    config()->set('app.env', $environment);
    $panel = Panel::make()->id('admin')->authMiddleware([Authenticate::class]);

    $this->assertSame($allowed, PanelAccess::check($panel, new PlainUser));
})->with([
    'local' => ['local', true],
    'production' => ['production', false],
]);

test('users without FilamentUser are left to a panel with its own auth middleware', function () {
    config()->set('app.env', 'production');
    $panel = Panel::make()->id('admin')->authMiddleware(['auth:admin']);

    $this->assertTrue(PanelAccess::check($panel, new PlainUser));
});
