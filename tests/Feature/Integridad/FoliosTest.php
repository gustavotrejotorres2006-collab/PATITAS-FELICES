<?php

/**
 * Formato y unicidad de los folios y códigos que generan los servicios
 * (prefijo en mayúsculas + guion + ULID de 26 caracteres) y la regla de un único
 * propietario principal activo en `MascotaService::assignOwner()`.
 *
 * Prefijos reales: CIT- (CitaService::schedule), ATN- (ClinicaService::recordAppointment),
 * CIR- (HospitalizacionService::scheduleSurgery), HOS- (HospitalizacionService::admit),
 * COMP- (InventarioService::receivePurchase), P- (PropietarioService::create) y
 * M- (MascotaService::create).
 */

use App\Models\Mascota;
use App\Services\CitaService;
use App\Services\ClinicaService;
use App\Services\HospitalizacionService;
use App\Services\InventarioService;
use App\Services\MascotaService;
use App\Services\PropietarioService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

dataset('generadores de folio', [
    'cita CIT-' => ['CIT', function (): string {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $mascota = MascotaFactory::new()->conPropietario()->create();

        return app(CitaService::class)->schedule(
            $mascota,
            $mascota->propietarios()->firstOrFail(),
            $profesional,
            new Collection([ServicioFactory::new()->create()]),
            CarbonImmutable::parse('2026-12-02 09:00'),
            false,
            null,
            $profesional->user_id,
        )->folio;
    }],
    'atención ATN-' => ['ATN', function (): string {
        $cita = CitaFactory::new()->enCurso()->create();

        return app(ClinicaService::class)->recordAppointment(
            $cita,
            $cita->profesional,
            $cita->profesional->user,
            ['fecha_atencion' => '2026-12-01T08:30', 'diagnostico' => 'Sano', 'nota' => 'Sin hallazgos.'],
            new Collection,
            app(InventarioService::class),
        )->folio;
    }],
    'cirugía CIR-' => ['CIR', function (): string {
        $atencion = AtencionFactory::new()->conNotaClinica()->create();

        return app(HospitalizacionService::class)->scheduleSurgery([
            'atencion_id' => $atencion->id,
            'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
            'cirujano_id' => $atencion->profesional_id,
            'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
            'programada_at' => '2026-12-03T10:00',
            'duracion_minutos' => 60,
        ], $atencion->profesional->user)->folio;
    }],
    'hospitalización HOS-' => ['HOS', function (): string {
        $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();

        return app(HospitalizacionService::class)->admit(
            $atencion,
            EspacioClinicoFactory::new()->hospitalizacion()->create(),
            $atencion->profesional->user,
        )->folio;
    }],
    'compra COMP-' => ['COMP', fn (): string => app(InventarioService::class)->receivePurchase(
        ['fecha' => '2026-12-01'],
        [['producto_id' => ProductoFactory::new()->create()->id, 'cantidad' => 1, 'costo_unitario' => 10]],
        UserFactory::new()->administrador()->create(),
    )->folio],
    'propietario P-' => ['P', fn (): string => app(PropietarioService::class)->create([
        'nombre' => 'Rosa',
        'estado' => 'activo',
    ])->codigo],
    'mascota M-' => ['M', fn (): string => app(MascotaService::class)->create([
        'nombre' => 'Toby',
        'especie' => 'perro',
        'estado' => 'activo',
    ])->codigo],
]);

it('genera folios con prefijo y ULID de 26 caracteres, distintos entre operaciones', function (string $prefijo, Closure $generar): void {
    $primero = $generar();
    $segundo = $generar();

    expect($primero)->toMatch('/^[A-Z]+-[0-9A-Z]{26}$/')
        ->and($primero)->toStartWith($prefijo.'-')
        ->and($segundo)->toMatch('/^[A-Z]+-[0-9A-Z]{26}$/')
        ->and($segundo)->not->toBe($primero);
})->with('generadores de folio');

describe('MascotaService::assignOwner', function (): void {
    it('deja un solo propietario principal activo al asignar uno nuevo como principal', function (): void {
        $anterior = PropietarioFactory::new()->create();
        $nuevo = PropietarioFactory::new()->create();
        /** @var Mascota $mascota */
        $mascota = MascotaFactory::new()->conPropietario($anterior)->create();

        app(MascotaService::class)->assignOwner($mascota, $nuevo, true);

        $principales = $mascota->propietarios()
            ->wherePivot('estado', 'activo')
            ->wherePivot('es_principal', true)
            ->pluck('propietarios.id');

        expect($principales->all())->toBe([$nuevo->id])
            ->and($mascota->propietarios()->wherePivot('estado', 'activo')->count())->toBe(2);
    });

    it('conserva el principal existente al asignar un propietario secundario', function (): void {
        $principal = PropietarioFactory::new()->create();
        $secundario = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->conPropietario($principal)->create();

        app(MascotaService::class)->assignOwner($mascota, $secundario);

        expect($mascota->propietarios()->wherePivot('es_principal', true)->pluck('propietarios.id')->all())
            ->toBe([$principal->id]);
    });

    it('reactiva un vínculo inactivo sin duplicarlo', function (): void {
        $propietario = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->conVinculoInactivo($propietario)->create();

        app(MascotaService::class)->assignOwner($mascota, $propietario, true);

        $vinculos = $mascota->propietarios()->where('propietarios.id', $propietario->id)->get();

        expect($vinculos)->toHaveCount(1)
            ->and($vinculos->first()->pivot->estado)->toBe('activo')
            ->and((bool) $vinculos->first()->pivot->es_principal)->toBeTrue();
    });
});
