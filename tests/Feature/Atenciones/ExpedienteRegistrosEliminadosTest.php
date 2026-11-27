<?php

/**
 * Expediente clínico (`portal.atenciones.show`) y listado de expedientes
 * (`portal.atenciones.expedientes`) con mascota o propietario eliminados
 * lógicamente (`SoftDeletes`): el expediente se conserva, se muestra y se
 * encuentra con los filtros. El historial del expediente se limita a las
 * `AtencionController::LIMITE_HISTORIAL` atenciones anteriores más recientes
 * e indica cuando hay más.
 */

use App\Http\Controllers\Portal\AtencionController;
use App\Models\Atencion;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
    $this->profesional = ProfesionalFactory::new()->veterinario()->create();
});

/**
 * Atención del profesional para la mascota «Toby» de la propietaria «Ana Pérez».
 */
function expedienteEliminadoAtencion(Profesional $profesional): Atencion
{
    $propietario = PropietarioFactory::new()->create(['nombre' => 'Ana', 'apellido' => 'Pérez']);
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create(['nombre' => 'Toby']);

    return AtencionFactory::new()->sinCita()->create([
        'mascota_id' => $mascota->id,
        'propietario_id' => $propietario->id,
        'profesional_id' => $profesional->id,
    ]);
}

/**
 * Crea `$cantidad` atenciones anteriores de la mascota de la atención, una por
 * día hacia atrás a partir de anteayer.
 *
 * @return Collection<int, Atencion>
 */
function expedienteEliminadoHistorial(Atencion $atencion, int $cantidad): Collection
{
    return AtencionFactory::new()
        ->sinCita()
        ->count($cantidad)
        ->sequence(fn (Sequence $secuencia): array => ['fecha_atencion' => now()->subDays($secuencia->index + 2)])
        ->create([
            'mascota_id' => $atencion->mascota_id,
            'propietario_id' => $atencion->propietario_id,
            'profesional_id' => $atencion->profesional_id,
        ]);
}

it('muestra el expediente aunque la mascota y el propietario estén eliminados lógicamente', function (): void {
    $atencion = expedienteEliminadoAtencion($this->profesional);
    $anterior = expedienteEliminadoHistorial($atencion, 1)->sole();
    $atencion->mascota->delete();
    $atencion->propietario->delete();

    $this->actingAs($this->profesional->user)
        ->get(route('portal.atenciones.show', $atencion))
        ->assertOk()
        ->assertSee('Toby')
        ->assertSee('Ana')
        ->assertSee($anterior->folio);
});

it('lista y encuentra el expediente aunque la mascota y el propietario estén eliminados lógicamente', function (array $filtros): void {
    $atencion = expedienteEliminadoAtencion($this->profesional);
    $atencion->mascota->delete();
    $atencion->propietario->delete();

    $this->actingAs($this->profesional->user)
        ->get(route('portal.atenciones.expedientes', $filtros))
        ->assertOk()
        ->assertSee($atencion->folio)
        ->assertSee('Toby')
        ->assertSee('Ana Pérez');
})->with([
    'sin filtros' => [[]],
    'por mascota' => [['mascota' => 'Toby']],
    'por propietario' => [['propietario' => 'Pérez']],
]);

it('limita el historial a las atenciones anteriores más recientes e indica que hay más', function (): void {
    $atencion = expedienteEliminadoAtencion($this->profesional);
    $historial = expedienteEliminadoHistorial($atencion, AtencionController::LIMITE_HISTORIAL + 1);

    $this->actingAs($this->profesional->user)
        ->get(route('portal.atenciones.show', $atencion))
        ->assertOk()
        ->assertViewHas('hayMasHistorial', true)
        ->assertViewHas('historial', fn (Collection $mostrado): bool => $mostrado->count() === AtencionController::LIMITE_HISTORIAL)
        ->assertSee($historial->first()->folio)
        ->assertDontSee($historial->last()->folio)
        ->assertSee('hay registros más antiguos que no se muestran');
});

it('no indica que hay más historial cuando cabe completo', function (): void {
    $atencion = expedienteEliminadoAtencion($this->profesional);
    $historial = expedienteEliminadoHistorial($atencion, AtencionController::LIMITE_HISTORIAL);

    $this->actingAs($this->profesional->user)
        ->get(route('portal.atenciones.show', $atencion))
        ->assertOk()
        ->assertViewHas('hayMasHistorial', false)
        ->assertSee($historial->last()->folio)
        ->assertDontSee('hay registros más antiguos que no se muestran');
});
