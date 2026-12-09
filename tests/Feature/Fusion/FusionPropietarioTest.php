<?php

/**
 * Fusión de propietarios duplicados a nivel de servicio (`FusionPropietarioService`).
 *
 * Cubre la reasignación de cada tabla con `propietario_id`, los choques en
 * `mascota_propietario` y `permisos_mascota`, la trazabilidad del duplicado,
 * el aplanado de cadenas, los rechazos, el efecto sobre la cuenta de usuario,
 * la auditoría, la atomicidad y la exclusión de fusionados en las búsquedas.
 */

use App\Models\Auditoria;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
use App\Models\Venta;
use App\Models\VinculacionPropietario;
use App\Services\AuditoriaService;
use App\Services\FusionPropietarioService;
use App\Services\PropietarioService;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->servicio = app(FusionPropietarioService::class);
    $this->administrador = UserFactory::new()->administrador()->create();
});

/**
 * Ejecuta la fusión con la huella de una vista previa recién calculada.
 */
function fusionPropietario(Propietario $conservado, Propietario $duplicado, User $actor): Propietario
{
    $servicio = app(FusionPropietarioService::class);
    $huella = $servicio->vistaPrevia($conservado, $duplicado)['huella'];

    return $servicio->fusionar($conservado->fresh(), $duplicado->fresh(), $actor, $huella, '127.0.0.1', 'Pest');
}

/**
 * Vincula la mascota al propietario en `mascota_propietario`.
 */
function fusionVincular(Mascota $mascota, Propietario $propietario, bool $principal, string $estado, string $fechaInicio): void
{
    $propietario->mascotas()->attach($mascota->id, [
        'es_principal' => $principal,
        'estado' => $estado,
        'fecha_inicio' => $fechaInicio,
        'fecha_fin' => $estado === 'activo' ? null : $fechaInicio,
    ]);
}

/**
 * Fila de `mascota_propietario` normalizada para comparar.
 *
 * @return array{estado: string, es_principal: bool, fecha_inicio: ?string, fecha_fin: ?string}
 */
function fusionVinculo(int $mascotaId, int $propietarioId): array
{
    $fila = DB::table('mascota_propietario')
        ->where('mascota_id', $mascotaId)
        ->where('propietario_id', $propietarioId)
        ->sole();

    return [
        'estado' => $fila->estado,
        'es_principal' => (bool) $fila->es_principal,
        'fecha_inicio' => $fila->fecha_inicio,
        'fecha_fin' => $fila->fecha_fin,
    ];
}

/**
 * Registra una venta del propietario con un pago y una devolución.
 */
function fusionVentaConPagoYDevolucion(Propietario $propietario): Venta
{
    $venta = Venta::query()->create([
        'folio' => 'VEN-FUSION-'.$propietario->id,
        'propietario_id' => $propietario->id,
        'fecha' => now(),
        'subtotal' => 100,
        'total' => 100,
    ]);
    DB::table('pagos')->insert(['venta_id' => $venta->id, 'metodo' => 'efectivo', 'monto' => 100]);
    DB::table('devoluciones')->insert([
        'folio' => 'DEV-FUSION-'.$venta->id,
        'venta_id' => $venta->id,
        'fecha' => now(),
        'motivo' => 'Producto equivocado.',
        'total' => 50,
    ]);

    return $venta;
}

