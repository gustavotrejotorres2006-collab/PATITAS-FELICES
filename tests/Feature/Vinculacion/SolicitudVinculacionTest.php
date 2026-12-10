<?php

/**
 * Solicitudes de vinculación del portal de clientes.
 *
 * - El cliente solicita (`cliente.vinculacion.solicitar`) la ficha sugerida
 *   por correo; el id de la ficha nunca viene del formulario y solicitar
 *   nunca vincula (`propietarios.user_id` sigue NULL).
 * - El Administrador o el Superadministrador confirman o rechazan
 *   (`portal.vinculaciones.*`); confirmar revalida las invariantes y rechazar
 *   no toca la ficha. El resto de roles recibe 403.
 * - El enlace «Solicitudes de vinculación» del menú es solo para administradores.
 * - Las fichas registradas por el cliente en el portal (`origen` = portal)
 *   nunca se sugieren ni se vinculan por correo coincidente: solo con
 *   verificación presencial.
 */

use App\Http\Controllers\Cliente\VinculacionController;
use App\Models\Auditoria;
use App\Models\Propietario;
use App\Models\User;
use App\Models\VinculacionPropietario;
use App\Services\VinculacionPropietarioService;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Mensaje genérico de `VinculacionController::store()` cuando no hay ficha que
 * solicitar (el controlador no lo expone como constante).
 */
const SOLICITUD_MENSAJE_SIN_FICHA = 'No encontramos una ficha de la clínica que puedas solicitar. Comunícate con la clínica.';

/**
 * Cuenta Propietario verificada y una ficha de la clínica sin cuenta con su mismo correo.
 *
 * @return array{0: User, 1: Propietario}
 */
function solicitudCuentaYFicha(string $correo = 'cliente@example.com'): array
{
    return [
        UserFactory::new()->propietario()->create(['email' => $correo]),
        PropietarioFactory::new()->create(['email' => strtoupper($correo)]),
    ];
}

/**
 * Solicitud pendiente de la cuenta sobre la ficha, como la crea el portal.
 */
function solicitudPendiente(User $cuenta, Propietario $ficha): VinculacionPropietario
{
    return VinculacionPropietarioFactory::new()->create([
        'propietario_id' => $ficha->id,
        'user_id' => $cuenta->id,
        'solicitada_por' => $cuenta->id,
    ]);
}

