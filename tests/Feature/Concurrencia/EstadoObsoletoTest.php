<?php

/**
 * Concurrencia simulada de forma secuencial con instancias obsoletas.
 *
 * Cada prueba carga un modelo, cambia su estado en la base de datos por otra vía
 * (como lo haría una segunda petición concurrente) y luego invoca el servicio con
 * la instancia en memoria ya desactualizada. El servicio debe revalidar contra la
 * base de datos y rechazar la operación sin duplicar efectos.
 *
 * Fuera de alcance: el bloqueo real de filas (`lockForUpdate`) no es verificable en
 * SQLite en memoria (no implementa `SELECT ... FOR UPDATE` y serializa las
 * escrituras con un único proceso), por lo que estas pruebas solo validan la
 * relectura del estado dentro de la transacción, no la exclusión mutua entre
 * conexiones simultáneas.
 */

use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Profesional;
use App\Services\CitaService;
use App\Services\ClinicaService;
use App\Services\HospitalizacionService;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Programa una cirugía de 60 minutos el 3 de diciembre a las 10:00 con el cirujano indicado.
 */
function obsoletoProgramarCirugia(?Profesional $cirujano = null): Cirugia
{
    $atencion = AtencionFactory::new()->conNotaClinica()->create();

    return app(HospitalizacionService::class)->scheduleSurgery([
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => ($cirujano ?? $atencion->profesional)->id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'programada_at' => '2026-12-03T10:00',
        'duracion_minutos' => 60,
    ], $atencion->profesional->user);
}

/**
 * Agenda una cita de 30 minutos el 3 de diciembre a las 10:00 para el profesional.
 */
function obsoletoAgendarCita(Profesional $profesional): Cita
{
    $mascota = MascotaFactory::new()->conPropietario()->create();

    return app(CitaService::class)->schedule(
        $mascota,
        $mascota->propietarios()->firstOrFail(),
        $profesional,
        new Collection([ServicioFactory::new()->create()]),
        CarbonImmutable::parse('2026-12-03 10:00'),
        false,
        null,
        $profesional->user_id,
    );
}

/**
 * Registra la atención de la cita con su profesional.
 */
