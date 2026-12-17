<?php

/**
 * Fusión de propietarios cuando una de las fichas la registró el cliente en
 * el portal (`origen` = portal, vinculación `alta_portal`, identidad sin
 * verificar).
 *
 * - Frente a una ficha de la clínica, o del portal con historial, la acción de
 *   la cuenta es `verificar` y la fusión queda bloqueada para cualquier actor
 *   (incluido el Administrador), en ambos sentidos y sin cambios en la base.
 * - Dos fichas del portal sin historial conservan el comportamiento previo
 *   (`transferir` / `ampliar`).
 * - Tras deshacer la vinculación y vincular con verificación presencial, la
 *   fusión vuelve a permitirse.
 * - Una vinculación `correo_coincidente` sobre una ficha del portal tampoco
 *   verifica la identidad.
 * - Las fichas absorbidas y las mascotas con registros clínicos cuentan como
 *   datos de la clínica.
 * - La acción de la cuenta se calcula una vez: la vista previa y la fusión
 *   coinciden aunque mover las citas cambie el resultado.
 * - La fusión de mascotas se bloquea si expone datos de la clínica a una
 *   cuenta sin verificar.
 */

use App\Models\CatalogoVacuna;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
use App\Models\Vacunacion;
use App\Models\VinculacionPropietario;
use App\Services\FusionMascotaService;
use App\Services\FusionPropietarioService;
use App\Services\VinculacionPropietarioService;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    $this->administrador = UserFactory::new()->administrador()->create();
});

/**
 * Ficha registrada por el cliente en el portal y vinculada a su cuenta con
 * `alta_portal`, como la deja `AltaPropietarioPortalService::registrarFicha()`.
 *
 * @return array{0: User, 1: Propietario, 2: VinculacionPropietario}
 */
function fusionPortalFichaConCuenta(): array
{
    $cuenta = UserFactory::new()->propietario()->create();
    $ficha = PropietarioFactory::new()->desdePortal()->conMascotas()->create(['user_id' => $cuenta->id]);
    $vinculacion = VinculacionPropietarioFactory::new()->activa()->create([
        'propietario_id' => $ficha->id,
        'user_id' => $cuenta->id,
        'metodo_verificacion' => VinculacionPropietario::METODO_ALTA_PORTAL,
        'solicitada_por' => $cuenta->id,
        'verificada_por' => $cuenta->id,
    ]);

    return [$cuenta, $ficha, $vinculacion];
}

/**
 * Ordena el par (ficha con cuenta, otra ficha) según si la ficha con cuenta se conserva.
 *
 * @return array{0: Propietario, 1: Propietario}
 */
function fusionPortalPar(Propietario $fichaConCuenta, Propietario $otraFicha, bool $conCuentaConservada): array
{
    return $conCuentaConservada ? [$fichaConCuenta, $otraFicha] : [$otraFicha, $fichaConCuenta];
}

/**
 * Estado de las tablas que la fusión modifica, para comprobar que nada cambió.
 *
 * @return array<string, list<array<string, mixed>>>
 */
function fusionPortalEstadoBase(): array
{
    return collect(['propietarios', 'vinculaciones_propietario', 'mascota_propietario', 'citas', 'auditoria'])
        ->mapWithKeys(fn (string $tabla): array => [
            $tabla => DB::table($tabla)->orderBy('id')->get()->map(fn (object $fila): array => (array) $fila)->all(),
        ])
        ->all();
}

/**
 * Abre la vista previa como `$actor` y envía la confirmación con su huella.
 */
