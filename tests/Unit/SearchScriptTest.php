<?php

declare(strict_types=1);

use Livewire\Livewire;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Usamamuneerchaudhary\CommandPalette\Livewire\CommandPalette;

/**
 * Runs the browser's own search helpers under Node, so these cases exercise
 * the code that actually ranks commands rather than a PHP copy of it.
 *
 * @param  array<int, array{0: string, 1: array<int, array<string, mixed>>}>  $cases
 * @return array<int, mixed>
 */
function runPaletteSearch(array $cases): array
{
    $source = file_get_contents(__DIR__.'/../../resources/views/livewire/partials/search-functions.blade.php');

    $harness = <<<'JS'
        const cases = JSON.parse(process.argv[1])
        const out = cases.map(([term, fields]) => {
            const match = scoreFields(foldTerm(term), fields)
            return match ? { score: match.score, positions: match.positions } : null
        })
        process.stdout.write(JSON.stringify(out))
        JS;

    $process = new Process(['node', '-e', $source."\n".$harness, json_encode($cases, JSON_THROW_ON_ERROR)]);
    $process->mustRun();

    return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * @return array<int, array<string, mixed>>
 */
function commandFields(string $label, string $group = 'Navigation', array $keywords = []): array
{
    return [
        ['value' => $label, 'weight' => 1, 'highlight' => true],
        ['value' => $keywords, 'weight' => 0.8],
        ['value' => $group, 'weight' => 0.5],
    ];
}

beforeEach(function () {
    if ((new ExecutableFinder)->find('node') === null) {
        $this->markTestSkipped('Node is not installed.');
    }
});

test('words match in any order', function () {
    [$reversed, $missing] = runPaletteSearch([
        ['user create', commandFields('Create User')],
        ['user zzz', commandFields('Create User')],
    ]);

    expect($reversed)->not->toBeNull()
        ->and($reversed['positions'])->toBe([0, 1, 2, 3, 4, 5, 7, 8, 9, 10])
        ->and($missing)->toBeNull();
});

test('words can match different fields', function () {
    [$match] = runPaletteSearch([
        ['orders jane', commandFields('Jane Cooper', 'Orders')],
    ]);

    expect($match)->not->toBeNull()
        ->and($match['positions'])->toBe([0, 1, 2, 3]);
});

test('accents are ignored and highlighted in the original label', function () {
    [$plain, $decomposed, $accentedTerm] = runPaletteSearch([
        ['resume', commandFields('Résumé')],
        ['cafe', commandFields("Cafe\u{0301} menu")],
        ['crème', commandFields('Creme brulee')],
    ]);

    expect($plain['positions'])->toBe([0, 1, 2, 3, 4, 5])
        ->and($decomposed['positions'])->toBe([0, 1, 2, 3])
        ->and($accentedTerm)->not->toBeNull();
});

test('a contiguous phrase outranks the same words scattered', function () {
    [$phrase, $scattered] = runPaletteSearch([
        ['create user', commandFields('Create user')],
        ['create user', commandFields('User settings', 'Create')],
    ]);

    expect($phrase['score'])->toBeGreaterThan($scattered['score']);
});

test('single words still rank prefixes above subsequences', function () {
    [$prefix, $subsequence, $typo] = runPaletteSearch([
        ['inv', commandFields('Invoices')],
        ['inv', commandFields('Pending invitations')],
        ['crus', commandFields('Create User')],
    ]);

    expect($prefix['score'])->toBeGreaterThan($subsequence['score'])
        ->and($typo)->not->toBeNull();
});

test('the rendered palette script is valid javascript', function () {
    $this->actingAsPaletteUser();

    $html = Livewire::test(CommandPalette::class)->html();

    preg_match_all('#<script\b[^>]*>(.*?)</script>#s', $html, $matches);
    $script = implode("\n;\n", $matches[1]);

    expect($script)->toContain('filamentCommandPalette');

    $path = tempnam(sys_get_temp_dir(), 'palette').'.js';
    file_put_contents($path, $script);

    try {
        $process = new Process(['node', '--check', $path]);
        $process->run();

        expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());
    } finally {
        @unlink($path);
    }
});
