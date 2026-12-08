<?php

/**
 * Procesos de `php artisan dev`: `AppServiceProvider` excluye `queue`
 * porque la aplicación no despacha trabajos en cola.
 */

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

uses(TestCase::class);

it('no registra el proceso de cola entre los procesos de desarrollo', function (): void {
    expect(Artisan::call('dev:list', ['--json' => true]))->toBe(0);

    $nombres = collect(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR))->pluck('name');

    expect($nombres)->not->toBeEmpty()
        ->and($nombres)->not->toContain('queue')
        ->and($nombres)->toContain('server');
});
