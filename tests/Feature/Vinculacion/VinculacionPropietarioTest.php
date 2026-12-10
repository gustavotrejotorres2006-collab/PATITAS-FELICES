<?php

/**
 * Vinculación auditada de una ficha de propietario con una cuenta de cliente
 * (`portal.propietarios.vinculacion.create` y `portal.propietarios.vinculaciones.store`).
 *
 * Cubre los métodos de verificación (correo coincidente y presencial), las
 * invariantes de `VinculacionPropietarioService::vincular()`, la auditoría,
 * los permisos por rol, el límite de peticiones, la asignación masiva de
 * `propietarios.user_id` y el rechazo del inicio de sesión de las cuentas cliente.
 * La reversión y la conservación del historial clínico se prueban en
 * `ReversionVinculacionTest`.
 */

use App\Models\Auditoria;
use App\Models\Propietario;
use App\Models\Role;
use App\Models\User;
use App\Models\VinculacionPropietario;
use App\Services\AuthService;
use App\Services\VinculacionPropietarioService;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Cuenta de cliente activa con el rol «Propietario» y el correo verificado.
 *
 * @param  array<string, mixed>  $atributos
 */
function vinculacionCuentaCliente(array $atributos = []): User
{
    return UserFactory::new()->conRol('Propietario')->create($atributos);
}

/**
 * Datos de una vinculación por correo coincidente con la confirmación marcada.
 *
 * @return array{user_id: int, metodo_verificacion: string, confirmacion: string}
 */
function vinculacionDatosCorreo(User $cuenta): array
{
    return [
        'user_id' => $cuenta->id,
        'metodo_verificacion' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
        'confirmacion' => '1',
    ];
}

/**
 * Datos de una vinculación presencial con la confirmación marcada.
 *
 * @return array{user_id: int, metodo_verificacion: string, evidencia: ?string, confirmacion: string}
 */
function vinculacionDatosPresencial(User $cuenta, ?string $evidencia = 'INE terminación 1234'): array
{
    return [
        'user_id' => $cuenta->id,
        'metodo_verificacion' => VinculacionPropietario::METODO_PRESENCIAL,
        'evidencia' => $evidencia,
        'confirmacion' => '1',
    ];
}

beforeEach(function (): void {
    $this->administrador = UserFactory::new()->administrador()->create();
});

/**
 * Comprueba que la ficha sigue sin cuenta y que no se registró ninguna vinculación ni auditoría.
 */
function vinculacionAfirmarSinCambios(Propietario $propietario, ?int $userIdEsperado = null): void
{
    expect($propietario->fresh()->user_id)->toBe($userIdEsperado)
        ->and(Auditoria::query()->where('accion', 'propietario_vinculado')->exists())->toBeFalse();
}

