<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Slipway: CI pipeline for the filament-command-palette package
|--------------------------------------------------------------------------
|
| .github/workflows/slipway.yml is GENERATED from this file; never edit it by hand.
| After changing this file run:
|
|   composer slipway:compile      (vendor/bin/testbench slipway:compile)
|
| and commit both files. The `slipway-guard` job in CI fails if they disagree.
|
*/

return [

    'name' => 'CI',

    'drivers' => [
        'github' => [
            'enabled' => true,
            // Resolved with `vendor/bin/testbench slipway:pin`.
            'options' => [
                'pins' => [
                    'actions/cache' => '55cc8345863c7cc4c66a329aec7e433d2d1c52a9', // v6.1.0
                    'actions/checkout' => '3d3c42e5aac5ba805825da76410c181273ba90b1', // v7.0.1
                    'shivammathur/setup-php' => 'eb7c497e18156a6bbabfef1d3a82760b9eda3962', // v2
                ],
            ],
        ],
    ],

    'strict' => false,
    'guard' => true,

    // Libraries do not commit composer.lock, so key the cache on composer.json and audit what was installed.
    'lockfile' => false,

    // Run Slipway's commands (drift check, secret scan) through Testbench.
    'artisan' => 'vendor/bin/testbench',

    // Minimum runtime is PHP 8.3. CI covers 8.3 through 8.5.
    'php' => ['8.3', '8.4', '8.5'],
    'node' => null,

    'triggers' => [
        'push' => ['main'],
        'tags' => [],
        'pull_request' => true,
        'schedule' => ['0 3 * * 1'],
        'manual' => true,
        'paths_ignore' => [],
    ],

    'concurrency' => ['cancel_superseded' => true],
    'timeouts' => ['default' => 15],
    'cache' => true,
    'env' => [],

    'stages' => [
        'quality' => ['pint', 'larastan', 'secret-scan'],

        'test' => [
            'matrix' => true,
            // The suite is Pest-based and runs on Testbench, so skip the Laravel app environment preparation.
            'steps' => ['pest' => ['prepare_env' => false]],
        ],
    ],

    'environments' => [],
    'policies' => [],
    'secrets' => [],

];