describe('reasignación', function (): void {
    it('mueve el historial del duplicado al conservado y deja el duplicado inactivo con su trazabilidad', function (): void {
        $this->freezeSecond();
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->conMascotas(2)->create();
        $mascota = $duplicado->mascotas()->first();
        $cita = CitaFactory::new()->create(['mascota_id' => $mascota->id, 'propietario_id' => $duplicado->id]);
        $atencion = AtencionFactory::new()->sinCita()->create(['mascota_id' => $mascota->id, 'propietario_id' => $duplicado->id]);
        $cirugia = CirugiaFactory::new()->create(['atencion_id' => $atencion->id]);
        $venta = fusionVentaConPagoYDevolucion($duplicado);

        $vista = $this->servicio->vistaPrevia($conservado, $duplicado);

        expect($vista['conteos'])->toBe([
            'mascotas_mover' => 2,
            'mascotas_combinar' => 0,
            'citas' => 1,
            'citas_abiertas' => 1,
            'atenciones' => 1,
            'cirugias' => 1,
            'ventas' => 1,
            'pagos' => 1,
            'devoluciones' => 1,
            'permisos_mover' => 0,
            'permisos_conservados' => 0,
        ])->and($vista['bloqueos'])->toBe([])
            ->and($vista['cuenta'])->toBe('ninguna')
            ->and($vista['huella'])->toHaveLength(40);

        $resultado = fusionPropietario($conservado, $duplicado, $this->administrador);
        $duplicado->refresh();

        expect($resultado->id)->toBe($conservado->id)
            ->and(DB::table('mascota_propietario')->where('propietario_id', $conservado->id)->count())->toBe(2)
            ->and(DB::table('mascota_propietario')->where('propietario_id', $duplicado->id)->exists())->toBeFalse()
            ->and($cita->fresh()->propietario_id)->toBe($conservado->id)
            ->and($atencion->fresh()->propietario_id)->toBe($conservado->id)
            ->and($cirugia->fresh()->propietario_id)->toBe($conservado->id)
            ->and($venta->fresh()->propietario_id)->toBe($conservado->id)
            ->and($duplicado->estado)->toBe('inactivo')
            ->and($duplicado->fusionado_en_id)->toBe($conservado->id)
            ->and($duplicado->fusionado_por)->toBe($this->administrador->id)
            ->and($duplicado->fusionado_at->equalTo(now()))->toBeTrue()
            ->and($duplicado->trashed())->toBeFalse()
            ->and($conservado->fresh()->estado)->toBe('activo');
    });

    it('combina el vínculo de una mascota compartida: la fila del conservado absorbe y la del duplicado se cierra', function (): void {
        $this->freezeSecond();
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->create();
        fusionVincular($mascota, $conservado, false, 'inactivo', '2026-05-01');
        fusionVincular($mascota, $duplicado, true, 'activo', '2025-01-10');

        expect($this->servicio->vistaPrevia($conservado, $duplicado)['conteos'])
            ->toMatchArray(['mascotas_mover' => 0, 'mascotas_combinar' => 1]);

        fusionPropietario($conservado, $duplicado, $this->administrador);

        expect(fusionVinculo($mascota->id, $conservado->id))->toBe([
            'estado' => 'activo',
            'es_principal' => true,
            'fecha_inicio' => '2025-01-10',
            'fecha_fin' => null,
        ])->and(fusionVinculo($mascota->id, $duplicado->id))->toBe([
            'estado' => 'inactivo',
            'es_principal' => false,
            'fecha_inicio' => '2025-01-10',
            'fecha_fin' => today()->toDateString(),
        ]);
    });

    it('mueve los permisos sin choque y deja en el duplicado los que el conservado ya tiene', function (): void {
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->create();
        fusionVincular($mascota, $duplicado, true, 'activo', '2026-01-01');
        DB::table('permisos_mascota')->insert([
            ['mascota_id' => $mascota->id, 'propietario_id' => $conservado->id, 'permiso' => 'agendar', 'permitido' => true],
            ['mascota_id' => $mascota->id, 'propietario_id' => $duplicado->id, 'permiso' => 'agendar', 'permitido' => false],
            ['mascota_id' => $mascota->id, 'propietario_id' => $duplicado->id, 'permiso' => 'ver_expediente', 'permitido' => true],
        ]);

        expect($this->servicio->vistaPrevia($conservado, $duplicado)['conteos'])
            ->toMatchArray(['permisos_mover' => 1, 'permisos_conservados' => 1]);

        fusionPropietario($conservado, $duplicado, $this->administrador);

        expect(DB::table('permisos_mascota')->where('propietario_id', $conservado->id)->orderBy('permiso')->pluck('permitido', 'permiso')->map(fn ($valor) => (bool) $valor)->all())
            ->toBe(['agendar' => true, 'ver_expediente' => true])
            ->and(DB::table('permisos_mascota')->where('propietario_id', $duplicado->id)->pluck('permiso')->all())
            ->toBe(['agendar']);
    });

    it('aplana la cadena: los fusionados antes en el duplicado pasan a apuntar al conservado', function (): void {
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->create();
        $anterior = PropietarioFactory::new()->fusionadoEn($duplicado)->create();

        fusionPropietario($conservado, $duplicado, $this->administrador);

        expect($anterior->fresh()->fusionado_en_id)->toBe($conservado->id);
    });
});