describe('verificación por correo coincidente', function (): void {
    it('vincula cuando el correo verificado coincide sin distinguir mayúsculas y registra la bitácora y la auditoría', function (): void {
        $this->freezeSecond();
        $propietario = PropietarioFactory::new()->create(['email' => 'Ana.Lopez@Example.com']);
        $cuenta = vinculacionCuentaCliente(['email' => 'ana.lopez@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertRedirect(route('portal.propietarios.show', $propietario))
            ->assertSessionHas('success');

        $vinculacion = VinculacionPropietario::query()->sole();

        expect($propietario->fresh()->user_id)->toBe($cuenta->id)
            ->and($vinculacion->propietario_id)->toBe($propietario->id)
            ->and($vinculacion->user_id)->toBe($cuenta->id)
            ->and($vinculacion->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA)
            ->and($vinculacion->metodo_verificacion)->toBe(VinculacionPropietario::METODO_CORREO_COINCIDENTE)
            ->and($vinculacion->evidencia)->toBeNull()
            ->and($vinculacion->solicitada_por)->toBe($this->administrador->id)
            ->and($vinculacion->verificada_por)->toBe($this->administrador->id)
            ->and($vinculacion->vinculada_at->equalTo(now()))->toBeTrue()
            ->and($vinculacion->snapshot)->toHaveKeys(['mascota_ids', 'conteos']);

        $auditoria = Auditoria::query()->where('accion', 'propietario_vinculado')->sole();

        expect($auditoria->user_id)->toBe($this->administrador->id)
            ->and($auditoria->entidad)->toBe('propietario')
            ->and($auditoria->entidad_id)->toBe($propietario->id)
            ->and($auditoria->created_at->equalTo(now()))->toBeTrue()
            ->and($auditoria->datos_anteriores)->toBe(['user_id' => null])
            ->and($auditoria->datos_nuevos)->toBe([
                'user_id' => $cuenta->id,
                'vinculacion_id' => $vinculacion->id,
                'metodo' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
            ]);
    });

    it('rechaza la cuenta cuyo correo coincidente aún no está verificado', function (): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'ana@example.com']);
        $cuenta = UserFactory::new()->conRol('Propietario')->unverified()->create(['email' => 'ana@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasErrors(['metodo_verificacion' => 'La cuenta aún no ha verificado su correo electrónico.']);

        vinculacionAfirmarSinCambios($propietario);
        expect(VinculacionPropietario::query()->exists())->toBeFalse();
    });

    it('rechaza el correo coincidente cuando los correos no coinciden', function (?string $correoFicha): void {
        $propietario = PropietarioFactory::new()->create(['email' => $correoFicha]);
        $cuenta = vinculacionCuentaCliente(['email' => 'cuenta@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasErrors(['metodo_verificacion' => 'El correo de la cuenta no coincide con el de la ficha del propietario.']);

        vinculacionAfirmarSinCambios($propietario);
    })->with([
        'correos distintos' => ['otra.persona@example.com'],
        'ficha sin correo' => [null],
    ]);

    it('no vincula por coincidencia de nombre cuando el correo es distinto', function (): void {
        $propietario = PropietarioFactory::new()->create(['nombre' => 'Ana', 'apellido' => 'López', 'email' => 'ana@ficha.com']);
        $cuenta = vinculacionCuentaCliente(['name' => 'Ana López', 'email' => 'ana@cuenta.com']);

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.vinculacion.create', $propietario))
            ->assertOk()
            ->assertSee('No hay cuentas de cliente con el mismo correo verificado.')
            ->assertDontSee('ana@cuenta.com');

        $this->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasErrors('metodo_verificacion');

        vinculacionAfirmarSinCambios($propietario);
    });
});

describe('verificación presencial', function (): void {
    it('vincula una cuenta con otro correo y no copia la evidencia a la auditoría', function (string $evidencia): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'ficha@example.com']);
        $cuenta = vinculacionCuentaCliente(['email' => 'cuenta@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosPresencial($cuenta, $evidencia))
            ->assertRedirect(route('portal.propietarios.show', $propietario));

        $vinculacion = VinculacionPropietario::query()->sole();
        $auditoria = Auditoria::query()->where('accion', 'propietario_vinculado')->sole();

        expect($propietario->fresh()->user_id)->toBe($cuenta->id)
            ->and($vinculacion->metodo_verificacion)->toBe(VinculacionPropietario::METODO_PRESENCIAL)
            ->and($vinculacion->evidencia)->toBe($evidencia)
            ->and($auditoria->datos_nuevos['metodo'])->toBe(VinculacionPropietario::METODO_PRESENCIAL)
            ->and($auditoria->datos_nuevos)->not->toHaveKey('evidencia')
            ->and(json_encode($auditoria->datos_nuevos, JSON_UNESCAPED_UNICODE))->not->toContain($evidencia);
    })->with([
        'evidencia breve' => ['INE terminación 1234'],
        'evidencia de 255 caracteres' => [str_repeat('a', 255)],
    ]);

    it('exige una evidencia de hasta 255 caracteres y regresa al formulario presencial', function (?string $evidencia): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'ficha@example.com']);
        $cuenta = vinculacionCuentaCliente(['email' => 'cuenta@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosPresencial($cuenta, $evidencia))
            ->assertRedirect(route('portal.propietarios.vinculacion.create', [
                'propietario' => $propietario,
                'correo_cuenta' => 'cuenta@example.com',
            ]))
            ->assertSessionHasErrors('evidencia');

        vinculacionAfirmarSinCambios($propietario);
    })->with([
        'sin evidencia' => [null],
        'solo espacios' => ['   '],
        'evidencia de 256 caracteres' => [str_repeat('a', 256)],
        'evidencia con un número de documento completo' => ['INE 12345678'],
    ]);

    it('rechaza la verificación presencial de una cuenta sin correo verificado y no la encuentra en la búsqueda', function (): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'ficha@example.com']);
        $cuenta = UserFactory::new()->conRol('Propietario')->unverified()->create(['email' => 'cuenta@example.com']);

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.vinculacion.create', ['propietario' => $propietario, 'correo_cuenta' => 'cuenta@example.com']))
            ->assertOk()
            ->assertSee('No hay una cuenta de cliente activa con ese correo.')
            ->assertDontSee('Cuenta encontrada');

        $this->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosPresencial($cuenta))
            ->assertSessionHasErrors(['user_id' => 'La cuenta debe tener el correo verificado para poder vincularla.']);

        vinculacionAfirmarSinCambios($propietario);
    });

    it('regresa al formulario presencial cuando falla una invariante del servicio', function (): void {
        $cuentaPrevia = vinculacionCuentaCliente();
        $propietario = PropietarioFactory::new()->create();
        $propietario->forceFill(['user_id' => $cuentaPrevia->id])->save();
        $cuenta = vinculacionCuentaCliente(['email' => 'cuenta@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosPresencial($cuenta))
            ->assertRedirect(route('portal.propietarios.vinculacion.create', [
                'propietario' => $propietario,
                'correo_cuenta' => 'cuenta@example.com',
            ]))
            ->assertSessionHasErrors('propietario');

        vinculacionAfirmarSinCambios($propietario, $cuentaPrevia->id);
    });

    it('regresa a la página anterior cuando falla la vinculación por correo', function (): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'ficha@example.com']);
        $cuenta = vinculacionCuentaCliente(['email' => 'cuenta@example.com']);
        $pantalla = route('portal.propietarios.vinculacion.create', $propietario);

        $this->actingAs($this->administrador)
            ->from($pantalla)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertRedirect($pantalla);
    });

    it('muestra la cuenta encontrada por correo sin distinguir mayúsculas', function (): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'ficha@example.com']);
        $cuenta = vinculacionCuentaCliente(['name' => 'Titular Presencial', 'email' => 'cuenta@example.com']);

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.vinculacion.create', ['propietario' => $propietario, 'correo_cuenta' => 'CUENTA@example.com']))
            ->assertOk()
            ->assertSee('Cuenta encontrada')
            ->assertSee('Titular Presencial')
            ->assertSee('Vincular tras verificación presencial')
            ->assertSee('name="user_id" value="'.$cuenta->id.'"', false);
    });

    it('informa cuando ninguna cuenta de cliente tiene el correo buscado', function (): void {
        $propietario = PropietarioFactory::new()->create();

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.vinculacion.create', ['propietario' => $propietario, 'correo_cuenta' => 'nadie@example.com']))
            ->assertOk()
            ->assertSee('No hay una cuenta de cliente activa con ese correo.')
            ->assertDontSee('Cuenta encontrada');
    });
});

