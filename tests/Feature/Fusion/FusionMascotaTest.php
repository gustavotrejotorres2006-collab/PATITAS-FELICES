<?php

/**
 * Fusión de mascotas duplicadas a nivel de servicio (`FusionMascotaService`).
 *
 * Cubre la reasignación de cada tabla con `mascota_id`, los choques en
 * `mascota_propietario` y `permisos_mascota`, la trazabilidad de la duplicada,
 * el aplanado de cadenas, los rechazos (propietarios distintos, especie,
 * citas solapadas, hospitalizaciones en curso, huella), la auditoría y el
 * scope `sinFusionar()`.
 */

use App\Models\Atencion;
use App\Models\Auditoria;
use App\Models\CatalogoVacuna;
use App\Models\Hospitalizacion;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
use App\Models\Vacunacion;
use App\Services\FusionMascotaService;
use App\Services\FusionPropietarioService;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->servicio = app(FusionMascotaService::class);
    $this->administrador = UserFactory::new()->administrador()->create();
    $this->propietario = PropietarioFactory::new()->create();
});

/**
 * Ejecuta la fusión con la huella de una vista previa recién calculada.
 */
function fusionMascota(Mascota $conservada, Mascota $duplicada, User $actor): Mascota
{
    $servicio = app(FusionMascotaService::class);
    $huella = $servicio->vistaPrevia($conservada, $duplicada)['huella'];

    return $servicio->fusionar($conservada->fresh(), $duplicada->fresh(), $actor, $huella, '127.0.0.1', 'Pest');
}

/**
 * Mascota de perro vinculada al propietario indicado.
 */
function fusionMascotaDe(Propietario $propietario, bool $principal = true, string $estado = 'activo'): Mascota
{
    return MascotaFactory::new()->conPropietario($propietario, $principal, $estado)->create();
}

/**
 * Fila de `mascota_propietario` normalizada para comparar.
 *
 * @return array{estado: string, es_principal: bool, fecha_fin: ?string}
 */
function fusionMascotaVinculo(int $mascotaId, int $propietarioId): array
{
    $fila = DB::table('mascota_propietario')
        ->where('mascota_id', $mascotaId)
        ->where('propietario_id', $propietarioId)
        ->sole();

    return ['estado' => $fila->estado, 'es_principal' => (bool) $fila->es_principal, 'fecha_fin' => $fila->fecha_fin];
}

/**
 * Interna la atención.
 */