function fusionPortalConfirmar(TestCase $prueba, User $actor, Propietario $conservado, Propietario $duplicado): TestResponse
{
    $huella = $prueba->actingAs($actor)
        ->get(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
        ->assertOk()
        ->viewData('resumen')['huella'];

    return $prueba->post(route('portal.propietarios.fusion.store', [$conservado, $duplicado]), [
        'confirmacion' => '1',
        'palabra_confirmacion' => 'FUSIONAR',
        'huella' => $huella,
    ]);
}

/**
 * Registra una vacunación de la mascota (registro clínico de la clínica).
 */
function fusionPortalVacunar(Mascota $mascota): Vacunacion
{
    $vacuna = CatalogoVacuna::query()->firstOrCreate(['nombre' => 'Rabia', 'especie' => 'perro']);

    return Vacunacion::query()->create(['mascota_id' => $mascota->id, 'vacuna_id' => $vacuna->id, 'fecha_aplicacion' => '2026-01-01']);
}

/**
 * Ficha vinculada a una cuenta con el método indicado, como la dejaría el
 * servicio de vinculación (o un dato anterior a las reglas actuales).
 *
 * @return array{0: User, 1: Propietario}
 */
function fusionPortalFichaVinculadaCon(string $metodo, bool $delPortal, string $correo = 'cliente@example.com'): array
{
    $cuenta = UserFactory::new()->propietario()->create(['email' => $correo]);
    $factory = $delPortal ? PropietarioFactory::new()->desdePortal() : PropietarioFactory::new();
    $ficha = $factory->conMascotas()->create(['email' => $correo, 'user_id' => $cuenta->id]);
    VinculacionPropietarioFactory::new()->activa()->create([
        'propietario_id' => $ficha->id,
        'user_id' => $cuenta->id,
        'metodo_verificacion' => $metodo,
        'solicitada_por' => $cuenta->id,
    ]);

    return [$cuenta, $ficha];
}

describe('ficha del portal sin verificar frente a una ficha de la clínica', function (): void {
    it('muestra el origen y el bloqueo en la vista previa del Administrador', function (bool $conCuentaConservada): void {
        [, $fichaPortal] = fusionPortalFichaConCuenta();
        $fichaClinica = PropietarioFactory::new()->conMascotas()->create();
        [$conservado, $duplicado] = fusionPortalPar($fichaPortal, $fichaClinica, $conCuentaConservada);

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
            ->assertOk()
            ->assertViewHas('puedeFusionar', false)
            ->assertViewHas('resumen', fn (array $resumen): bool => $resumen['cuenta'] === VinculacionPropietarioService::FUSION_CUENTA_VERIFICAR
                && $resumen['bloqueos'] === [VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR])
            ->assertSee('Registrada por el cliente en el portal')
            ->assertSee('Registrada en la clínica')
            ->assertSee(VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR);
    })->with([
        'ficha del portal duplicada' => [false],
        'ficha del portal conservada' => [true],
    ]);

    it('rechaza la fusión del Administrador y del Superadministrador sin modificar la base', function (bool $conCuentaConservada, Closure $crearActor): void {
        [, $fichaPortal] = fusionPortalFichaConCuenta();
        $fichaClinica = PropietarioFactory::new()->conMascotas()->create();
        CitaFactory::new()->create(['mascota_id' => $fichaClinica->mascotas()->sole()->id, 'propietario_id' => $fichaClinica->id]);
        [$conservado, $duplicado] = fusionPortalPar($fichaPortal, $fichaClinica, $conCuentaConservada);
        $actor = $crearActor();

        $this->actingAs($actor)->get(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))->assertOk();
        $estadoAntes = fusionPortalEstadoBase();

        fusionPortalConfirmar($this, $actor, $conservado, $duplicado)
            ->assertRedirect(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
            ->assertSessionHasErrors(['duplicado' => VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR]);

        expect(fusionPortalEstadoBase())->toEqual($estadoAntes);
    })->with([
        'ficha del portal duplicada' => [false],
        'ficha del portal conservada' => [true],
    ])->with([
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create()],
        'Superadministrador' => [fn (): User => UserFactory::new()->superadministrador()->create()],
    ]);
});