describe('cuentas y fichas', function (): void {
    it('vincula una ficha duplicada por recepción a la misma cuenta y conserva ambas fichas', function (): void {
        $cuenta = vinculacionCuentaCliente(['email' => 'cliente@example.com']);
        $fichaPrevia = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);
        $fichaDuplicada = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $fichaPrevia), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasNoErrors();
        $this->post(route('portal.propietarios.vinculaciones.store', $fichaDuplicada), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasNoErrors();

        expect($cuenta->propietarios()->orderBy('id')->pluck('id')->all())->toBe([$fichaPrevia->id, $fichaDuplicada->id])
            ->and(VinculacionPropietario::query()->activa()->where('user_id', $cuenta->id)->count())->toBe(2);
        $this->assertNotSoftDeleted($fichaPrevia);
        $this->assertNotSoftDeleted($fichaDuplicada);
    });

    it('conserva todas las mascotas en la ficha, las expone por la cuenta y las fotografía en el snapshot', function (): void {
        $propietario = PropietarioFactory::new()->conMascotas(3)->create(['email' => 'cliente@example.com']);
        MascotaFactory::new()->conVinculoInactivo($propietario)->create();
        $cuenta = vinculacionCuentaCliente(['email' => 'cliente@example.com']);
        $mascotasActivas = $propietario->mascotas()->wherePivot('estado', 'activo')->orderBy('mascotas.id')->pluck('mascotas.id')->all();
        $pivoteAntes = $propietario->mascotas()->orderBy('mascotas.id')->get()->map(fn ($mascota): array => $mascota->pivot->toArray())->all();

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasNoErrors();

        $pivoteDespues = $propietario->mascotas()->orderBy('mascotas.id')->get()->map(fn ($mascota): array => $mascota->pivot->toArray())->all();
        $snapshot = VinculacionPropietario::query()->sole()->snapshot;

        expect($pivoteDespues)->toBe($pivoteAntes)
            ->and($cuenta->fresh()->propietarios->flatMap->mascotas->pluck('id')->sort()->values()->all())
            ->toBe(collect($pivoteAntes)->pluck('mascota_id')->sort()->values()->all())
            ->and($snapshot['mascota_ids'])->toBe($mascotasActivas)
            ->and($snapshot['conteos']['mascotas'])->toBe(3);
    });

    it('solo modifica la ficha indicada y no transfiere mascotas entre propietarios', function (): void {
        $otraFicha = PropietarioFactory::new()->conMascotas(1)->create(['email' => 'cliente@example.com']);
        $propietario = PropietarioFactory::new()->conMascotas(1)->create(['email' => 'cliente@example.com']);
        $cuenta = vinculacionCuentaCliente(['email' => 'cliente@example.com']);
        $mascotasOtraFicha = $otraFicha->mascotas()->pluck('mascotas.id')->all();
        $mascotasFicha = $propietario->mascotas()->pluck('mascotas.id')->all();

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasNoErrors();

        expect($otraFicha->fresh()->user_id)->toBeNull()
            ->and($otraFicha->mascotas()->pluck('mascotas.id')->all())->toBe($mascotasOtraFicha)
            ->and($propietario->mascotas()->pluck('mascotas.id')->all())->toBe($mascotasFicha);
    });

    it('rechaza las cuentas que no son de cliente utilizables y no las ofrece como candidatas', function (Closure $crearCuenta): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'cuenta@example.com']);
        $cuenta = $crearCuenta();

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.vinculacion.create', ['propietario' => $propietario, 'correo_cuenta' => 'cuenta@example.com']))
            ->assertOk()
            ->assertSee('No hay cuentas de cliente con el mismo correo verificado.')
            ->assertSee('No hay una cuenta de cliente activa con ese correo.');

        $this->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasErrors(['user_id' => 'La cuenta debe estar activa y tener el rol de cliente «Propietario».']);

        vinculacionAfirmarSinCambios($propietario);
    })->with([
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create(['email' => 'cuenta@example.com'])],
        'Recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create(['email' => 'cuenta@example.com'])],
        'Veterinario' => [fn (): User => UserFactory::new()->veterinario()->create(['email' => 'cuenta@example.com'])],
        'cuenta inactiva' => [fn (): User => UserFactory::new()->conRol('Propietario')->inactivo()->create(['email' => 'cuenta@example.com'])],
        'rol Propietario inactivo' => [fn (): User => UserFactory::new()->create([
            'email' => 'cuenta@example.com',
            'role_id' => Role::query()->updateOrCreate(['nombre' => 'Propietario'], ['activo' => false])->id,
        ])],
    ]);

    it('rechaza vincular una ficha inactiva', function (): void {
        $propietario = PropietarioFactory::new()->inactivo()->create(['email' => 'cliente@example.com']);
        $cuenta = vinculacionCuentaCliente(['email' => 'cliente@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasErrors(['propietario' => 'Solo se pueden vincular propietarios activos.']);

        vinculacionAfirmarSinCambios($propietario);
    });

    it('rechaza vincular una ficha que ya tiene cuenta', function (): void {
        $cuentaActual = vinculacionCuentaCliente();
        $propietario = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);
        $propietario->forceFill(['user_id' => $cuentaActual->id])->save();
        $cuenta = vinculacionCuentaCliente(['email' => 'cliente@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasErrors(['propietario' => 'La ficha ya está vinculada a una cuenta. Deshaz la vinculación actual antes de crear otra.']);

        vinculacionAfirmarSinCambios($propietario, $cuentaActual->id);
        expect(VinculacionPropietario::query()->exists())->toBeFalse();
    });

    it('rechaza una segunda vinculación mientras hay otra abierta', function (string $estado): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);
        VinculacionPropietarioFactory::new()->create(['propietario_id' => $propietario->id, 'estado' => $estado]);
        $cuenta = vinculacionCuentaCliente(['email' => 'cliente@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasErrors(['propietario' => 'La ficha ya tiene una vinculación activa o pendiente.']);

        vinculacionAfirmarSinCambios($propietario);
        expect(VinculacionPropietario::query()->count())->toBe(1);
    })->with([
        VinculacionPropietario::ESTADO_ACTIVA,
        VinculacionPropietario::ESTADO_PENDIENTE,
    ]);

    it('lista como candidatas solo las cuentas cliente con el correo verificado de la ficha', function (): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);
        $candidata = vinculacionCuentaCliente(['name' => 'Cuenta Minúsculas', 'email' => 'cliente@example.com']);
        $candidataMayusculas = vinculacionCuentaCliente(['name' => 'Cuenta Mayúsculas', 'email' => 'CLIENTE@example.com']);
        UserFactory::new()->conRol('Propietario')->unverified()->create(['name' => 'Cuenta Sin Verificar', 'email' => 'Cliente@Example.com']);

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.vinculacion.create', $propietario))
            ->assertOk()
            ->assertSee('Cuenta Minúsculas')
            ->assertSee('Cuenta Mayúsculas')
            ->assertDontSee('Cuenta Sin Verificar')
            ->assertSee('name="user_id" value="'.$candidata->id.'"', false)
            ->assertSee('name="user_id" value="'.$candidataMayusculas->id.'"', false)
            ->assertDontSee(route('portal.vinculaciones.revertir', 1));
    });
});