describe('rechazos', function (): void {
    it('rechaza fusiones no permitidas sin modificar nada', function (Closure $preparar, string $mensaje): void {
        [$conservado, $duplicado] = $preparar();
        $cita = CitaFactory::new()->create(['propietario_id' => $duplicado->id]);
        $huella = $this->servicio->vistaPrevia($conservado, $duplicado)['huella'];

        expect(fn () => $this->servicio->fusionar($conservado, $duplicado, $this->administrador, $huella, null, null))
            ->toThrow(ValidationException::class, $mensaje);

        expect($cita->fresh()->propietario_id)->toBe($duplicado->id)
            ->and(Auditoria::query()->where('accion', 'propietario_fusionado')->exists())->toBeFalse();
    })->with([
        'consigo mismo' => [function (): array {
            $propietario = PropietarioFactory::new()->create();

            return [$propietario, $propietario];
        }, 'consigo mismo'],
        'duplicado ya fusionado' => [function (): array {
            $conservado = PropietarioFactory::new()->create();

            return [$conservado, PropietarioFactory::new()->fusionadoEn(PropietarioFactory::new()->create())->create()];
        }, 'ya fue fusionado en otro.'],
        'conservado ya fusionado' => [function (): array {
            return [PropietarioFactory::new()->fusionadoEn(PropietarioFactory::new()->create())->create(), PropietarioFactory::new()->create()];
        }, 'no puede conservarse'],
        'conservado inactivo' => [function (): array {
            return [PropietarioFactory::new()->inactivo()->create(), PropietarioFactory::new()->create()];
        }, 'debe estar activo'],
        'conservado eliminado' => [function (): array {
            $conservado = PropietarioFactory::new()->create();
            $conservado->delete();

            return [$conservado, PropietarioFactory::new()->create()];
        }, 'ya no existe o fue eliminado'],
    ]);

    it('rechaza la fusión si los datos cambiaron desde la vista previa', function (): void {
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->create();
        $huella = $this->servicio->vistaPrevia($conservado, $duplicado)['huella'];
        $citaNueva = CitaFactory::new()->create(['propietario_id' => $duplicado->id]);

        expect(fn () => $this->servicio->fusionar($conservado, $duplicado, $this->administrador, $huella, null, null))
            ->toThrow(ValidationException::class, FusionPropietarioService::MENSAJE_HUELLA_OBSOLETA);

        expect($duplicado->fresh()->estaFusionado())->toBeFalse()
            ->and($citaNueva->fresh()->propietario_id)->toBe($duplicado->id);
    });
});

