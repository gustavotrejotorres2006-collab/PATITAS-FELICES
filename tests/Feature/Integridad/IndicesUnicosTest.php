<?php

/**
 * Índices únicos de integridad (P-11 y P-21).
 *
 * Cada índice rechaza duplicados en la base de datos (NULL múltiples permitidos
 * donde la columna es opcional) y el código que escribe esas tablas traduce la
 * violación en un error de validación cuando una escritura concurrente supera
 * las comprobaciones previas. Las carreras se simulan insertando el duplicado
 * justo antes de la escritura, dentro de la misma petición.
 *
 * También fija el refuerzo de `MascotaService::assignOwner()`: candado de la
 * mascota como primera sentencia y resultado correcto con instancias obsoletas.
 */

use App\Models\Atencion;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Profesional;
use App\Services\ClinicaService;
use App\Services\InventarioService;
use App\Services\MascotaService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\HorarioProfesionalFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

/**
 * Inserta en el pivote un vínculo activo de la mascota con el propietario.
 */
function unicosInsertarVinculo(Mascota $mascota, int $propietarioId, bool $principal, string $estado = 'activo'): void
{
    DB::table('mascota_propietario')->insert([
        'mascota_id' => $mascota->id,
        'propietario_id' => $propietarioId,
        'es_principal' => $principal,
        'estado' => $estado,
    ]);
}