describe('fichas fusionadas', function (): void {
    it('rechaza vincular una ficha fusionada aunque conserve el estado activo', function (): void {
        $conservada = PropietarioFactory::new()->create();
        $fusionada = PropietarioFactory::new()->create([
            'email' => 'fusionada@example.com',
            'fusionado_en_id' => $conservada->id,
            'fusionado_at' => now(),
        ]);
        $cuenta = vinculacionCuentaCliente(['email' => 'fusionada@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $fusionada), vinculacionDatosCorreo($cuenta))
            ->assertSessionHasErrors(['propietario' => 'La ficha se fusionó en otra; no se puede vincular.']);

        expect(fn () => app(VinculacionPropietarioService::class)->vincular(
            $fusionada,
            $cuenta,
            VinculacionPropietario::METODO_PRESENCIAL,
            'INE terminación 1234',
            $this->administrador,
            null,
            null,
        ))->toThrow(ValidationException::class, 'La ficha se fusionó en otra; no se puede vincular.');

        vinculacionAfirmarSinCambios($fusionada);
        expect(VinculacionPropietario::query()->exists())->toBeFalse();
    });
});

describe('validación de la petición', function (): void {
    it('rechaza datos incompletos o inválidos', function (Closure $datos, string $campo): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);
        $cuenta = vinculacionCuentaCliente(['email' => 'cliente@example.com']);

        $this->actingAs($this->administrador)
            ->post(route('portal.propietarios.vinculaciones.store', $propietario), $datos($cuenta))
            ->assertSessionHasErrors($campo);

        vinculacionAfirmarSinCambios($propietario);
    })->with([
        'sin confirmación' => [fn (User $cuenta): array => [...vinculacionDatosCorreo($cuenta), 'confirmacion' => null], 'confirmacion'],
        'sin cuenta' => [fn (User $cuenta): array => [...vinculacionDatosCorreo($cuenta), 'user_id' => null], 'user_id'],
        'cuenta inexistente' => [fn (User $cuenta): array => [...vinculacionDatosCorreo($cuenta), 'user_id' => $cuenta->id + 1000], 'user_id'],
        'método inválido' => [fn (User $cuenta): array => [...vinculacionDatosCorreo($cuenta), 'metodo_verificacion' => 'nombre'], 'metodo_verificacion'],
    ]);
});