function fusionMascotaInternar(Atencion $atencion): Hospitalizacion
{
    return Hospitalizacion::query()->create([
        'folio' => 'HOS-FUSION-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now()->subHour(),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);
}

describe('reasignación', function (): void {
    it('mueve el historial clínico y la agenda a la conservada y deja la duplicada inactiva con su trazabilidad', function (): void {
        $this->freezeSecond();
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario);
        $vacuna = CatalogoVacuna::query()->create(['nombre' => 'Rabia', 'especie' => 'perro']);
        $vacunacion = Vacunacion::query()->create(['mascota_id' => $duplicada->id, 'vacuna_id' => $vacuna->id, 'fecha_aplicacion' => '2026-01-01']);
        $alergia = $duplicada->alergias()->create(['sustancia' => 'Penicilina', 'activa' => true]);
        DB::table('desparasitaciones')->insert(['mascota_id' => $duplicada->id, 'producto' => 'Desparasitante', 'fecha' => '2026-02-01']);
        DB::table('antecedentes_clinicos')->insert(['mascota_id' => $duplicada->id, 'tipo' => 'cirugia', 'descripcion' => 'Antecedente.']);
        DB::table('seguimientos')->insert(['mascota_id' => $duplicada->id, 'fecha_programada' => now()->addWeek(), 'motivo' => 'Revisión.']);
        $cita = CitaFactory::new()->create(['mascota_id' => $duplicada->id, 'propietario_id' => $this->propietario->id]);
        $atencion = AtencionFactory::new()->sinCita()->create(['mascota_id' => $duplicada->id, 'propietario_id' => $this->propietario->id]);
        $hospitalizacion = fusionMascotaInternar($atencion);
        CirugiaFactory::new()->create(['atencion_id' => $atencion->id]);

        $vista = $this->servicio->vistaPrevia($conservada, $duplicada);

        expect($vista['conteos'])->toBe([
            'vacunaciones' => 1,
            'desparasitaciones' => 1,
            'alergias' => 1,
            'antecedentes' => 1,
            'seguimientos' => 1,
            'citas' => 1,
            'citas_abiertas' => 1,
            'atenciones' => 1,
            'hospitalizaciones' => 1,
            'cirugias' => 1,
            'vinculos_mover' => 0,
            'vinculos_combinar' => 1,
            'permisos_mover' => 0,
            'permisos_conservados' => 0,
        ])->and($vista['bloqueos'])->toBe([]);

        fusionMascota($conservada, $duplicada, $this->administrador);
        $duplicada->refresh();

        foreach (['desparasitaciones', 'antecedentes_clinicos', 'seguimientos'] as $tabla) {
            expect(DB::table($tabla)->where('mascota_id', $conservada->id)->count())->toBe(1, $tabla);
        }

        expect($vacunacion->fresh()->mascota_id)->toBe($conservada->id)
            ->and($alergia->fresh()->mascota_id)->toBe($conservada->id)
            ->and($cita->fresh()->mascota_id)->toBe($conservada->id)
            ->and($atencion->fresh()->mascota_id)->toBe($conservada->id)
            ->and($hospitalizacion->fresh()->atencion_id)->toBe($atencion->id)
            ->and($duplicada->estado)->toBe('inactivo')
            ->and($duplicada->fusionado_en_id)->toBe($conservada->id)
            ->and($duplicada->fusionado_por)->toBe($this->administrador->id)
            ->and($duplicada->fusionado_at->equalTo(now()))->toBeTrue()
            ->and($duplicada->trashed())->toBeFalse();
    });

    it('cierra el vínculo repetido de la duplicada y conserva el principal de la conservada', function (): void {
        $this->freezeSecond();
        $otro = PropietarioFactory::new()->create();
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario);
        $duplicada->propietarios()->attach($otro->id, ['es_principal' => false, 'estado' => 'activo', 'fecha_inicio' => '2026-01-01']);

        fusionMascota($conservada, $duplicada, $this->administrador);

        expect(fusionMascotaVinculo($conservada->id, $this->propietario->id))->toBe(['estado' => 'activo', 'es_principal' => true, 'fecha_fin' => null])
            ->and(fusionMascotaVinculo($duplicada->id, $this->propietario->id))->toBe(['estado' => 'inactivo', 'es_principal' => false, 'fecha_fin' => today()->toDateString()])
            ->and(fusionMascotaVinculo($conservada->id, $otro->id))->toBe(['estado' => 'activo', 'es_principal' => false, 'fecha_fin' => null]);
    });

    it('pasa el principal a la conservada cuando el vínculo repetido de la duplicada lo era y la conservada no tenía', function (): void {
        $conservada = fusionMascotaDe($this->propietario, principal: false);
        $duplicada = fusionMascotaDe($this->propietario, principal: true);

        fusionMascota($conservada, $duplicada, $this->administrador);

        expect(fusionMascotaVinculo($conservada->id, $this->propietario->id)['es_principal'])->toBeTrue()
            ->and(fusionMascotaVinculo($duplicada->id, $this->propietario->id)['es_principal'])->toBeFalse();
    });

    it('mueve sin choque un vínculo principal de la duplicada como no principal si la conservada ya tiene principal', function (): void {
        $otro = PropietarioFactory::new()->create();
        $conservada = fusionMascotaDe($this->propietario, principal: true);
        $duplicada = fusionMascotaDe($this->propietario, principal: false);
        $duplicada->propietarios()->attach($otro->id, ['es_principal' => true, 'estado' => 'activo', 'fecha_inicio' => '2026-01-01']);

        fusionMascota($conservada, $duplicada, $this->administrador);

        expect(fusionMascotaVinculo($conservada->id, $otro->id))->toBe(['estado' => 'activo', 'es_principal' => false, 'fecha_fin' => null])
            ->and(fusionMascotaVinculo($conservada->id, $this->propietario->id)['es_principal'])->toBeTrue();
    });

    it('mueve los permisos sin choque y deja en la duplicada los que la conservada ya tiene', function (): void {
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario);
        DB::table('permisos_mascota')->insert([
            ['mascota_id' => $conservada->id, 'propietario_id' => $this->propietario->id, 'permiso' => 'agendar', 'permitido' => true],
            ['mascota_id' => $duplicada->id, 'propietario_id' => $this->propietario->id, 'permiso' => 'agendar', 'permitido' => false],
            ['mascota_id' => $duplicada->id, 'propietario_id' => $this->propietario->id, 'permiso' => 'ver_expediente', 'permitido' => true],
        ]);

        expect($this->servicio->vistaPrevia($conservada, $duplicada)['conteos'])
            ->toMatchArray(['permisos_mover' => 1, 'permisos_conservados' => 1]);

        fusionMascota($conservada, $duplicada, $this->administrador);

        expect(DB::table('permisos_mascota')->where('mascota_id', $conservada->id)->orderBy('permiso')->pluck('permiso')->all())->toBe(['agendar', 'ver_expediente'])
            ->and(DB::table('permisos_mascota')->where('mascota_id', $duplicada->id)->pluck('permiso')->all())->toBe(['agendar']);
    });

    it('aplana la cadena: las fusionadas antes en la duplicada pasan a apuntar a la conservada', function (): void {
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario);
        $anterior = MascotaFactory::new()->fusionadaEn($duplicada)->create();

        fusionMascota($conservada, $duplicada, $this->administrador);

        expect($anterior->fresh()->fusionado_en_id)->toBe($conservada->id);
    });
});

