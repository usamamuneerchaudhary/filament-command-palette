<?php

declare(strict_types=1);

namespace Usamamuneerchaudhary\CommandPalette\Tests\Feature;

use Livewire\Livewire;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;
use Usamamuneerchaudhary\CommandPalette\Tests\Fixtures\PaletteUser;

beforeEach(function () {
    config()->set('command-palette.include_publish_views_command', false);
});

function paletteUserKey(): string
{
    return Livewire::test(CommandPalette::class)->viewData('paletteConfig')['userKey'];
}

test('each user gets their own browser storage key', function () {
    $this->actingAsPaletteUser();
    $adaKey = paletteUserKey();

    expect($adaKey)->toMatch('/^[0-9a-f]{16}$/')
        ->and(paletteUserKey())->toBe($adaKey);

    $this->actingAsPaletteUser(PaletteUser::query()->create(['name' => 'Grace', 'email' => 'grace@example.com']));

    expect(paletteUserKey())->not->toBe($adaKey);
});