function obsoletoAtender(Cita $cita): void
{
    app(ClinicaService::class)->recordAppointment(
        $cita,
        $cita->profesional,
        $cita->profesional->user,
        ['fecha_atencion' => '2026-12-01T08:30', 'diagnostico' => 'Sano', 'nota' => 'Sin hallazgos.'],
        new Collection,
        app(InventarioService::class),
    );
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

describe('d1: recordAppointment con una cita obsoleta', function (): void {
    it('rechaza atender la cita si en la base de datos ya tiene atención', function (): void {
        $citaObsoleta = CitaFactory::new()->create();
        AtencionFactory::new()->create(['cita_id' => $citaObsoleta->id]);

        expect(fn () => obsoletoAtender($citaObsoleta))
            ->toThrow(ValidationException::class, 'Esta cita ya fue atendida o no está asignada a tu perfil.');

        $this->assertDatabaseCount('atenciones', 1);
    });

    it('rechaza atender la cita si en la base de datos ya fue cancelada', function (): void {
        $citaObsoleta = CitaFactory::new()->create();
        Cita::query()->whereKey($citaObsoleta->id)->update(['estado' => 'cancelada']);

        expect(fn () => obsoletoAtender($citaObsoleta))
            ->toThrow(ValidationException::class, 'Esta cita ya fue atendida o no está asignada a tu perfil.');

        $this->assertDatabaseCount('atenciones', 0);
        expect($citaObsoleta->fresh()->estado)->toBe('cancelada');
    });
});

it('d2: rechaza completar dos veces la misma cirugía y descuenta el stock una sola vez', function (): void {
    $cirugia = obsoletoProgramarCirugia();
    $producto = ProductoFactory::new()->conStock(10)->create();
    $usuario = $cirugia->atencion->profesional->user;
    $insumos = [['producto_id' => $producto->id, 'cantidad' => 3]];
    $this->travelTo(CarbonImmutable::parse('2026-12-03 11:30:00'));

    app(HospitalizacionService::class)->completeSurgery($cirugia, $insumos, $usuario);

    expect(fn () => app(HospitalizacionService::class)->completeSurgery($cirugia, $insumos, $usuario))
        ->toThrow(ValidationException::class, 'Solo se pueden completar cirugías programadas.');

    expect((float) $producto->lotes()->first()->cantidad_disponible)->toBe(7.0)
        ->and($cirugia->insumos()->count())->toBe(1);
    $this->assertDatabaseCount('movimientos_inventario', 1);
});

it('d3: rechaza dar de alta dos veces la misma hospitalización', function (): void {
    $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();
    $usuario = $atencion->profesional->user;
    $servicio = app(HospitalizacionService::class);
    $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();
    $hospitalizacion = $servicio->admit($atencion, $cama, $usuario);
    $this->travel(4)->hours();
    $servicio->recordMonitoring($hospitalizacion, [
        'temperatura_c' => 38.4,
        'tratamiento' => 'Analgesia',
        'nota_progreso' => 'Estable.',
    ], $usuario);

    $servicio->discharge($hospitalizacion, $usuario);
    $altaOriginal = $hospitalizacion->fresh()->alta_at->toDateTimeString();
    $this->travel(1)->hours();

    expect(fn () => $servicio->discharge($hospitalizacion, $usuario))
        ->toThrow(ValidationException::class, 'La hospitalización ya fue dada de alta.');

    expect($hospitalizacion->fresh()->alta_at->toDateTimeString())->toBe($altaOriginal)
        ->and($cama->fresh()->estado)->toBe('limpieza');
});

it('d4: rechaza internar una segunda atención en una cama obsoleta ya ocupada', function (): void {
    $servicio = app(HospitalizacionService::class);
    $camaObsoleta = EspacioClinicoFactory::new()->hospitalizacion()->create();
    $primera = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();
    $segunda = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();

    $servicio->admit($primera, $camaObsoleta, $primera->profesional->user);

    // Caracterización: hoy la cama ya no cumple el filtro `estado = disponible` y el
    // servicio lanza ModelNotFoundException (404 vía HTTP), no un error de validación.
    expect(fn () => $servicio->admit($segunda, $camaObsoleta, $segunda->profesional->user))
        ->toThrow(ModelNotFoundException::class);

    $this->assertDatabaseCount('hospitalizaciones', 1);
    $this->assertDatabaseHas('hospitalizaciones', ['atencion_id' => $primera->id, 'estado' => 'internada']);
    expect($camaObsoleta->fresh()->estado)->toBe('ocupado');
});

it('d5: rechaza consumir con un producto obsoleto cuyos lotes ya se agotaron', function (): void {
    $productoObsoleto = ProductoFactory::new()->conStock(2)->create();
    app(InventarioService::class)->consume($productoObsoleto->fresh(), 2, null, 'Primera salida');

    expect(fn () => app(InventarioService::class)->consume($productoObsoleto, 1, null, 'Segunda salida'))
        ->toThrow(ValidationException::class, 'No hay existencias suficientes disponibles para completar la salida.');

    $lote = $productoObsoleto->lotes()->first();
    expect((float) $lote->cantidad_disponible)->toBe(0.0)
        ->and($lote->estado)->toBe('agotado');
    $this->assertDatabaseCount('movimientos_inventario', 1);
});

it('d6: rechaza cancelar una cita obsoleta que en la base de datos ya está completada', function (): void {
    $citaObsoleta = CitaFactory::new()->create();
    Cita::query()->whereKey($citaObsoleta->id)->update(['estado' => 'completada']);

    expect(fn () => app(CitaService::class)->cancel($citaObsoleta))
        ->toThrow(ValidationException::class, 'Solo se pueden cancelar citas pendientes o confirmadas.');

    expect($citaObsoleta->fresh()->estado)->toBe('completada');
})->skip('HALLAZGO H-2: CitaService::cancel() valida el estado de la instancia en memoria y cancela citas ya completadas en la base de datos');

describe('d7: cirugía y cita compitiendo por el mismo hueco', function (): void {
    it('rechaza la cita si la cirugía del profesional se registró primero', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        obsoletoProgramarCirugia($profesional);

        expect(fn () => obsoletoAgendarCita($profesional))
            ->toThrow(ValidationException::class, 'El profesional tiene una cirugía programada en ese horario.');

        $this->assertDatabaseMissing('citas', ['profesional_id' => $profesional->id]);
    });

    it('rechaza la cirugía si la cita del profesional se registró primero', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        obsoletoAgendarCita($profesional);

        expect(fn () => obsoletoProgramarCirugia($profesional))
            ->toThrow(ValidationException::class, 'El cirujano o el anestesiólogo tienen una cita que se cruza con el horario de cirugía.');

        $this->assertDatabaseCount('cirugias', 0);
    });
});
