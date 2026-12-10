<?php

/**
 * Comando `pagos:liberar-vencidas`: además de las reservas de pedidos, libera
 * las retenciones de citas `pendiente_pago` vencidas e informa cuántas.
 */

use Database\Factories\CitaFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('libera las retenciones de citas vencidas e informa cuántas', function (): void {
    $vencida = CitaFactory::new()->programadaPara(now()->addDay())->create([
        'estado' => 'pendiente_pago',
        'retenida_hasta' => now()->subSecond(),
    ]);
    $vigente = CitaFactory::new()->programadaPara(now()->addDays(2))->create([
        'estado' => 'pendiente_pago',
        'retenida_hasta' => now()->addMinutes(10),
    ]);

    $this->artisan('pagos:liberar-vencidas')
        ->expectsOutput('Se liberaron 0 reservas vencidas.')
        ->expectsOutput('Se liberaron 1 retenciones de citas vencidas.')
        ->assertExitCode(0);

    expect($vencida->fresh()->estado)->toBe('expirada')
        ->and($vencida->fresh()->retenida_hasta)->toBeNull()
        ->and($vigente->fresh()->estado)->toBe('pendiente_pago');
});