describe('restricciones en la base de datos', function (): void {
    it('rechaza una segunda atención de la misma cita y admite varias atenciones sin cita', function (): void {
        $atencion = AtencionFactory::new()->create();

        AtencionFactory::new()->sinCita()->count(2)->create();

        expect(fn () => AtencionFactory::new()->create(['cita_id' => $atencion->cita_id]))
            ->toThrow(UniqueConstraintViolationException::class);
        expect(Atencion::query()->whereNull('cita_id')->count())->toBe(2);
    });

    it('rechaza una cédula profesional repetida y admite varios profesionales sin cédula', function (): void {
        ProfesionalFactory::new()->create(['cedula_profesional' => 'VET-001']);
        ProfesionalFactory::new()->count(2)->create(['cedula_profesional' => null]);

        expect(fn () => ProfesionalFactory::new()->create(['cedula_profesional' => 'VET-001']))
            ->toThrow(UniqueConstraintViolationException::class);
        expect(Profesional::query()->whereNull('cedula_profesional')->count())->toBe(2);
    });

    it('rechaza un segundo vínculo de la misma mascota con el mismo propietario', function (): void {
        $propietario = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->conPropietario($propietario, principal: false)->create();

        expect(fn () => unicosInsertarVinculo($mascota, $propietario->id, false, 'inactivo'))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('rechaza un segundo propietario principal activo de la misma mascota', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();

        expect(fn () => unicosInsertarVinculo($mascota, PropietarioFactory::new()->create()->id, true))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('admite vínculos secundarios activos y principales inactivos junto al principal activo', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();

        unicosInsertarVinculo($mascota, PropietarioFactory::new()->create()->id, false);
        unicosInsertarVinculo($mascota, PropietarioFactory::new()->create()->id, false);
        unicosInsertarVinculo($mascota, PropietarioFactory::new()->create()->id, true, 'inactivo');
        unicosInsertarVinculo($mascota, PropietarioFactory::new()->create()->id, true, 'inactivo');

        expect($mascota->propietarios()->count())->toBe(5)
            ->and($mascota->propietarios()->wherePivot('estado', 'activo')->wherePivot('es_principal', true)->count())->toBe(1);
    });

    it('admite un nuevo principal activo después de desactivar o degradar al anterior', function (string $cambio): void {
        $anterior = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->conPropietario($anterior)->create();
        $vinculo = DB::table('mascota_propietario')->where('mascota_id', $mascota->id)->where('propietario_id', $anterior->id);

        $vinculo->update($cambio === 'desactivar' ? ['estado' => 'inactivo'] : ['es_principal' => false]);
        unicosInsertarVinculo($mascota, PropietarioFactory::new()->create()->id, true);

        expect($mascota->propietarios()->wherePivot('estado', 'activo')->wherePivot('es_principal', true)->count())->toBe(1);
        expect(fn () => $vinculo->update(['estado' => 'activo', 'es_principal' => true]))
            ->toThrow(UniqueConstraintViolationException::class);
    })->with(['desactivar', 'degradar']);

    it('rechaza dos notas clínicas con la misma versión en una atención', function (): void {
        $atencion = AtencionFactory::new()->conNotaClinica()->create();
        $datos = ['atencion_id' => $atencion->id, 'contenido' => 'Nota repetida.', 'version' => 1];

        expect(fn () => DB::table('notas_clinicas')->insert($datos))
            ->toThrow(UniqueConstraintViolationException::class);

        DB::table('notas_clinicas')->insert([...$datos, 'version' => 2]);

        expect($atencion->notas()->count())->toBe(2);
    });

    it('rechaza el mismo servicio dos veces en una cita', function (): void {
        $servicio = ServicioFactory::new()->create();
        $cita = CitaFactory::new()->conServicio($servicio)->create();

        expect(fn () => $cita->servicios()->attach($servicio->id, ['precio' => 100, 'duracion_minutos' => 30]))
            ->toThrow(UniqueConstraintViolationException::class);
    });

    it('rechaza un tramo horario repetido y admite otro tramo el mismo día', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $horario = HorarioProfesionalFactory::new()->dia(2)->entre('09:00', '13:00');

        $horario->create(['profesional_id' => $profesional->id]);
        HorarioProfesionalFactory::new()->dia(2)->entre('16:00', '20:00')->create(['profesional_id' => $profesional->id]);

        expect(fn () => $horario->create(['profesional_id' => $profesional->id]))
            ->toThrow(UniqueConstraintViolationException::class);
        expect($profesional->horarios()->count())->toBe(2);
    });

    it('admite recibir el mismo número de lote del mismo producto en dos compras', function (): void {
        $producto = ProductoFactory::new()->manejaLote()->create();
        $usuario = UserFactory::new()->administrador()->create();
        $detalle = ['producto_id' => $producto->id, 'cantidad' => 5, 'costo_unitario' => 10, 'numero_lote' => 'L-2026-01'];

        app(InventarioService::class)->receivePurchase(['fecha' => '2026-12-01'], [$detalle], $usuario);
        app(InventarioService::class)->receivePurchase(['fecha' => '2026-12-01'], [[...$detalle, 'costo_unitario' => 12]], $usuario);

        expect($producto->lotes()->where('numero_lote', 'L-2026-01')->count())->toBe(2);
    });
});

describe('traducción de la violación en errores de validación', function (): void {
    it('rechaza el alta de un profesional si otra alta registró la misma cédula tras la validación', function (): void {
        Event::listen('eloquent.creating: '.Profesional::class, function (): void {
            DB::table('profesionales')->insert(['nombre' => 'Concurrente', 'cedula_profesional' => 'VET-777']);
        });

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.profesionales.store'), [
                'nombre' => 'Ana',
                'cedula_profesional' => 'VET-777',
                'estado' => 'activo',
            ])
            ->assertSessionHasErrors(['cedula_profesional' => 'Ya existe un profesional con esa cédula.']);

        $this->assertDatabaseMissing('profesionales', ['nombre' => 'Ana']);
    });

    it('rechaza la edición de un profesional si otro tomó la misma cédula tras la validación', function (): void {
        $profesional = ProfesionalFactory::new()->create(['cedula_profesional' => 'VET-100']);
        Event::listen('eloquent.updating: '.Profesional::class, function (): void {
            DB::table('profesionales')->insert(['nombre' => 'Concurrente', 'cedula_profesional' => 'VET-200']);
        });
        $horarios = collect(range(1, 7))->mapWithKeys(fn (int $dia): array => [
            $dia => ['activo' => '0', 'hora_inicio' => null, 'hora_fin' => null],
        ])->all();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.profesionales.update', $profesional), [
                'nombre' => $profesional->nombre,
                'cedula_profesional' => 'VET-200',
                'estado' => 'activo',
                'horarios' => $horarios,
            ])
            ->assertSessionHasErrors(['cedula_profesional' => 'Ya existe un profesional con esa cédula.']);

        expect($profesional->fresh()->cedula_profesional)->toBe('VET-100');
    });

    it('rechaza registrar la atención de una cita que otro proceso atendió sin el candado', function (): void {
        $cita = CitaFactory::new()->programadaPara(CarbonImmutable::parse('2026-12-01 08:30'))->create();
        Event::listen('eloquent.creating: '.Atencion::class, function (Atencion $atencion): void {
            DB::table('atenciones')->insert([
                'folio' => 'ATN-CONCURRENTE',
                'cita_id' => $atencion->cita_id,
                'mascota_id' => $atencion->mascota_id,
                'fecha_atencion' => now(),
                'estado' => 'abierta',
            ]);
        });

        expect(fn () => app(ClinicaService::class)->recordAppointment(
            $cita,
            $cita->profesional,
            $cita->profesional->user,
            ['fecha_atencion' => '2026-12-01T08:30', 'diagnostico' => 'Sano', 'nota' => 'Sin hallazgos.'],
            new Collection,
            app(InventarioService::class),
        ))->toThrow(ValidationException::class, 'Esta cita ya fue atendida o no está asignada a tu perfil.');

        $this->assertDatabaseCount('atenciones', 0);
        expect(Cita::query()->findOrFail($cita->id)->estado)->toBe($cita->estado);
    });

    it('rechaza vincular un propietario si otro proceso creó el mismo vínculo sin el candado', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();
        $propietario = PropietarioFactory::new()->create();
        $insertado = false;
        DB::listen(function (QueryExecuted $consulta) use ($mascota, $propietario, &$insertado): void {
            if (! $insertado && str_contains($consulta->sql, 'exists') && str_contains($consulta->sql, 'mascota_propietario')) {
                $insertado = true;
                unicosInsertarVinculo($mascota, $propietario->id, false);
            }
        });

        expect(fn () => app(MascotaService::class)->assignOwner($mascota, $propietario))
            ->toThrow(ValidationException::class, 'Otro cambio simultáneo modificó los propietarios de la mascota.');
        expect($mascota->propietarios()->where('propietarios.id', $propietario->id)->count())->toBe(0);
    });
});