describe('permisos', function (): void {
    dataset('rutas de vinculación', [
        'pantalla de vinculación' => [fn (Propietario $propietario, VinculacionPropietario $vinculacion): array => ['get', route('portal.propietarios.vinculacion.create', $propietario)]],
        'vincular' => [fn (Propietario $propietario, VinculacionPropietario $vinculacion): array => ['post', route('portal.propietarios.vinculaciones.store', $propietario)]],
        'revertir' => [fn (Propietario $propietario, VinculacionPropietario $vinculacion): array => ['post', route('portal.vinculaciones.revertir', $vinculacion)]],
    ]);

    it('prohíbe las rutas de vinculación al personal no administrador', function (string $rol, Closure $ruta): void {
        $propietario = PropietarioFactory::new()->create();
        $vinculacion = VinculacionPropietarioFactory::new()->activa()->create();
        [$metodo, $url] = $ruta($propietario, $vinculacion);

        $this->actingAs(UserFactory::new()->conRol($rol)->create())
            ->{$metodo}($url, ['motivo_reversion' => 'Prueba', 'confirmacion' => '1'])
            ->assertForbidden();

        expect(VinculacionPropietario::query()->sole()->estado)->toBe(VinculacionPropietario::ESTADO_ACTIVA);
    })->with(['Recepcionista', 'Veterinario'])->with('rutas de vinculación');

    it('redirige al invitado al inicio de sesión', function (Closure $ruta): void {
        [$metodo, $url] = $ruta(PropietarioFactory::new()->create(), VinculacionPropietarioFactory::new()->activa()->create());

        $this->{$metodo}($url)->assertRedirect(route('login'));
    })->with('rutas de vinculación');

    it('muestra la sección «Cuenta de cliente» de la ficha solo al Administrador', function (): void {
        $propietario = PropietarioFactory::new()->create();
        $pantalla = route('portal.propietarios.vinculacion.create', $propietario);

        $this->actingAs($this->administrador)
            ->get(route('portal.propietarios.show', $propietario))
            ->assertOk()
            ->assertSee('Cuenta de cliente')
            ->assertSee('Sin cuenta vinculada')
            ->assertSee($pantalla);

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.propietarios.show', $propietario))
            ->assertOk()
            ->assertDontSee('Cuenta de cliente')
            ->assertDontSee($pantalla);
    });

    it('impide en el servicio que un actor no administrador vincule', function (): void {
        $propietario = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);
        $cuenta = vinculacionCuentaCliente(['email' => 'cliente@example.com']);

        expect(fn () => app(VinculacionPropietarioService::class)->vincular(
            $propietario,
            $cuenta,
            VinculacionPropietario::METODO_CORREO_COINCIDENTE,
            null,
            UserFactory::new()->recepcionista()->create(),
            null,
            null,
        ))->toThrow(ValidationException::class, 'Solo un Administrador puede vincular o desvincular cuentas de propietario.');

        vinculacionAfirmarSinCambios($propietario);
        expect(VinculacionPropietario::query()->exists())->toBeFalse();
    });

    it('limita a diez por minuto las peticiones de vinculación', function (): void {
        $propietario = PropietarioFactory::new()->create();
        $url = route('portal.propietarios.vinculaciones.store', $propietario);
        $this->actingAs($this->administrador);

        foreach (range(1, 10) as $intento) {
            $this->post($url)->assertRedirect();
        }

        $this->post($url)->assertTooManyRequests();
    });
});