describe('dos fichas del portal', function (): void {
    it('mantiene transferir o ampliar si la otra ficha no tiene historial y fusiona el Administrador', function (bool $conCuentaConservada, string $accion): void {
        [$cuenta, $fichaPortal] = fusionPortalFichaConCuenta();
        $otraFichaPortal = PropietarioFactory::new()->desdePortal()->conMascotas()->create();
        [$conservado, $duplicado] = fusionPortalPar($fichaPortal, $otraFichaPortal, $conCuentaConservada);

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
            ->assertOk()
            ->assertViewHas('puedeFusionar', true)
            ->assertViewHas('resumen', fn (array $resumen): bool => $resumen['cuenta'] === $accion && $resumen['bloqueos'] === [])
            ->assertDontSee(VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR);

        fusionPortalConfirmar($this, $this->administrador, $conservado, $duplicado)
            ->assertRedirect(route('portal.propietarios.show', $conservado))
            ->assertSessionHasNoErrors();

        expect($duplicado->fresh()->fusionado_en_id)->toBe($conservado->id)
            ->and($conservado->fresh()->user_id)->toBe($cuenta->id);
    })->with([
        'ficha con cuenta duplicada' => [false, VinculacionPropietarioService::FUSION_CUENTA_TRANSFERIR],
        'ficha con cuenta conservada' => [true, VinculacionPropietarioService::FUSION_CUENTA_AMPLIAR],
    ]);

    it('exige verificar si la otra ficha del portal ya tiene citas en la clínica', function (bool $conCuentaConservada): void {
        [, $fichaPortal] = fusionPortalFichaConCuenta();
        $otraFichaPortal = PropietarioFactory::new()->desdePortal()->conMascotas()->create();
        CitaFactory::new()->create(['mascota_id' => $otraFichaPortal->mascotas()->sole()->id, 'propietario_id' => $otraFichaPortal->id]);
        [$conservado, $duplicado] = fusionPortalPar($fichaPortal, $otraFichaPortal, $conCuentaConservada);

        expect(app(FusionPropietarioService::class)->vistaPrevia($conservado, $duplicado, $this->administrador))
            ->cuenta->toBe(VinculacionPropietarioService::FUSION_CUENTA_VERIFICAR)
            ->bloqueos->toBe([VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR]);
    })->with([
        'ficha con cuenta duplicada' => [false],
        'ficha con cuenta conservada' => [true],
    ]);

    it('sigue sin verificar la cuenta tras fusionar dos fichas del portal', function (): void {
        [$cuenta, $fichaPortal] = fusionPortalFichaConCuenta();
        $otraFichaPortal = PropietarioFactory::new()->desdePortal()->create();

        fusionPortalConfirmar($this, $this->administrador, $otraFichaPortal, $fichaPortal)->assertSessionHasNoErrors();

        expect(VinculacionPropietario::query()->where('propietario_id', $otraFichaPortal->id)->activa()->sole())
            ->metodo_verificacion->toBe(VinculacionPropietario::METODO_FUSION)
            ->user_id->toBe($cuenta->id);

        $fichaClinica = PropietarioFactory::new()->create();

        expect(app(FusionPropietarioService::class)->vistaPrevia($fichaClinica, $otraFichaPortal->fresh(), $this->administrador))
            ->cuenta->toBe(VinculacionPropietarioService::FUSION_CUENTA_VERIFICAR)
            ->bloqueos->toBe([VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR]);
    });
});

it('permite la fusión tras deshacer la vinculación y vincular con verificación presencial', function (): void {
    [$cuenta, $fichaPortal, $vinculacion] = fusionPortalFichaConCuenta();
    $fichaClinica = PropietarioFactory::new()->conMascotas()->create();
    $servicio = app(VinculacionPropietarioService::class);

    $servicio->revertir($vinculacion, 'Cuenta sin verificar', $this->administrador, '127.0.0.1', 'Pest');
    $servicio->vincular(
        $fichaPortal->fresh(),
        $cuenta,
        VinculacionPropietario::METODO_PRESENCIAL,
        'INE terminación 1234',
        $this->administrador,
        '127.0.0.1',
        'Pest',
    );

    $this->actingAs($this->administrador)
        ->get(route('portal.propietarios.fusion.preview', [$fichaClinica, $fichaPortal]))
        ->assertOk()
        ->assertViewHas('puedeFusionar', true)
        ->assertViewHas('resumen', fn (array $resumen): bool => $resumen['cuenta'] === VinculacionPropietarioService::FUSION_CUENTA_TRANSFERIR)
        ->assertDontSee(VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR);

    fusionPortalConfirmar($this, $this->administrador, $fichaClinica, $fichaPortal)
        ->assertRedirect(route('portal.propietarios.show', $fichaClinica))
        ->assertSessionHasNoErrors();

    expect($fichaPortal->fresh()->fusionado_en_id)->toBe($fichaClinica->id)
        ->and($fichaClinica->fresh()->user_id)->toBe($cuenta->id);
});