describe('cuenta de usuario', function (): void {
    it('retira la cuenta del duplicado y revierte su vinculación cuando ambos tienen la misma', function (): void {
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->create();
        $cuenta = UserFactory::new()->conRol('Propietario')->create();
        $conservado->forceFill(['user_id' => $cuenta->id])->save();
        $duplicado->forceFill(['user_id' => $cuenta->id])->save();
        $vinculacion = VinculacionPropietarioFactory::new()->activa()->create(['propietario_id' => $duplicado->id, 'user_id' => $cuenta->id]);

        expect($this->servicio->vistaPrevia($conservado, $duplicado)['cuenta'])->toBe('misma');

        fusionPropietario($conservado, $duplicado, $this->administrador);
        $vinculacion->refresh();

        expect($duplicado->fresh()->user_id)->toBeNull()
            ->and($conservado->fresh()->user_id)->toBe($cuenta->id)
            ->and($vinculacion->estado)->toBe(VinculacionPropietario::ESTADO_REVERTIDA)
            ->and($vinculacion->motivo_reversion)->toBe('Fusionada en '.$conservado->codigo)
            ->and($vinculacion->propietario_id)->toBe($duplicado->id);
    });

    it('transfiere la cuenta del duplicado al conservado cuando fusiona un Administrador', function (): void {
        $conservado = PropietarioFactory::new()->conMascotas()->create();
        $duplicado = PropietarioFactory::new()->create();
        $cuenta = UserFactory::new()->conRol('Propietario')->create();
        $duplicado->forceFill(['user_id' => $cuenta->id])->save();
        $anterior = VinculacionPropietarioFactory::new()->activa()->create(['propietario_id' => $duplicado->id, 'user_id' => $cuenta->id]);

        fusionPropietario($conservado, $duplicado, $this->administrador);

        $nueva = VinculacionPropietario::query()->where('propietario_id', $conservado->id)->sole();

        expect($conservado->fresh()->user_id)->toBe($cuenta->id)
            ->and($duplicado->fresh()->user_id)->toBeNull()
            ->and($anterior->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_REVERTIDA)
            ->and($nueva->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA)
            ->and($nueva->metodo_verificacion)->toBe(VinculacionPropietario::METODO_FUSION)
            ->and($nueva->user_id)->toBe($cuenta->id)
            ->and($nueva->verificada_por)->toBe($this->administrador->id)
            ->and($nueva->snapshot['conteos']['mascotas'])->toBe(1);
    });

    it('conserva la cuenta del conservado y le agrega el historial del duplicado cuando fusiona un Administrador', function (): void {
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->conMascotas()->create();
        $cuenta = UserFactory::new()->conRol('Propietario')->create();
        $conservado->forceFill(['user_id' => $cuenta->id])->save();
        $vinculacion = VinculacionPropietarioFactory::new()->activa()->create(['propietario_id' => $conservado->id, 'user_id' => $cuenta->id]);
        $mascota = $duplicado->mascotas()->sole();

        expect($this->servicio->vistaPrevia($conservado, $duplicado, $this->administrador))
            ->cuenta->toBe('ampliar')
            ->bloqueos->toBe([]);

        fusionPropietario($conservado, $duplicado, $this->administrador);

        expect($conservado->fresh()->user_id)->toBe($cuenta->id)
            ->and($vinculacion->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA)
            ->and(fusionVinculo($mascota->id, $conservado->id)['estado'])->toBe('activo')
            ->and(Auditoria::query()->where('accion', 'propietario_fusionado')->sole()->datos_nuevos['cuenta'])
            ->toBe(['accion' => 'ampliar', 'user_id' => $cuenta->id]);
    });

    it('impide a la Recepcionista toda fusión que afecta a una cuenta de cliente', function (Closure $preparar, string $accion): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->conMascotas()->create();
        $cuenta = UserFactory::new()->conRol('Propietario')->create();
        $preparar($conservado, $duplicado, $cuenta);
        $mensaje = 'Esta fusión afecta a una cuenta de cliente vinculada; debe realizarla un Administrador';

        expect($this->servicio->vistaPrevia($conservado, $duplicado, $recepcionista))
            ->cuenta->toBe($accion)
            ->bloqueos->toBe([$mensaje])
            ->and(fn () => fusionPropietario($conservado, $duplicado, $recepcionista))->toThrow(ValidationException::class, $mensaje);

        expect($duplicado->fresh()->estaFusionado())->toBeFalse()
            ->and(VinculacionPropietario::query()->where('estado', VinculacionPropietario::ESTADO_REVERTIDA)->exists())->toBeFalse()
            ->and(DB::table('mascota_propietario')->where('propietario_id', $conservado->id)->exists())->toBeFalse();
    })->with([
        'solo el conservado tiene cuenta' => [function (Propietario $conservado, Propietario $duplicado, User $cuenta): void {
            $conservado->forceFill(['user_id' => $cuenta->id])->save();
        }, 'ampliar'],
        'ambos tienen la misma cuenta' => [function (Propietario $conservado, Propietario $duplicado, User $cuenta): void {
            $conservado->forceFill(['user_id' => $cuenta->id])->save();
            $duplicado->forceFill(['user_id' => $cuenta->id])->save();
            VinculacionPropietarioFactory::new()->activa()->create(['propietario_id' => $duplicado->id, 'user_id' => $cuenta->id]);
        }, 'misma'],
        'solo el duplicado tiene cuenta' => [function (Propietario $conservado, Propietario $duplicado, User $cuenta): void {
            $duplicado->forceFill(['user_id' => $cuenta->id])->save();
            VinculacionPropietarioFactory::new()->activa()->create(['propietario_id' => $duplicado->id, 'user_id' => $cuenta->id]);
        }, 'transferir'],
    ]);

    it('bloquea la fusión con cuentas distintas o con una vinculación pendiente', function (Closure $preparar, string $accion): void {
        $conservado = PropietarioFactory::new()->create();
        $duplicado = PropietarioFactory::new()->create();
        $preparar($conservado, $duplicado);

        $vista = $this->servicio->vistaPrevia($conservado, $duplicado, $this->administrador);

        expect($vista['cuenta'])->toBe($accion)
            ->and($vista['bloqueos'])->toHaveCount(1)
            ->and(fn () => fusionPropietario($conservado, $duplicado, $this->administrador))->toThrow(ValidationException::class);

        expect($duplicado->fresh()->estaFusionado())->toBeFalse();
    })->with([
        'cuentas distintas' => [function (Propietario $conservado, Propietario $duplicado): void {
            $conservado->forceFill(['user_id' => UserFactory::new()->conRol('Propietario')->create()->id])->save();
            $duplicado->forceFill(['user_id' => UserFactory::new()->conRol('Propietario')->create()->id])->save();
        }, 'conflicto'],
        'vinculación pendiente en el duplicado' => [function (Propietario $conservado, Propietario $duplicado): void {
            VinculacionPropietarioFactory::new()->create(['propietario_id' => $duplicado->id]);
        }, 'pendiente'],
    ]);
});