describe('MascotaService::assignOwner bajo concurrencia', function (): void {
    it('bloquea la fila de la mascota como primera sentencia de la transacción', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();
        $propietario = PropietarioFactory::new()->create();
        $enTransaccion = false;
        $sentencias = [];
        Event::listen(TransactionBeginning::class, function () use (&$enTransaccion): void {
            $enTransaccion = true;
        });
        DB::listen(function (QueryExecuted $consulta) use (&$enTransaccion, &$sentencias): void {
            if ($enTransaccion) {
                $sentencias[] = $consulta->sql;
            }
        });

        app(MascotaService::class)->assignOwner($mascota, $propietario, true);

        expect($sentencias[0])->toStartWith('select')
            ->and(preg_match('/\bfrom [`"]?(\w+)[`"]?/', $sentencias[0], $tabla))->toBe(1)
            ->and($tabla[1])->toBe('mascotas');

        if (DB::connection()->getDriverName() !== 'sqlite') {
            expect($sentencias[0])->toEndWith('for update');
        }
    });

    it('deja un único principal activo aunque la instancia esté obsoleta', function (): void {
        $anterior = PropietarioFactory::new()->create();
        $concurrente = PropietarioFactory::new()->create();
        $nuevo = PropietarioFactory::new()->create();
        $mascotaObsoleta = MascotaFactory::new()->conPropietario($anterior)->create()->load('propietarios');

        app(MascotaService::class)->assignOwner(Mascota::query()->findOrFail($mascotaObsoleta->id), $concurrente, true);
        app(MascotaService::class)->assignOwner($mascotaObsoleta, $nuevo, true);

        $principales = $mascotaObsoleta->propietarios()
            ->wherePivot('estado', 'activo')
            ->wherePivot('es_principal', true)
            ->pluck('propietarios.id');

        expect($principales->all())->toBe([$nuevo->id])
            ->and($mascotaObsoleta->propietarios()->wherePivot('estado', 'activo')->count())->toBe(3);
    });

    it('actualiza sin duplicar el vínculo que otro proceso creó después de cargar la instancia', function (): void {
        $principal = PropietarioFactory::new()->create();
        $secundario = PropietarioFactory::new()->create();
        $mascotaObsoleta = MascotaFactory::new()->conPropietario($principal)->create()->load('propietarios');

        app(MascotaService::class)->assignOwner(Mascota::query()->findOrFail($mascotaObsoleta->id), $secundario);
        app(MascotaService::class)->assignOwner($mascotaObsoleta, $secundario, true);

        $vinculos = DB::table('mascota_propietario')->where('mascota_id', $mascotaObsoleta->id)->get()->keyBy('propietario_id');

        expect($vinculos)->toHaveCount(2)
            ->and((bool) $vinculos[$secundario->id]->es_principal)->toBeTrue()
            ->and((bool) $vinculos[$principal->id]->es_principal)->toBeFalse();
    });
});