describe('vinculación por correo coincidente sobre una ficha del portal', function (): void {
    it('cuenta como no verificada y bloquea la fusión con una ficha de la clínica', function (bool $conCuentaConservada): void {
        [, $fichaPortal] = fusionPortalFichaVinculadaCon(VinculacionPropietario::METODO_CORREO_COINCIDENTE, delPortal: true);
        $fichaClinica = PropietarioFactory::new()->conMascotas()->create();
        [$conservado, $duplicado] = fusionPortalPar($fichaPortal, $fichaClinica, $conCuentaConservada);

        expect(app(VinculacionPropietarioService::class)->cuentaSinVerificar($fichaPortal))->toBeTrue();

        $estadoAntes = fusionPortalEstadoBase();

        fusionPortalConfirmar($this, $this->administrador, $conservado, $duplicado)
            ->assertSessionHasErrors(['duplicado' => VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR]);

        expect(fusionPortalEstadoBase())->toEqual($estadoAntes);
    })->with([
        'ficha del portal duplicada' => [false],
        'ficha del portal conservada' => [true],
    ]);

    it('sigue verificada si la ficha con correo coincidente es de la clínica', function (): void {
        [, $fichaClinica] = fusionPortalFichaVinculadaCon(VinculacionPropietario::METODO_CORREO_COINCIDENTE, delPortal: false);
        $otraFichaClinica = PropietarioFactory::new()->conMascotas()->create();

        expect(app(VinculacionPropietarioService::class)->cuentaSinVerificar($fichaClinica))->toBeFalse()
            ->and(app(FusionPropietarioService::class)->vistaPrevia($fichaClinica, $otraFichaClinica, $this->administrador))
            ->cuenta->toBe(VinculacionPropietarioService::FUSION_CUENTA_AMPLIAR)
            ->bloqueos->toBe([]);
    });
});

describe('ficha del portal tras revertir alta_portal', function (): void {
    it('no se revincula por correo y una vinculación por correo previa sigue bloqueando la fusión', function (): void {
        [$cuenta, $fichaPortal, $altaPortal] = fusionPortalFichaConCuenta();
        $fichaPortal->forceFill(['email' => $cuenta->email])->save();
        $fichaClinica = PropietarioFactory::new()->conMascotas()->create();
        $servicio = app(VinculacionPropietarioService::class);

        $servicio->revertir($altaPortal, 'Cuenta sin verificar', $this->administrador, '127.0.0.1', 'Pest');

        expect(fn () => $servicio->vincular(
            $fichaPortal->fresh(),
            $cuenta,
            VinculacionPropietario::METODO_CORREO_COINCIDENTE,
            null,
            $this->administrador,
            '127.0.0.1',
            'Pest',
        ))->toThrow(ValidationException::class, VinculacionPropietarioService::MENSAJE_FICHA_PORTAL_SOLO_PRESENCIAL);

        expect($fichaPortal->fresh()->user_id)->toBeNull();

        VinculacionPropietarioFactory::new()->activa()->create([
            'propietario_id' => $fichaPortal->id,
            'user_id' => $cuenta->id,
            'metodo_verificacion' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
            'solicitada_por' => $cuenta->id,
        ]);
        $fichaPortal->refresh()->forceFill(['user_id' => $cuenta->id])->save();
        $estadoAntes = fusionPortalEstadoBase();

        fusionPortalConfirmar($this, $this->administrador, $fichaClinica, $fichaPortal)
            ->assertSessionHasErrors(['duplicado' => VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR]);

        expect(fusionPortalEstadoBase())->toEqual($estadoAntes);
    });
});