describe('el cliente solicita la vinculación', function (): void {
    it('crea una solicitud pendiente de la ficha sugerida sin vincularla', function (): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHas('success');

        $solicitud = VinculacionPropietario::query()->sole();

        expect($solicitud->propietario_id)->toBe($ficha->id)
            ->and($solicitud->user_id)->toBe($cuenta->id)
            ->and($solicitud->estado)->toBe(VinculacionPropietario::ESTADO_PENDIENTE)
            ->and($solicitud->metodo_verificacion)->toBe(VinculacionPropietario::METODO_CORREO_COINCIDENTE)
            ->and($solicitud->solicitada_por)->toBe($cuenta->id)
            ->and($solicitud->verificada_por)->toBeNull()
            ->and($solicitud->vinculada_at)->toBeNull()
            ->and($ficha->fresh()->user_id)->toBeNull()
            ->and(Auditoria::query()->where('accion', 'propietario_vinculado')->exists())->toBeFalse();

        $auditoria = Auditoria::query()->where('accion', 'vinculacion_solicitada')->sole();
        expect($auditoria->user_id)->toBe($cuenta->id)
            ->and($auditoria->entidad_id)->toBe($ficha->id)
            ->and($auditoria->datos_nuevos)->toBe([
                'user_id' => $cuenta->id,
                'vinculacion_id' => $solicitud->id,
                'estado' => VinculacionPropietario::ESTADO_PENDIENTE,
            ]);
    });

    it('ignora el id de ficha enviado en el formulario', function (): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $otraFicha = PropietarioFactory::new()->create(['email' => 'otra@example.com']);

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'), [
                'propietario_id' => $otraFicha->id,
                'propietario' => $otraFicha->id,
            ])
            ->assertSessionHasNoErrors();

        expect(VinculacionPropietario::query()->sole()->propietario_id)->toBe($ficha->id);
    });

    it('rechaza la solicitud sin ficha sugerida aunque el formulario envíe una', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'sin-ficha@example.com']);
        $fichaAjena = PropietarioFactory::new()->create(['email' => 'ajena@example.com']);

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'), ['propietario_id' => $fichaAjena->id])
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors('vinculacion');

        expect(VinculacionPropietario::query()->exists())->toBeFalse()
            ->and($fichaAjena->fresh()->user_id)->toBeNull();
    });

    it('rechaza una segunda solicitud mientras la primera sigue pendiente', function (): void {
        [$cuenta] = solicitudCuentaYFicha();

        $this->actingAs($cuenta)->post(route('cliente.vinculacion.solicitar'))->assertSessionHasNoErrors();
        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors('vinculacion');

        expect(VinculacionPropietario::query()->count())->toBe(1);
    });

    it('rechaza la solicitud de una cuenta con el correo sin verificar', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create(['email' => 'nover@example.com']);
        $ficha = PropietarioFactory::new()->create(['email' => 'nover@example.com']);

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors(['vinculacion' => VinculacionController::MENSAJE_CORREO_SIN_VERIFICAR]);

        expect(VinculacionPropietario::query()->exists())->toBeFalse()
            ->and($ficha->fresh()->user_id)->toBeNull();
    });

    it('rechaza la ficha que ya tiene cuenta o una vinculación abierta', function (Closure $preparar): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $userIdAntes = $preparar($ficha);
        $vinculacionesAntes = VinculacionPropietario::query()->count();

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertDontSee(route('cliente.vinculacion.solicitar'), false);

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors(['vinculacion' => SOLICITUD_MENSAJE_SIN_FICHA]);

        expect(VinculacionPropietario::query()->count())->toBe($vinculacionesAntes)
            ->and($ficha->fresh()->user_id)->toBe($userIdAntes);
    })->with([
        'ficha con otra cuenta' => [function (Propietario $ficha): int {
            $otra = UserFactory::new()->propietario()->create();
            $ficha->forceFill(['user_id' => $otra->id])->save();

            return $otra->id;
        }],
        'ficha con una solicitud pendiente de otra cuenta' => [function (Propietario $ficha): ?int {
            solicitudPendiente(UserFactory::new()->propietario()->create(), $ficha);

            return null;
        }],
    ]);

    it('rechaza la solicitud de una cuenta que ya tiene ficha vinculada', function (): void {
        [$cuenta] = solicitudCuentaYFicha();
        $propia = PropietarioFactory::new()->create(['user_id' => $cuenta->id, 'email' => 'propia@example.com']);
        VinculacionPropietarioFactory::new()->activa()->create(['propietario_id' => $propia->id, 'user_id' => $cuenta->id]);

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertSessionHasErrors('vinculacion');

        expect(VinculacionPropietario::query()->pendiente()->exists())->toBeFalse();
    });
});

describe('pantalla de solicitudes y permisos', function (): void {
    it('lista las solicitudes pendientes al Administrador y al Superadministrador', function (Closure $crearActor): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        solicitudPendiente($cuenta, $ficha);

        $this->actingAs($crearActor())
            ->get(route('portal.vinculaciones.solicitudes'))
            ->assertOk()
            ->assertSee($ficha->codigo)
            ->assertSee($cuenta->email);
    })->with([
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create()],
        'Superadministrador' => [fn (): User => UserFactory::new()->superadministrador()->create()],
    ]);

    it('niega la pantalla, la confirmación y el rechazo a los demás roles', function (Closure $crearActor): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);
        $actor = $crearActor();

        $this->actingAs($actor)->get(route('portal.vinculaciones.solicitudes'))->assertForbidden();
        $this->actingAs($actor)->post(route('portal.vinculaciones.confirmar', $solicitud))->assertForbidden();
        $this->actingAs($actor)->post(route('portal.vinculaciones.rechazar', $solicitud))->assertForbidden();

        expect($solicitud->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_PENDIENTE)
            ->and($ficha->fresh()->user_id)->toBeNull();
    })->with([
        'Recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create()],
        'Veterinario' => [fn (): User => UserFactory::new()->veterinario()->create()],
        'Propietario' => [fn (): User => UserFactory::new()->propietario()->create()],
    ]);

    it('muestra el enlace del menú solo a los administradores', function (Closure $crearActor, string $ruta, bool $loVe): void {
        $respuesta = $this->actingAs($crearActor())->get(route($ruta))->assertOk();

        if ($loVe) {
            $respuesta->assertSee('Solicitudes de vinculación')
                ->assertSee(route('portal.vinculaciones.solicitudes'), false);
        } else {
            $respuesta->assertDontSee('Solicitudes de vinculación')
                ->assertDontSee(route('portal.vinculaciones.solicitudes'), false);
        }
    })->with([
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create(), 'portal.dashboard', true],
        'Superadministrador' => [fn (): User => UserFactory::new()->superadministrador()->create(), 'portal.dashboard', true],
        'Recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create(), 'portal.citas.index', false],
    ]);
});