describe('rechazos', function (): void {
    it('rechaza fusiones no permitidas sin modificar nada', function (Closure $preparar, string $mensaje): void {
        [$conservada, $duplicada] = $preparar($this->propietario);
        $alergia = $duplicada->alergias()->create(['sustancia' => 'Polen', 'activa' => true]);
        $huella = $this->servicio->vistaPrevia($conservada, $duplicada)['huella'];

        expect(fn () => $this->servicio->fusionar($conservada, $duplicada, $this->administrador, $huella, null, null))
            ->toThrow(ValidationException::class, $mensaje);

        expect($alergia->fresh()->mascota_id)->toBe($duplicada->id)
            ->and(Auditoria::query()->where('accion', 'mascota_fusionada')->exists())->toBeFalse();
    })->with([
        'consigo misma' => [function (Propietario $propietario): array {
            $mascota = fusionMascotaDe($propietario);

            return [$mascota, $mascota];
        }, 'consigo misma'],
        'duplicada ya fusionada' => [function (Propietario $propietario): array {
            $destino = fusionMascotaDe($propietario);

            return [fusionMascotaDe($propietario), MascotaFactory::new()->conPropietario($propietario, false)->fusionadaEn($destino)->create()];
        }, 'ya fue fusionada en otra.'],
        'conservada ya fusionada' => [function (Propietario $propietario): array {
            $destino = fusionMascotaDe($propietario);

            return [MascotaFactory::new()->conPropietario($propietario, false)->fusionadaEn($destino)->create(), fusionMascotaDe($propietario)];
        }, 'no puede conservarse'],
        'conservada inactiva' => [function (Propietario $propietario): array {
            return [MascotaFactory::new()->inactivo()->conPropietario($propietario)->create(), fusionMascotaDe($propietario)];
        }, 'debe estar activa'],
        'propietarios distintos' => [function (Propietario $propietario): array {
            return [fusionMascotaDe($propietario), fusionMascotaDe(PropietarioFactory::new()->create())];
        }, 'compartir un propietario con vínculo activo'],
        'vínculo compartido inactivo' => [function (Propietario $propietario): array {
            return [fusionMascotaDe($propietario), fusionMascotaDe($propietario, false, 'inactivo')];
        }, 'compartir un propietario con vínculo activo'],
        'especie distinta' => [function (Propietario $propietario): array {
            return [fusionMascotaDe($propietario), MascotaFactory::new()->gato()->conPropietario($propietario)->create()];
        }, 'misma especie'],
        'citas solapadas' => [function (Propietario $propietario): array {
            $conservada = fusionMascotaDe($propietario);
            $duplicada = fusionMascotaDe($propietario);
            $inicio = today()->addDays(2)->setTime(10, 0);
            CitaFactory::new()->programadaPara($inicio, 30)->create(['mascota_id' => $conservada->id, 'propietario_id' => $propietario->id]);
            CitaFactory::new()->programadaPara($inicio->copy()->addMinutes(15), 30)->create(['mascota_id' => $duplicada->id, 'propietario_id' => $propietario->id]);

            return [$conservada, $duplicada];
        }, 'citas que se cruzan'],
        'ambas internadas' => [function (Propietario $propietario): array {
            $conservada = fusionMascotaDe($propietario);
            $duplicada = fusionMascotaDe($propietario);
            fusionMascotaInternar(AtencionFactory::new()->sinCita()->create(['mascota_id' => $conservada->id, 'propietario_id' => $propietario->id]));
            fusionMascotaInternar(AtencionFactory::new()->sinCita()->create(['mascota_id' => $duplicada->id, 'propietario_id' => $propietario->id]));

            return [$conservada, $duplicada];
        }, 'hospitalización en curso'],
    ]);

    it('permite fusionar cuando las citas que se cruzan están canceladas', function (): void {
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario);
        $inicio = today()->addDays(2)->setTime(10, 0);
        CitaFactory::new()->programadaPara($inicio)->create(['mascota_id' => $conservada->id, 'propietario_id' => $this->propietario->id]);
        CitaFactory::new()->cancelada()->programadaPara($inicio)->create(['mascota_id' => $duplicada->id, 'propietario_id' => $this->propietario->id]);

        fusionMascota($conservada, $duplicada, $this->administrador);

        expect(DB::table('citas')->where('mascota_id', $conservada->id)->count())->toBe(2);
    });

    it('rechaza la fusión si los datos cambiaron desde la vista previa', function (): void {
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario);
        $huella = $this->servicio->vistaPrevia($conservada, $duplicada)['huella'];
        $duplicada->alergias()->create(['sustancia' => 'Polen', 'activa' => true]);

        expect(fn () => $this->servicio->fusionar($conservada, $duplicada, $this->administrador, $huella, null, null))
            ->toThrow(ValidationException::class, FusionPropietarioService::MENSAJE_HUELLA_OBSOLETA);

        expect($duplicada->fresh()->estaFusionada())->toBeFalse();
    });
});