describe('datos de la clínica absorbidos por una ficha del portal', function (): void {
    it('exige verificar tras absorber una ficha de la clínica con mascotas vacunadas', function (bool $conCuentaConservada): void {
        $fichaPortalSinCuenta = PropietarioFactory::new()->desdePortal()->create();
        $fichaClinica = PropietarioFactory::new()->conMascotas()->create();
        fusionPortalVacunar($fichaClinica->mascotas()->sole());

        fusionPortalConfirmar($this, $this->administrador, $fichaPortalSinCuenta, $fichaClinica)
            ->assertSessionHasNoErrors();

        expect($fichaClinica->fresh()->fusionado_en_id)->toBe($fichaPortalSinCuenta->id);

        [, $fichaAltaPortal] = fusionPortalFichaConCuenta();
        [$conservado, $duplicado] = fusionPortalPar($fichaAltaPortal, $fichaPortalSinCuenta->fresh(), $conCuentaConservada);
        $estadoAntes = fusionPortalEstadoBase();

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
            ->assertOk()
            ->assertViewHas('puedeFusionar', false)
            ->assertViewHas('resumen', fn (array $resumen): bool => $resumen['cuenta'] === VinculacionPropietarioService::FUSION_CUENTA_VERIFICAR);

        fusionPortalConfirmar($this, $this->administrador, $conservado, $duplicado)
            ->assertSessionHasErrors(['duplicado' => VinculacionPropietarioService::MENSAJE_FUSION_CUENTA_SIN_VERIFICAR]);

        expect(fusionPortalEstadoBase())->toEqual($estadoAntes);
    })->with([
        'ficha con cuenta duplicada' => [false],
        'ficha con cuenta conservada' => [true],
    ]);

    it('considera datos de la clínica cada señal por separado', function (Closure $preparar): void {
        $fichaPortalSinCuenta = PropietarioFactory::new()->desdePortal()->conMascotas()->create();
        $preparar($fichaPortalSinCuenta);
        [, $fichaAltaPortal] = fusionPortalFichaConCuenta();

        expect(app(VinculacionPropietarioService::class)->tieneDatosDeLaClinica($fichaPortalSinCuenta))->toBeTrue()
            ->and(app(FusionPropietarioService::class)->vistaPrevia($fichaPortalSinCuenta, $fichaAltaPortal, $this->administrador))
            ->cuenta->toBe(VinculacionPropietarioService::FUSION_CUENTA_VERIFICAR);
    })->with([
        'absorbió una ficha de la clínica sin historial' => [function (Propietario $ficha): void {
            PropietarioFactory::new()->fusionadoEn($ficha)->create();
        }],
        'una mascota tiene una vacunación' => [function (Propietario $ficha): void {
            fusionPortalVacunar($ficha->mascotas()->sole());
        }],
    ]);

    it('no exige verificar si la ficha del portal no tiene datos de la clínica', function (): void {
        $fichaPortalSinCuenta = PropietarioFactory::new()->desdePortal()->conMascotas()->create();

        expect(app(VinculacionPropietarioService::class)->tieneDatosDeLaClinica($fichaPortalSinCuenta))->toBeFalse();
    });
});

it('transfiere la cuenta cuando la vista previa lo permitió aunque mover las citas cambie la acción', function (): void {
    [$cuenta, $fichaConCitas] = fusionPortalFichaConCuenta();
    $cita = CitaFactory::new()->create(['mascota_id' => $fichaConCitas->mascotas()->sole()->id, 'propietario_id' => $fichaConCitas->id]);
    $fichaVacia = PropietarioFactory::new()->desdePortal()->create();

    $this->actingAs($this->administrador)
        ->get(route('portal.propietarios.fusion.preview', [$fichaVacia, $fichaConCitas]))
        ->assertOk()
        ->assertViewHas('puedeFusionar', true)
        ->assertViewHas('resumen', fn (array $resumen): bool => $resumen['cuenta'] === VinculacionPropietarioService::FUSION_CUENTA_TRANSFERIR
            && $resumen['bloqueos'] === []);

    fusionPortalConfirmar($this, $this->administrador, $fichaVacia, $fichaConCitas)
        ->assertRedirect(route('portal.propietarios.show', $fichaVacia))
        ->assertSessionHasNoErrors();

    expect($fichaConCitas->fresh())
        ->fusionado_en_id->toBe($fichaVacia->id)
        ->user_id->toBeNull()
        ->and($fichaVacia->fresh()->user_id)->toBe($cuenta->id)
        ->and($cita->fresh()->propietario_id)->toBe($fichaVacia->id)
        ->and(VinculacionPropietario::query()->where('propietario_id', $fichaVacia->id)->activa()->sole()->metodo_verificacion)
        ->toBe(VinculacionPropietario::METODO_FUSION);
});