it('audita la fusión en ambos propietarios con conteos y sin datos personales', function (): void {
    $conservado = PropietarioFactory::new()->create();
    $duplicado = PropietarioFactory::new()->conMascotas()->create();
    CitaFactory::new()->create(['mascota_id' => $duplicado->mascotas()->first()->id, 'propietario_id' => $duplicado->id]);

    fusionPropietario($conservado, $duplicado, $this->administrador);

    $fusionado = Auditoria::query()->where('accion', 'propietario_fusionado')->sole();
    $absorbido = Auditoria::query()->where('accion', 'propietario_absorbido')->sole();

    expect($fusionado->only(['user_id', 'entidad', 'entidad_id', 'ip', 'user_agent']))->toBe([
        'user_id' => $this->administrador->id,
        'entidad' => 'propietario',
        'entidad_id' => $conservado->id,
        'ip' => '127.0.0.1',
        'user_agent' => 'Pest',
    ])->and($fusionado->datos_anteriores)->toBe(['duplicado_id' => $duplicado->id, 'duplicado_codigo' => $duplicado->codigo])
        ->and($fusionado->datos_nuevos['movidos'])->toMatchArray(['mascotas_mover' => 1, 'citas' => 1])
        ->and($fusionado->datos_nuevos['cuenta'])->toBe(['accion' => 'ninguna'])
        ->and(json_encode($fusionado->datos_nuevos))->not->toContain($duplicado->telefono)
        ->and($absorbido->entidad_id)->toBe($duplicado->id)
        ->and($absorbido->datos_nuevos)->toBe(['fusionado_en_id' => $conservado->id]);
});

it('revierte todos los cambios si la fusión falla a mitad de camino', function (): void {
    $conservado = PropietarioFactory::new()->create();
    $duplicado = PropietarioFactory::new()->conMascotas()->create();
    $cita = CitaFactory::new()->create(['mascota_id' => $duplicado->mascotas()->first()->id, 'propietario_id' => $duplicado->id]);
    $huella = $this->servicio->vistaPrevia($conservado, $duplicado)['huella'];
    $this->mock(AuditoriaService::class)->shouldReceive('registrar')->andThrow(new RuntimeException('Fallo simulado'));

    expect(fn () => app(FusionPropietarioService::class)->fusionar($conservado, $duplicado, $this->administrador, $huella, null, null))
        ->toThrow(RuntimeException::class, 'Fallo simulado');

    expect($duplicado->fresh()->estaFusionado())->toBeFalse()
        ->and($duplicado->fresh()->estado)->toBe('activo')
        ->and($cita->fresh()->propietario_id)->toBe($duplicado->id)
        ->and(DB::table('mascota_propietario')->where('propietario_id', $duplicado->id)->count())->toBe(1);
});

describe('exclusión de fusionados', function (): void {
    it('filtra los propietarios fusionados con el scope sinFusionar', function (): void {
        $conservado = PropietarioFactory::new()->create();
        PropietarioFactory::new()->fusionadoEn($conservado)->create();

        expect(Propietario::query()->sinFusionar()->pluck('id')->all())->toBe([$conservado->id]);
    });

    it('no ofrece fusionados en la búsqueda ni en los posibles duplicados', function (): void {
        $servicio = app(PropietarioService::class);
        $conservado = PropietarioFactory::new()->create(['nombre' => 'Rosalía', 'telefono' => '55 1234 5678', 'email' => 'rosalia@example.com']);
        $fusionado = PropietarioFactory::new()->fusionadoEn($conservado)->create(['nombre' => 'Rosalía', 'telefono' => '+52 55 1234 5678', 'email' => 'rosalia@example.com']);
        $fusionado->forceFill(['estado' => 'activo'])->save();

        expect($servicio->buscar('Rosalía')->pluck('id')->all())->toBe([$conservado->id])
            ->and($servicio->posiblesDuplicados('5512345678', 'rosalia@example.com')->pluck('id')->all())->toBe([$conservado->id])
            ->and($servicio->posiblesDuplicadosDe($conservado)->all())->toBe([]);
    });

    it('detecta como posible duplicado el mismo teléfono capturado con lada', function (): void {
        $original = PropietarioFactory::new()->create(['telefono' => '55-1234-5678', 'email' => 'a@example.com']);
        $copia = PropietarioFactory::new()->create(['telefono' => '+52 (55) 1234 5678', 'email' => 'b@example.com']);
        $eliminado = PropietarioFactory::new()->create(['telefono' => '5512345678', 'email' => 'c@example.com']);
        $eliminado->delete();

        expect(app(PropietarioService::class)->posiblesDuplicadosDe($original)->pluck('id')->all())->toBe([$copia->id]);
    });
});