describe('confirmación', function (): void {
    it('vincula la ficha al confirmar el Administrador o el Superadministrador', function (Closure $crearActor): void {
        $this->freezeSecond();
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);
        $actor = $crearActor();

        $this->actingAs($actor)
            ->post(route('portal.vinculaciones.confirmar', $solicitud))
            ->assertRedirect(route('portal.vinculaciones.solicitudes'))
            ->assertSessionHas('success');

        $solicitud->refresh();

        expect($ficha->fresh()->user_id)->toBe($cuenta->id)
            ->and($solicitud->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA)
            ->and($solicitud->solicitada_por)->toBe($cuenta->id)
            ->and($solicitud->verificada_por)->toBe($actor->id)
            ->and($solicitud->vinculada_at->equalTo(now()))->toBeTrue()
            ->and($solicitud->snapshot)->toHaveKeys(['mascota_ids', 'conteos'])
            ->and(VinculacionPropietario::query()->count())->toBe(1);

        $auditoria = Auditoria::query()->where('accion', 'propietario_vinculado')->sole();
        expect($auditoria->user_id)->toBe($actor->id)
            ->and($auditoria->datos_nuevos)->toBe([
                'user_id' => $cuenta->id,
                'vinculacion_id' => $solicitud->id,
                'metodo' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
            ]);

        $this->actingAs($cuenta)->get(route('cliente.inicio'))->assertOk()->assertDontSee('está en revisión');
    })->with([
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create()],
        'Superadministrador' => [fn (): User => UserFactory::new()->superadministrador()->create()],
    ]);

    it('revalida las invariantes y deja la solicitud pendiente si ya no se cumplen', function (Closure $cambiar, string $claveError): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);
        $userIdEsperado = $cambiar($cuenta, $ficha);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.confirmar', $solicitud))
            ->assertRedirect(route('portal.vinculaciones.solicitudes'))
            ->assertSessionHasErrors($claveError);

        expect($solicitud->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_PENDIENTE)
            ->and($ficha->fresh()->user_id)->toBe($userIdEsperado)
            ->and(Auditoria::query()->where('accion', 'propietario_vinculado')->exists())->toBeFalse();
    })->with([
        'la ficha se vinculó a otra cuenta entretanto' => [function (User $cuenta, Propietario $ficha): int {
            $otra = UserFactory::new()->propietario()->create();
            $ficha->forceFill(['user_id' => $otra->id])->save();

            return $otra->id;
        }, 'propietario'],
        'la ficha se desactivó' => [function (User $cuenta, Propietario $ficha): ?int {
            $ficha->forceFill(['estado' => 'inactivo'])->save();

            return null;
        }, 'propietario'],
        'la ficha se fusionó' => [function (User $cuenta, Propietario $ficha): ?int {
            $destino = PropietarioFactory::new()->create();
            $ficha->forceFill(['fusionado_en_id' => $destino->id, 'fusionado_at' => now()])->save();

            return null;
        }, 'propietario'],
        'la cuenta se desactivó' => [function (User $cuenta): ?int {
            $cuenta->forceFill(['estado' => 'inactivo'])->save();

            return null;
        }, 'user_id'],
        'el correo de la ficha cambió' => [function (User $cuenta, Propietario $ficha): ?int {
            $ficha->forceFill(['email' => 'distinto@example.com'])->save();

            return null;
        }, 'metodo_verificacion'],
    ]);

    it('no confirma una solicitud que ya no está pendiente', function (string $estado): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);
        $solicitud->forceFill(['estado' => $estado])->save();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.confirmar', $solicitud))
            ->assertSessionHasErrors(['vinculacion' => 'La solicitud ya no está pendiente; no se realizó ningún cambio.']);

        expect($solicitud->fresh()->estado)->toBe($estado)
            ->and($ficha->fresh()->user_id)->toBeNull();
    })->with([VinculacionPropietario::ESTADO_RECHAZADA, VinculacionPropietario::ESTADO_REVERTIDA]);

    it('responde 404 a una solicitud inexistente', function (): void {
        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.confirmar', 999999))
            ->assertNotFound();
    });
});