describe('asignación masiva de la cuenta', function (): void {
    it('no asigna user_id al crear un propietario con asignación masiva', function (): void {
        $cuenta = vinculacionCuentaCliente();

        $propietario = Propietario::query()->create([
            'codigo' => 'P-MASIVA',
            'nombre' => 'Ficha',
            'telefono' => '5512345678',
            'estado' => 'activo',
            'user_id' => $cuenta->id,
        ]);

        expect($propietario->fresh()->user_id)->toBeNull();
    });

    it('ignora user_id al actualizar un propietario desde el portal', function (): void {
        $propietario = PropietarioFactory::new()->create();
        $cuenta = vinculacionCuentaCliente();

        $this->actingAs($this->administrador)
            ->patch(route('portal.propietarios.update', $propietario), [
                'nombre' => 'Nombre Actualizado',
                'telefono' => '5512345678',
                'user_id' => $cuenta->id,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.propietarios.show', $propietario));

        $propietario->refresh();

        expect($propietario->nombre)->toBe('Nombre Actualizado')
            ->and($propietario->user_id)->toBeNull();
    });
});

describe('inicio de sesión de cuentas cliente', function (): void {
    it('informa que la cuenta de cliente no tiene acceso tras validar la contraseña', function (): void {
        $cuenta = vinculacionCuentaCliente();

        $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => AuthService::MENSAJE_CUENTA_CLIENTE]);

        expect(AuthService::MENSAJE_CUENTA_CLIENTE)->toBe('Las cuentas de cliente inician sesión con «Continuar con Google».');
        $this->assertGuest();
    });

    it('devuelve el mensaje genérico sin revelar que es una cuenta de cliente', function (Closure $crearCuenta, string $contrasena): void {
        $cuenta = $crearCuenta();

        $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => $contrasena])
            ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.']);

        $this->assertGuest();
    })->with([
        'contraseña incorrecta' => [fn (): User => vinculacionCuentaCliente(), 'incorrecta'],
        'rol Propietario inactivo' => [fn (): User => UserFactory::new()->create([
            'role_id' => Role::query()->updateOrCreate(['nombre' => 'Propietario'], ['activo' => false])->id,
        ]), 'password'],
    ]);
});
