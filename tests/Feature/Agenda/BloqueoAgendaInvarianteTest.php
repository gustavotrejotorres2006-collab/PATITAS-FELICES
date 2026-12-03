<?php

/**
 * Invariante de `BloqueoAgenda` (L-4c): al guardar, el fin del bloqueo debe ser
 * estrictamente posterior a su inicio; si no, el modelo lanza
 * `InvalidArgumentException` y no persiste el cambio.
 */

use App\Models\BloqueoAgenda;
use Carbon\CarbonImmutable;
use Database\Factories\BloqueoAgendaFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const BLOQUEO_ERROR_INTERVALO = 'El fin del bloqueo debe ser posterior a su inicio.';

it('rechaza crear un bloqueo con intervalo vacío o invertido', function (string $fin): void {
    $crear = fn () => BloqueoAgendaFactory::new()
        ->entre(CarbonImmutable::parse('2026-12-01 10:00'), CarbonImmutable::parse($fin))
        ->create();

    expect($crear)->toThrow(InvalidArgumentException::class, BLOQUEO_ERROR_INTERVALO);
    $this->assertDatabaseCount('bloqueos_agenda', 0);
})->with([
    'fin igual al inicio' => ['2026-12-01 10:00'],
    'fin anterior al inicio' => ['2026-12-01 09:59'],
]);

it('guarda un bloqueo cuyo fin es posterior al inicio', function (): void {
    $bloqueo = BloqueoAgendaFactory::new()
        ->global()
        ->entre(CarbonImmutable::parse('2026-12-01 10:00'), CarbonImmutable::parse('2026-12-01 10:01'))
        ->create();

    $this->assertDatabaseHas('bloqueos_agenda', [
        'id' => $bloqueo->id,
        'inicio' => '2026-12-01 10:00:00',
        'fin' => '2026-12-01 10:01:00',
    ]);
});

it('rechaza actualizar un bloqueo existente a un intervalo inválido sin modificarlo', function (array $cambios): void {
    $bloqueo = BloqueoAgendaFactory::new()
        ->entre(CarbonImmutable::parse('2026-12-01 10:00'), CarbonImmutable::parse('2026-12-01 12:00'))
        ->create();

    expect(fn () => $bloqueo->update($cambios))
        ->toThrow(InvalidArgumentException::class, BLOQUEO_ERROR_INTERVALO);

    $guardado = BloqueoAgenda::query()->findOrFail($bloqueo->id);
    expect($guardado->inicio->format('Y-m-d H:i'))->toBe('2026-12-01 10:00')
        ->and($guardado->fin->format('Y-m-d H:i'))->toBe('2026-12-01 12:00');
})->with([
    'fin antes del inicio' => [['fin' => '2026-12-01 09:00:00']],
    'inicio después del fin' => [['inicio' => '2026-12-01 13:00:00']],
    'fin igual al inicio' => [['fin' => '2026-12-01 10:00:00']],
]);