describe('fusión de mascotas con una cuenta sin verificar', function (): void {
    it('bloquea si la otra mascota tiene un propietario de la clínica', function (bool $conservaLaDeLaCuenta): void {
        [, $fichaPortal] = fusionPortalFichaConCuenta();
        $fichaClinica = PropietarioFactory::new()->create();
        $deLaCuenta = MascotaFactory::new()->conPropietario($fichaPortal)->conPropietario($fichaClinica, false)->create();
        $deLaClinica = MascotaFactory::new()->conPropietario($fichaClinica)->create();
        [$conservada, $duplicada] = $conservaLaDeLaCuenta ? [$deLaCuenta, $deLaClinica] : [$deLaClinica, $deLaCuenta];

        expect(app(FusionMascotaService::class)->vistaPrevia($conservada, $duplicada, $this->administrador)['bloqueos'])
            ->toBe([VinculacionPropietarioService::MENSAJE_FUSION_MASCOTA_CUENTA_SIN_VERIFICAR]);
    })->with([
        'conserva la mascota de la cuenta' => [true],
        'conserva la mascota de la clínica' => [false],
    ]);

    it('rechaza la fusión del Administrador si la otra mascota tiene registros clínicos', function (): void {
        [, $fichaPortal] = fusionPortalFichaConCuenta();
        $coPropietario = PropietarioFactory::new()->desdePortal()->create();
        $deLaCuenta = MascotaFactory::new()->conPropietario($fichaPortal)->conPropietario($coPropietario, false)->create();
        $vacunada = MascotaFactory::new()->conPropietario($coPropietario)->create();
        fusionPortalVacunar($vacunada);
        $servicio = app(FusionMascotaService::class);
        $huella = $servicio->vistaPrevia($deLaCuenta, $vacunada, $this->administrador)['huella'];

        expect(fn () => $servicio->fusionar($deLaCuenta, $vacunada, $this->administrador, $huella, '127.0.0.1', 'Pest'))
            ->toThrow(ValidationException::class, VinculacionPropietarioService::MENSAJE_FUSION_MASCOTA_CUENTA_SIN_VERIFICAR);

        expect($vacunada->fresh()->fusionado_en_id)->toBeNull()
            ->and(Vacunacion::query()->sole()->mascota_id)->toBe($vacunada->id);
    });

    it('permite fusionar si la otra mascota es del portal sin registros o la cuenta está verificada', function (string $metodo): void {
        [, $fichaConCuenta] = fusionPortalFichaVinculadaCon($metodo, delPortal: true);
        $coPropietario = PropietarioFactory::new()->desdePortal()->create();
        $deLaCuenta = MascotaFactory::new()->conPropietario($fichaConCuenta)->conPropietario($coPropietario, false)->create();
        $otra = MascotaFactory::new()->conPropietario($coPropietario)->create();

        if ($metodo === VinculacionPropietario::METODO_PRESENCIAL) {
            fusionPortalVacunar($otra);
        }

        expect(app(FusionMascotaService::class)->vistaPrevia($deLaCuenta, $otra, $this->administrador)['bloqueos'])->toBe([]);
    })->with([
        'cuenta sin verificar y mascota sin registros' => [VinculacionPropietario::METODO_ALTA_PORTAL],
        'cuenta verificada en persona y mascota vacunada' => [VinculacionPropietario::METODO_PRESENCIAL],
    ]);

    it('rechaza por HTTP la fusión de mascotas del Administrador y lo explica en la vista previa', function (): void {
        [, $fichaPortal] = fusionPortalFichaConCuenta();
        $fichaClinica = PropietarioFactory::new()->create();
        $deLaCuenta = MascotaFactory::new()->conPropietario($fichaPortal)->conPropietario($fichaClinica, false)->create();
        $deLaClinica = MascotaFactory::new()->conPropietario($fichaClinica)->create();
        fusionPortalVacunar($deLaClinica);

        $huella = $this->actingAs($this->administrador)
            ->get(route('portal.mascotas.fusion.preview', [$deLaCuenta, $deLaClinica]))
            ->assertOk()
            ->assertSee(VinculacionPropietarioService::MENSAJE_FUSION_MASCOTA_CUENTA_SIN_VERIFICAR)
            ->viewData('resumen')['huella'];

        $this->post(route('portal.mascotas.fusion.store', [$deLaCuenta, $deLaClinica]), [
            'confirmacion' => '1',
            'palabra_confirmacion' => 'FUSIONAR',
            'huella' => $huella,
        ])
            ->assertRedirect(route('portal.mascotas.fusion.preview', [$deLaCuenta, $deLaClinica]))
            ->assertSessionHasErrors(['duplicado' => VinculacionPropietarioService::MENSAJE_FUSION_MASCOTA_CUENTA_SIN_VERIFICAR]);

        expect($deLaClinica->fresh()->fusionado_en_id)->toBeNull()
            ->and(Vacunacion::query()->sole()->mascota_id)->toBe($deLaClinica->id);
    });
});