describe('rechazo', function (): void {
    it('marca la solicitud como rechazada con quién, cuándo y el motivo sin tocar la ficha', function (): void {
        $this->freezeSecond();
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);
        $fichaAntes = $ficha->fresh()->only(['user_id', 'estado', 'email', 'updated_at']);
        $administrador = UserFactory::new()->administrador()->create();

        $this->travel(5)->minutes();

        $this->actingAs($administrador)
            ->post(route('portal.vinculaciones.rechazar', $solicitud), ['motivo' => '  La ficha   es de otra persona  '])
            ->assertRedirect(route('portal.vinculaciones.solicitudes'))
            ->assertSessionHas('success');

        $solicitud->refresh();

        expect($solicitud->estado)->toBe(VinculacionPropietario::ESTADO_RECHAZADA)
            ->and($solicitud->revertida_por)->toBe($administrador->id)
            ->and($solicitud->revertida_at->equalTo(now()))->toBeTrue()
            ->and($solicitud->motivo_reversion)->toBe('La ficha es de otra persona')
            ->and($solicitud->verificada_por)->toBeNull()
            ->and($solicitud->vinculada_at)->toBeNull()
            ->and($ficha->fresh()->only(['user_id', 'estado', 'email', 'updated_at']))->toEqual($fichaAntes);

        $auditoria = Auditoria::query()->where('accion', 'vinculacion_rechazada')->sole();
        expect($auditoria->user_id)->toBe($administrador->id)
            ->and($auditoria->entidad_id)->toBe($ficha->id)
            ->and($auditoria->datos_anteriores)->toBe([
                'vinculacion_id' => $solicitud->id,
                'estado' => VinculacionPropietario::ESTADO_PENDIENTE,
            ])
            ->and($auditoria->datos_nuevos)->toBe([
                'vinculacion_id' => $solicitud->id,
                'user_id' => $cuenta->id,
                'estado' => VinculacionPropietario::ESTADO_RECHAZADA,
            ]);
    });

    it('acepta el rechazo sin motivo y lo guarda como NULL', function (): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);

        $this->actingAs(UserFactory::new()->superadministrador()->create())
            ->post(route('portal.vinculaciones.rechazar', $solicitud), ['motivo' => ''])
            ->assertSessionHasNoErrors();

        expect($solicitud->fresh())
            ->estado->toBe(VinculacionPropietario::ESTADO_RECHAZADA)
            ->motivo_reversion->toBeNull();
    });

    it('valida el motivo del rechazo', function (string $motivo): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.rechazar', $solicitud), ['motivo' => $motivo])
            ->assertSessionHasErrors('motivo');

        expect($solicitud->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_PENDIENTE);
    })->with([
        'número de documento completo' => ['INE 123456789'],
        'más de 255 caracteres' => [str_repeat('a', 256)],
    ]);

    it('no rechaza una solicitud que ya no está pendiente', function (): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);
        $solicitud->forceFill(['estado' => VinculacionPropietario::ESTADO_RECHAZADA])->save();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.rechazar', $solicitud))
            ->assertSessionHasErrors('vinculacion');

        expect(Auditoria::query()->where('accion', 'vinculacion_rechazada')->exists())->toBeFalse();
    });

    it('impide volver a solicitar la ficha durante los 30 días siguientes al rechazo', function (): void {
        $this->freezeSecond();
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.rechazar', $solicitud))
            ->assertSessionHasNoErrors();

        $this->travel(VinculacionPropietarioService::DIAS_ESPERA_TRAS_RECHAZO)->days();

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertSee('Tu solicitud anterior fue rechazada')
            ->assertDontSee(route('cliente.vinculacion.solicitar'), false);

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors(['vinculacion' => VinculacionPropietarioService::MENSAJE_SOLICITUD_RECHAZADA_RECIENTE]);

        expect(VinculacionPropietario::query()->pendiente()->exists())->toBeFalse();
    });

    it('permite volver a solicitar la ficha pasados 30 días del rechazo', function (): void {
        $this->freezeSecond();
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.rechazar', $solicitud))
            ->assertSessionHasNoErrors();

        $this->travel(VinculacionPropietarioService::DIAS_ESPERA_TRAS_RECHAZO + 1)->days();

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertSee(route('cliente.vinculacion.solicitar'), false)
            ->assertDontSee('Tu solicitud anterior fue rechazada');

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertSessionHasNoErrors();

        expect(VinculacionPropietario::query()->pendiente()->sole())
            ->user_id->toBe($cuenta->id)
            ->propietario_id->toBe($ficha->id);
    });

    it('permite a otra cuenta solicitar la ficha rechazada a la primera', function (): void {
        [$cuenta, $ficha] = solicitudCuentaYFicha();
        $solicitud = solicitudPendiente($cuenta, $ficha);
        $otraCuenta = UserFactory::new()->propietario()->create(['email' => 'titular@example.com']);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.rechazar', $solicitud))
            ->assertSessionHasNoErrors();

        $ficha->forceFill(['email' => 'titular@example.com'])->save();

        $this->actingAs($otraCuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertSessionHasNoErrors();

        expect(VinculacionPropietario::query()->pendiente()->sole())
            ->user_id->toBe($otraCuenta->id)
            ->propietario_id->toBe($ficha->id);
    });
});