describe('cuenta de cliente', function (): void {
    it('impide a la Recepcionista fusionar si un propietario con vínculo activo tiene cuenta de cliente', function (Closure $preparar): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario, principal: false);
        $cuenta = UserFactory::new()->conRol('Propietario')->create();
        $preparar($this->propietario, $conservada, $duplicada, $cuenta);
        $mensaje = 'Esta fusión afecta a una cuenta de cliente vinculada; debe realizarla un Administrador';

        expect($this->servicio->vistaPrevia($conservada, $duplicada, $recepcionista)['bloqueos'])->toBe([$mensaje])
            ->and(fn () => fusionMascota($conservada, $duplicada, $recepcionista))->toThrow(ValidationException::class, $mensaje);

        expect($duplicada->fresh()->estaFusionada())->toBeFalse();
    })->with([
        'el propietario común' => [function (Propietario $comun, Mascota $conservada, Mascota $duplicada, User $cuenta): void {
            $comun->forceFill(['user_id' => $cuenta->id])->save();
        }],
        'otro propietario de la duplicada' => [function (Propietario $comun, Mascota $conservada, Mascota $duplicada, User $cuenta): void {
            $otro = PropietarioFactory::new()->create(['user_id' => $cuenta->id]);
            $otro->mascotas()->attach($duplicada->id, ['es_principal' => false, 'estado' => 'activo', 'fecha_inicio' => '2024-01-01']);
        }],
        'otro propietario de la conservada' => [function (Propietario $comun, Mascota $conservada, Mascota $duplicada, User $cuenta): void {
            $otro = PropietarioFactory::new()->create(['user_id' => $cuenta->id]);
            $otro->mascotas()->attach($conservada->id, ['es_principal' => false, 'estado' => 'activo', 'fecha_inicio' => '2024-01-01']);
        }],
    ]);

    it('permite al Administrador fusionar aunque un propietario tenga cuenta de cliente', function (): void {
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario, principal: false);
        $otro = PropietarioFactory::new()->create(['user_id' => UserFactory::new()->conRol('Propietario')->create()->id]);
        $otro->mascotas()->attach($duplicada->id, ['es_principal' => false, 'estado' => 'activo', 'fecha_inicio' => '2024-01-01']);

        expect($this->servicio->vistaPrevia($conservada, $duplicada, $this->administrador)['bloqueos'])->toBe([]);

        fusionMascota($conservada, $duplicada, $this->administrador);

        expect($duplicada->fresh()->fusionado_en_id)->toBe($conservada->id)
            ->and(fusionMascotaVinculo($conservada->id, $otro->id)['estado'])->toBe('activo');
    });

    it('permite a la Recepcionista fusionar si la cuenta es de un propietario con vínculo inactivo', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $conservada = fusionMascotaDe($this->propietario);
        $duplicada = fusionMascotaDe($this->propietario, principal: false);
        $anterior = PropietarioFactory::new()->create(['user_id' => UserFactory::new()->conRol('Propietario')->create()->id]);
        $anterior->mascotas()->attach($duplicada->id, ['es_principal' => false, 'estado' => 'inactivo', 'fecha_inicio' => '2023-01-01', 'fecha_fin' => '2023-06-01']);

        fusionMascota($conservada, $duplicada, $recepcionista);

        expect($duplicada->fresh()->fusionado_en_id)->toBe($conservada->id);
    });
});

