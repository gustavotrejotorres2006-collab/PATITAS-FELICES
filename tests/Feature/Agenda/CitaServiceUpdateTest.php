<?php

/**
 * `CitaService::update()` (L-7): solo admite atributos que no afectan a la
 * agenda. Cambiar `inicio`, `fin`, `profesional_id` o `mascota_id` lanza
 * `InvalidArgumentException` y deja la cita intacta; `estado` sigue permitido.
 */

use App\Models\Cita;
use App\Services\CitaService;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const CITA_UPDATE_ERROR = 'Usa schedule() para cambiar el horario, el profesional o la mascota de una cita.';

it('rechaza cambiar campos de agenda sin modificar la cita', function (Closure $cambios): void {
    $cita = CitaFactory::new()->programadaPara(CarbonImmutable::parse('2026-12-01 10:00'))->create();
    $original = Cita::query()->findOrFail($cita->id)->getAttributes();

    expect(fn () => app(CitaService::class)->update($cita, $cambios()))
        ->toThrow(InvalidArgumentException::class, CITA_UPDATE_ERROR);

    expect(Cita::query()->findOrFail($cita->id)->getAttributes())->toBe($original);
})->with([
    'inicio' => [fn (): array => ['inicio' => '2026-12-01 11:00:00']],
    'fin' => [fn (): array => ['fin' => '2026-12-01 11:00:00']],
    'profesional_id' => [fn (): array => ['profesional_id' => ProfesionalFactory::new()->create()->id]],
    'mascota_id' => [fn (): array => ['mascota_id' => MascotaFactory::new()->conPropietario()->create()->id]],
    'estado junto con inicio' => [fn (): array => ['estado' => 'confirmada', 'inicio' => '2026-12-01 11:00:00']],
]);

it('actualiza el estado de la cita', function (): void {
    $cita = CitaFactory::new()->programadaPara(CarbonImmutable::parse('2026-12-01 10:00'))->create();

    $actualizada = app(CitaService::class)->update($cita, ['estado' => 'confirmada']);

    expect($actualizada->estado)->toBe('confirmada')
        ->and($actualizada->inicio->format('Y-m-d H:i'))->toBe('2026-12-01 10:00');
    $this->assertDatabaseHas('citas', ['id' => $cita->id, 'estado' => 'confirmada']);
});