describe('fichas registradas por el cliente en el portal', function (): void {
    it('tras revertir alta_portal no sugiere la ficha ni permite solicitarla o vincularla por correo', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);
        $ficha = PropietarioFactory::new()->desdePortal()->create(['email' => 'cliente@example.com', 'user_id' => $cuenta->id]);
        $altaPortal = VinculacionPropietarioFactory::new()->activa()->create([
            'propietario_id' => $ficha->id,
            'user_id' => $cuenta->id,
            'metodo_verificacion' => VinculacionPropietario::METODO_ALTA_PORTAL,
            'solicitada_por' => $cuenta->id,
            'verificada_por' => $cuenta->id,
        ]);

        $this->actingAs($administrador)
            ->post(route('portal.vinculaciones.revertir', $altaPortal), ['motivo_reversion' => 'Cuenta sin verificar.', 'confirmacion' => '1'])
            ->assertSessionHasNoErrors();

        expect($ficha->fresh()->user_id)->toBeNull();

        $this->actingAs($cuenta)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertViewHas('hayFichaSugerida', false)
            ->assertDontSee(route('cliente.vinculacion.solicitar'), false);

        $this->actingAs($cuenta)
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionHasErrors(['vinculacion' => SOLICITUD_MENSAJE_SIN_FICHA]);

        expect(fn () => app(VinculacionPropietarioService::class)->solicitar($cuenta, $ficha->fresh(), null, null))
            ->toThrow(ValidationException::class, VinculacionPropietarioService::MENSAJE_FICHA_PORTAL_SOLO_PRESENCIAL);

        $this->actingAs($administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $ficha), [
                'user_id' => $cuenta->id,
                'metodo_verificacion' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
                'confirmacion' => '1',
            ])
            ->assertSessionHasErrors(['metodo_verificacion' => VinculacionPropietarioService::MENSAJE_FICHA_PORTAL_SOLO_PRESENCIAL]);

        expect($ficha->fresh()->user_id)->toBeNull()
            ->and(VinculacionPropietario::query()->whereIn('estado', [
                VinculacionPropietario::ESTADO_ACTIVA,
                VinculacionPropietario::ESTADO_PENDIENTE,
            ])->exists())->toBeFalse();
    });

    it('muestra el origen de la ficha en la pantalla de solicitudes', function (): void {
        [$cuentaClinica, $fichaClinica] = solicitudCuentaYFicha('clinica@example.com');
        solicitudPendiente($cuentaClinica, $fichaClinica);
        $cuentaPortal = UserFactory::new()->propietario()->create(['email' => 'portal@example.com']);
        solicitudPendiente($cuentaPortal, PropietarioFactory::new()->desdePortal()->create(['email' => 'portal@example.com']));

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.vinculaciones.solicitudes'))
            ->assertOk()
            ->assertSee('Registrada en la clínica')
            ->assertSee('Registrada por el cliente en el portal');
    });

    it('no confirma una solicitud por correo pendiente sobre una ficha del portal', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'portal@example.com']);
        $ficha = PropietarioFactory::new()->desdePortal()->create(['email' => 'portal@example.com']);
        $solicitud = solicitudPendiente($cuenta, $ficha);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.vinculaciones.confirmar', $solicitud))
            ->assertRedirect(route('portal.vinculaciones.solicitudes'))
            ->assertSessionHasErrors(['metodo_verificacion' => VinculacionPropietarioService::MENSAJE_FICHA_PORTAL_SOLO_PRESENCIAL]);

        expect($solicitud->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_PENDIENTE)
            ->and($ficha->fresh()->user_id)->toBeNull()
            ->and(Auditoria::query()->where('accion', 'propietario_vinculado')->exists())->toBeFalse();
    });
});