it('audita la fusión en ambas mascotas con conteos y sin contenido clínico', function (): void {
    $conservada = fusionMascotaDe($this->propietario);
    $duplicada = fusionMascotaDe($this->propietario);
    $duplicada->alergias()->create(['sustancia' => 'Penicilina', 'activa' => true]);

    fusionMascota($conservada, $duplicada, $this->administrador);

    $fusionada = Auditoria::query()->where('accion', 'mascota_fusionada')->sole();
    $absorbida = Auditoria::query()->where('accion', 'mascota_absorbida')->sole();

    expect($fusionada->only(['user_id', 'entidad', 'entidad_id', 'ip', 'user_agent']))->toBe([
        'user_id' => $this->administrador->id,
        'entidad' => 'mascota',
        'entidad_id' => $conservada->id,
        'ip' => '127.0.0.1',
        'user_agent' => 'Pest',
    ])->and($fusionada->datos_anteriores)->toBe(['duplicado_id' => $duplicada->id, 'duplicado_codigo' => $duplicada->codigo])
        ->and($fusionada->datos_nuevos['movidos'])->toMatchArray(['alergias' => 1])
        ->and(json_encode($fusionada->datos_nuevos))->not->toContain('Penicilina')
        ->and($absorbida->entidad_id)->toBe($duplicada->id)
        ->and($absorbida->datos_nuevos)->toBe(['fusionado_en_id' => $conservada->id]);
});

it('filtra las mascotas fusionadas con el scope sinFusionar', function (): void {
    $conservada = fusionMascotaDe($this->propietario);
    MascotaFactory::new()->fusionadaEn($conservada)->create();

    expect(Mascota::query()->sinFusionar()->pluck('id')->all())->toBe([$conservada->id]);
});

it('ofrece como candidatas solo otras mascotas activas no fusionadas de sus propietarios, primero la misma especie', function (): void {
    $mascota = fusionMascotaDe($this->propietario, principal: false);
    $gato = MascotaFactory::new()->gato()->conPropietario($this->propietario, false)->create(['nombre' => 'Aaron']);
    $perro = MascotaFactory::new()->conPropietario($this->propietario, false)->create(['nombre' => 'Zeus']);
    MascotaFactory::new()->conPropietario($this->propietario, false)->fusionadaEn($perro)->create();
    MascotaFactory::new()->inactivo()->conPropietario($this->propietario, false)->create();
    fusionMascotaDe(PropietarioFactory::new()->create());

    expect(app(FusionMascotaService::class)->candidatas($mascota)->pluck('id')->all())->toBe([$perro->id, $gato->id]);
});
