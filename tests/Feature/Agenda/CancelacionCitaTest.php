<?php

/**
 * Auditoría de la cancelación de citas (`PATCH portal.citas.cancelar`,
 * `CitaService::cancel()`): registra `cita_cancelada` con el estado anterior
 * y el nuevo, el usuario, la IP y el agente de usuario, sin datos personales.
 * Una cancelación rechazada no deja auditoría.
 */

use App\Models\Auditoria;
use Database\Factories\CitaFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('audita la cancelación con el estado anterior y el nuevo, sin datos personales', function (string $estado): void {
    $factory = $estado === 'confirmada' ? CitaFactory::new()->confirmada() : CitaFactory::new();
    $cita = $factory->create(['motivo' => 'MotivoPrivado']);
    $recepcionista = UserFactory::new()->recepcionista()->create();

    $this->actingAs($recepcionista)
        ->withHeader('User-Agent', 'NavegadorDePrueba/1.0')
        ->patch(route('portal.citas.cancelar', $cita))
        ->assertRedirect(route('portal.citas.index'))
        ->assertSessionHasNoErrors();

    $auditoria = Auditoria::query()->where('accion', 'cita_cancelada')->sole();

    expect($cita->fresh()->estado)->toBe('cancelada')
        ->and($auditoria->only(['user_id', 'entidad', 'entidad_id', 'ip', 'user_agent']))->toBe([
            'user_id' => $recepcionista->id,
            'entidad' => 'cita',
            'entidad_id' => $cita->id,
            'ip' => '127.0.0.1',
            'user_agent' => 'NavegadorDePrueba/1.0',
        ])
        ->and($auditoria->datos_anteriores)->toBe(['estado' => $estado])
        ->and($auditoria->datos_nuevos)->toBe(['estado' => 'cancelada'])
        ->and(json_encode([$auditoria->datos_anteriores, $auditoria->datos_nuevos]))->not->toContain('MotivoPrivado');
})->with([
    'pendiente' => ['pendiente'],
    'confirmada' => ['confirmada'],
]);

it('no audita una cancelación rechazada', function (): void {
    $cita = CitaFactory::new()->cancelada()->create();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->patch(route('portal.citas.cancelar', $cita))
        ->assertSessionHasErrors(['cita' => 'Solo se pueden cancelar citas pendientes o confirmadas.']);

    $this->assertDatabaseMissing('auditoria', ['accion' => 'cita_cancelada']);
});
