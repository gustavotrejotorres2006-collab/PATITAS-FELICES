<?php

/**
 * Gestión de las cuentas del personal desde el portal (solo Administrador; el
 * acceso por rol lo cubre `Autorizacion/MatrizRolesTest`).
 *
 * - Alta de Recepcionista y Administrador con contraseña con hash que permite
 *   iniciar sesión; validación de contraseña, correo y rol.
 * - Solo el Superadministrador crea y gestiona cuentas de Administrador, y
 *   nadie más gestiona la suya; hereda además el acceso del Administrador.
 * - Las cuentas de Propietario no se editan ni cambian de estado (404).
 * - El actor no puede cambiar su propio rol ni desactivarse, y nunca se deja
 *   el portal sin Administrador activo.
 * - Desactivar o cambiar la contraseña invalida las sesiones guardadas.
 * - Una cuenta vinculada a un profesional solo admite contraseña y estado.
 * - El actor debe seguir siendo Administrador activo al escribir (403).
 * - `AuthenticateSession` cierra las sesiones tras cambiar la contraseña con
 *   cualquier driver, salvo la sesión actual de quien cambia la suya.
 * - Correo normalizado al iniciar sesión y `role_id`/`estado` no asignables en masa.
 * - Auditoría sin contraseñas, listado sin cargas diferidas y menú lateral.
 */

use App\Models\Auditoria;
use App\Models\Role;
use App\Models\User;
use App\Services\UserService;
use Database\Factories\ProfesionalFactory;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Administrador autenticado para las peticiones de la prueba.
 */
function usuarioGestionAdministrador(): User
{
    return UserFactory::new()->administrador()->create();
}

/**
 * Superadministrador (cuenta principal) autenticado para las peticiones de la prueba.
 */
function usuarioGestionSuperadministrador(): User
{
    return UserFactory::new()->superadministrador()->create();
}

/**
 * Datos válidos del formulario de alta de una cuenta del personal.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function usuarioGestionDatos(array $cambios = []): array
{
    return array_merge([
        'name' => 'Ana Torres',
        'email' => 'ana.torres@clinica.test',
        'rol' => 'Recepcionista',
        'password' => 'contraseña-segura-1',
        'password_confirmation' => 'contraseña-segura-1',
    ], $cambios);
}

/**
 * Inserta una sesión guardada en la tabla `sessions` para la cuenta indicada.
 */
function usuarioGestionSesionGuardada(?User $usuario, string $id): void
{
    DB::table(config('session.table'))->insert([
        'id' => $id,
        'user_id' => $usuario?->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->getTimestamp(),
    ]);
}

/**
 * Hace una petición GET como lo haría el navegador en una petición nueva,
 * recuperando la sesión solo con la cookie (véase `MatrizRolesTest`).
 */
function usuarioGestionGetConSesion(TestCase $prueba, string $idSesion, string $url): TestResponse
{
    return usuarioGestionPeticionConSesion($prueba, 'get', $idSesion, $url);
}

/**
 * Envía una petición como si fuera un proceso nuevo: descarta el usuario del
 * guard y los atributos de la sesión en memoria, de modo que la sesión se
 * recupera solo con la cookie indicada.
 *
 * @param  array<string, mixed>  $datos
 */
function usuarioGestionPeticionConSesion(TestCase $prueba, string $metodo, string $idSesion, string $url, array $datos = []): TestResponse
{
    app('auth')->forgetGuards();
    app('session.store')->flush();

    return $prueba->withCookie(config('session.cookie'), $idSesion)->{$metodo}($url, $datos);
}

/**
 * Inicia sesión con `POST /login` desde una sesión nueva (sin cookie) y
 * devuelve el id de la sesión resultante.
 */
function usuarioGestionIniciarSesion(TestCase $prueba, User $usuario): string
{
    app('auth')->forgetGuards();
    app('session.store')->flush();

    $prueba->withCookie(config('session.cookie'), Str::random(40))
        ->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    return session()->getId();
}

describe('alta', function (): void {
    it('registra una cuenta activa que puede iniciar sesión con su contraseña', function (string $rol, string $inicio): void {
        $administrador = usuarioGestionSuperadministrador();

        $this->actingAs($administrador)
            ->post(route('portal.usuarios.store'), usuarioGestionDatos([
                'rol' => $rol,
                'email' => '  Ana.Torres@Clinica.TEST ',
            ]))
            ->assertRedirect(route('portal.usuarios.index'))
            ->assertSessionHasNoErrors();

        $usuario = User::query()->with('role')->where('email', 'ana.torres@clinica.test')->sole();

        expect($usuario->role->nombre)->toBe($rol)
            ->and($usuario->estado)->toBe('activo')
            ->and($usuario->password)->not->toBe('contraseña-segura-1')
            ->and(Hash::check('contraseña-segura-1', $usuario->password))->toBeTrue();

        $this->post(route('logout'));
        app('auth')->forgetGuards();

        $this->post(route('login.store'), ['email' => 'ana.torres@clinica.test', 'password' => 'contraseña-segura-1'])
            ->assertRedirect(route($inicio))
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($usuario);
    })->with([
        'Recepcionista' => ['Recepcionista', 'portal.citas.index'],
        'Administrador' => ['Administrador', 'portal.dashboard'],
    ]);

    it('audita el alta con los nombres de los campos y el rol, sin la contraseña', function (): void {
        $administrador = usuarioGestionAdministrador();

        $this->actingAs($administrador)
            ->post(route('portal.usuarios.store'), usuarioGestionDatos())
            ->assertSessionHasNoErrors();

        $usuario = User::query()->where('email', 'ana.torres@clinica.test')->sole();
        $auditoria = Auditoria::query()->where('accion', 'usuario_registrado')->sole();

        expect($auditoria->entidad)->toBe('usuario')
            ->and($auditoria->entidad_id)->toBe($usuario->id)
            ->and($auditoria->user_id)->toBe($administrador->id)
            ->and($auditoria->datos_nuevos)->toBe([
                'codigo' => null,
                'campos' => ['name', 'email', 'rol'],
                'rol' => 'Recepcionista',
            ])
            ->and(json_encode($auditoria->getAttributes()))->not->toContain('contraseña-segura-1')
            ->not->toContain($usuario->password);
    });

    it('rechaza una contraseña corta o sin confirmar', function (array $cambios, string $mensaje): void {
        $this->actingAs(usuarioGestionAdministrador())
            ->post(route('portal.usuarios.store'), usuarioGestionDatos($cambios))
            ->assertSessionHasErrors(['password' => $mensaje]);

        $this->assertDatabaseMissing('users', ['email' => 'ana.torres@clinica.test']);
    })->with([
        'de 11 caracteres' => [['password' => 'corta-12345', 'password_confirmation' => 'corta-12345'], 'La contraseña debe tener al menos 12 caracteres.'],
        'sin confirmar' => [['password_confirmation' => 'otra-contraseña-1'], 'Las contraseñas no coinciden.'],
        'vacía' => [['password' => '', 'password_confirmation' => ''], 'La contraseña es obligatoria.'],
        'de 73 caracteres' => [['password' => str_repeat('a', 73), 'password_confirmation' => str_repeat('a', 73)], 'La contraseña admite como máximo 72 caracteres.'],
    ]);

    it('acepta una contraseña de 72 caracteres', function (): void {
        $password = str_repeat('a', 72);

        $this->actingAs(usuarioGestionAdministrador())
            ->post(route('portal.usuarios.store'), usuarioGestionDatos(['password' => $password, 'password_confirmation' => $password]))
            ->assertSessionHasNoErrors();

        expect(Hash::check($password, User::query()->where('email', 'ana.torres@clinica.test')->sole()->password))->toBeTrue();
    });

    it('rechaza un correo ya registrado aunque difiera en mayúsculas', function (string $existente, string $enviado): void {
        UserFactory::new()->recepcionista()->create(['email' => $existente]);

        $this->actingAs(usuarioGestionAdministrador())
            ->post(route('portal.usuarios.store'), usuarioGestionDatos(['email' => $enviado]))
            ->assertSessionHasErrors(['email' => 'Ya existe una cuenta con ese correo electrónico.']);

        expect(User::query()->whereRaw('LOWER(email) = ?', [strtolower($existente)])->count())->toBe(1);
    })->with([
        'enviado en mayúsculas' => ['luis@clinica.test', 'LUIS@Clinica.test'],
        'guardado en mayúsculas' => ['Luis@Clinica.TEST', 'luis@clinica.test'],
    ]);

    it('rechaza los roles que no se asignan desde aquí', function (string $rol): void {
        Role::query()->updateOrCreate(['nombre' => $rol], ['activo' => true]);

        $this->actingAs(usuarioGestionAdministrador())
            ->post(route('portal.usuarios.store'), usuarioGestionDatos(['rol' => $rol]))
            ->assertSessionHasErrors(['rol' => 'El rol seleccionado no se puede asignar desde aquí.']);

        $this->assertDatabaseMissing('users', ['email' => 'ana.torres@clinica.test']);
    })->with(['Propietario', 'Veterinario']);

    it('ignora role_id y estado enviados en el formulario', function (): void {
        $propietario = Role::query()->updateOrCreate(['nombre' => 'Propietario'], ['activo' => true]);

        $this->actingAs(usuarioGestionAdministrador())
            ->post(route('portal.usuarios.store'), usuarioGestionDatos([
                'role_id' => $propietario->id,
                'estado' => 'inactivo',
            ]))
            ->assertSessionHasNoErrors();

        $usuario = User::query()->with('role')->where('email', 'ana.torres@clinica.test')->sole();

        expect($usuario->role->nombre)->toBe('Recepcionista')
            ->and($usuario->estado)->toBe('activo');
    });

    it('rechaza el alta con un rol desactivado', function (): void {
        Role::query()->create(['nombre' => 'Recepcionista', 'activo' => false]);

        $this->actingAs(usuarioGestionAdministrador())
            ->post(route('portal.usuarios.store'), usuarioGestionDatos())
            ->assertSessionHasErrors(['rol' => 'El rol Recepcionista está desactivado; actívalo antes de asignarlo.']);

        $this->assertDatabaseMissing('users', ['email' => 'ana.torres@clinica.test']);
    });
});

describe('edición', function (): void {
    it('actualiza nombre, correo y rol, y audita solo los nombres de los campos', function (): void {
        $administrador = usuarioGestionSuperadministrador();
        $usuario = UserFactory::new()->recepcionista()->create();

        $this->actingAs($administrador)
            ->put(route('portal.usuarios.update', $usuario), [
                'name' => 'Rosa Pérez',
                'email' => 'ROSA@clinica.test',
                'rol' => 'Administrador',
            ])
            ->assertRedirect(route('portal.usuarios.index'))
            ->assertSessionHasNoErrors();

        $usuario->refresh()->load('role');

        expect($usuario->name)->toBe('Rosa Pérez')
            ->and($usuario->email)->toBe('rosa@clinica.test')
            ->and($usuario->role->nombre)->toBe('Administrador')
            ->and(Auditoria::query()->where('accion', 'usuario_actualizado')->sole()->datos_nuevos['campos'])
            ->toEqualCanonicalizing(['name', 'email', 'role_id', 'remember_token']);
    });

    it('cambia la contraseña, invalida sus sesiones y audita el campo sin su valor', function (): void {
        config(['session.driver' => 'database']);
        $administrador = usuarioGestionAdministrador();
        $usuario = UserFactory::new()->recepcionista()->create();
        $tokenAnterior = $usuario->remember_token;
        usuarioGestionSesionGuardada($usuario, 'sesion-usuario-1');
        usuarioGestionSesionGuardada($usuario, 'sesion-usuario-2');
        usuarioGestionSesionGuardada($administrador, 'sesion-administrador');

        $this->actingAs($administrador)
            ->put(route('portal.usuarios.update', $usuario), [
                'name' => $usuario->name,
                'email' => $usuario->email,
                'rol' => 'Recepcionista',
                'password' => 'nueva-contraseña-1',
                'password_confirmation' => 'nueva-contraseña-1',
                'password_actual' => 'password',
            ])
            ->assertSessionHasNoErrors();

        $usuario->refresh();
        $auditoria = Auditoria::query()->where('accion', 'usuario_actualizado')->sole();

        expect(Hash::check('nueva-contraseña-1', $usuario->password))->toBeTrue()
            ->and($usuario->remember_token)->not->toBe($tokenAnterior)
            ->and(DB::table('sessions')->where('user_id', $usuario->id)->count())->toBe(0)
            ->and(DB::table('sessions')->where('id', 'sesion-administrador')->exists())->toBeTrue()
            ->and($auditoria->datos_nuevos['campos'])->toEqualCanonicalizing(['password', 'remember_token'])
            ->and(json_encode($auditoria->getAttributes()))->not->toContain('nueva-contraseña-1')
            ->not->toContain($usuario->password);
    });

    it('conserva la contraseña y las sesiones si la contraseña se deja en blanco', function (): void {
        config(['session.driver' => 'database']);
        $usuario = UserFactory::new()->recepcionista()->create();
        $hashAnterior = $usuario->password;
        usuarioGestionSesionGuardada($usuario, 'sesion-usuario');

        $this->actingAs(usuarioGestionAdministrador())
            ->put(route('portal.usuarios.update', $usuario), [
                'name' => 'Nombre nuevo',
                'email' => $usuario->email,
                'rol' => 'Recepcionista',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertSessionHasNoErrors();

        expect($usuario->refresh()->password)->toBe($hashAnterior)
            ->and(DB::table('sessions')->where('id', 'sesion-usuario')->exists())->toBeTrue();
    });

    it('responde 404 al editar o cambiar el estado de una cuenta de Propietario', function (string $metodo, string $ruta, array $datos): void {
        $propietario = UserFactory::new()->conRol('Propietario')->create();

        $this->actingAs(usuarioGestionAdministrador())
            ->{$metodo}(route($ruta, $propietario), $datos)
            ->assertNotFound();

        expect($propietario->refresh()->estado)->toBe('activo');
    })->with([
        'edit' => ['get', 'portal.usuarios.edit', []],
        'update' => ['put', 'portal.usuarios.update', ['name' => 'Otro', 'email' => 'otro@clinica.test', 'rol' => 'Administrador']],
        'estado' => ['patch', 'portal.usuarios.estado', ['estado' => 'inactivo']],
    ]);

    it('impide al Administrador cambiar su propio rol', function (): void {
        $administrador = usuarioGestionAdministrador();
        usuarioGestionAdministrador();

        $this->actingAs($administrador)
            ->put(route('portal.usuarios.update', $administrador), [
                'name' => $administrador->name,
                'email' => $administrador->email,
                'rol' => 'Recepcionista',
            ])
            ->assertSessionHasErrors(['rol' => UserService::MENSAJE_ROL_PROPIO]);

        expect($administrador->refresh()->load('role')->role->nombre)->toBe('Administrador');
    });

    it('permite al Administrador editar su nombre conservando su rol', function (): void {
        $administrador = usuarioGestionAdministrador();

        $this->actingAs($administrador)
            ->get(route('portal.usuarios.edit', $administrador))
            ->assertOk()
            ->assertSee('No puedes cambiar el rol de tu propia cuenta.');

        $this->actingAs($administrador)
            ->put(route('portal.usuarios.update', $administrador), [
                'name' => 'Nombre corregido',
                'email' => $administrador->email,
                'rol' => 'Administrador',
            ])
            ->assertSessionHasNoErrors();

        expect($administrador->refresh()->name)->toBe('Nombre corregido');
    });
});

describe('estado', function (): void {
    it('impide al Administrador desactivar su propia cuenta', function (): void {
        $administrador = usuarioGestionAdministrador();
        usuarioGestionAdministrador();

        $this->actingAs($administrador)
            ->from(route('portal.usuarios.index'))
            ->patch(route('portal.usuarios.estado', $administrador), ['estado' => 'inactivo'])
            ->assertRedirect(route('portal.usuarios.index'))
            ->assertSessionHasErrors(['estado' => UserService::MENSAJE_DESACTIVACION_PROPIA]);

        expect($administrador->refresh()->estado)->toBe('activo');
    });

    it('rechaza un estado no admitido', function (): void {
        $usuario = UserFactory::new()->recepcionista()->create();

        $this->actingAs(usuarioGestionAdministrador())
            ->patch(route('portal.usuarios.estado', $usuario), ['estado' => 'suspendido'])
            ->assertSessionHasErrors(['estado' => 'El estado de la cuenta debe ser activo o inactivo.']);
    });

    it('desactiva a otro Administrador cuando queda otro activo y lo reactiva', function (): void {
        $administrador = usuarioGestionSuperadministrador();
        $otro = usuarioGestionAdministrador();

        $this->actingAs($administrador)
            ->patch(route('portal.usuarios.estado', $otro), ['estado' => 'inactivo'])
            ->assertSessionHasNoErrors();

        expect($otro->refresh()->estado)->toBe('inactivo');

        $this->actingAs($administrador)
            ->patch(route('portal.usuarios.estado', $otro), ['estado' => 'activo'])
            ->assertSessionHasNoErrors();

        expect($otro->refresh()->estado)->toBe('activo')
            ->and(Auditoria::query()->orderBy('id')->pluck('accion')->all())->toBe(['usuario_desactivado', 'usuario_activado'])
            ->and(Auditoria::query()->where('accion', 'usuario_desactivado')->sole()->only(['datos_anteriores', 'datos_nuevos']))
            ->toBe(['datos_anteriores' => ['estado' => 'activo'], 'datos_nuevos' => ['estado' => 'inactivo']]);
    });

    it('no deja el portal sin ningún Administrador activo', function (string $metodo, string $ruta, array $datos, string $campo): void {
        $unico = usuarioGestionAdministrador();

        $this->actingAs($unico)
            ->{$metodo}(route($ruta, $unico), $datos)
            ->assertSessionHasErrors([$campo => UserService::MENSAJE_ULTIMO_ADMINISTRADOR]);

        $unico->refresh()->load('role');

        expect($unico->estado)->toBe('activo')
            ->and($unico->role->nombre)->toBe('Administrador');
    })->with([
        'al desactivarse' => ['patch', 'portal.usuarios.estado', ['estado' => 'inactivo'], 'estado'],
        'al degradarse' => ['put', 'portal.usuarios.update', ['name' => 'Único', 'email' => 'unico@clinica.test', 'rol' => 'Recepcionista'], 'rol'],
    ]);

    it('degrada a otro Administrador cuando queda otro activo', function (): void {
        $administrador = usuarioGestionSuperadministrador();
        $otro = usuarioGestionAdministrador();

        $this->actingAs($administrador)
            ->put(route('portal.usuarios.update', $otro), [
                'name' => $otro->name,
                'email' => $otro->email,
                'rol' => 'Recepcionista',
            ])
            ->assertSessionHasNoErrors();

        expect($otro->refresh()->load('role')->role->nombre)->toBe('Recepcionista');
    });

    it('no cuenta como Administrador activo a uno cuyo rol está desactivado', function (): void {
        $unico = usuarioGestionAdministrador();
        $otro = UserFactory::new()->conRol('administrador')->create();
        Role::query()->whereKey($otro->role_id)->update(['activo' => false]);

        expect($otro->role_id)->not->toBe($unico->role_id);

        $this->actingAs($unico)
            ->patch(route('portal.usuarios.estado', $unico), ['estado' => 'inactivo'])
            ->assertSessionHasErrors(['estado' => UserService::MENSAJE_ULTIMO_ADMINISTRADOR]);
    });

    it('cierra las sesiones guardadas del usuario desactivado y le impide iniciar sesión', function (): void {
        config(['session.driver' => 'database']);
        $administrador = usuarioGestionAdministrador();
        $usuario = UserFactory::new()->recepcionista()->create();
        $tokenAnterior = $usuario->remember_token;

        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $idSesion = session()->getId();
        usuarioGestionSesionGuardada($usuario, 'sesion-otro-dispositivo');
        usuarioGestionSesionGuardada($administrador, 'sesion-administrador');

        expect(DB::table('sessions')->where('user_id', $usuario->id)->count())->toBe(2);

        app('auth')->forgetGuards();
        app('session.store')->flush();

        $this->actingAs($administrador)
            ->patch(route('portal.usuarios.estado', $usuario), ['estado' => 'inactivo'])
            ->assertSessionHasNoErrors();

        expect(DB::table('sessions')->where('user_id', $usuario->id)->count())->toBe(0)
            ->and(DB::table('sessions')->where('id', 'sesion-administrador')->exists())->toBeTrue()
            ->and($usuario->refresh()->remember_token)->not->toBe($tokenAnterior);

        usuarioGestionGetConSesion($this, $idSesion, route('portal.citas.index'))
            ->assertRedirect(route('login'));

        app('auth')->forgetGuards();

        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.']);

        $this->assertGuest();
    });

    it('rechaza con 403 la siguiente petición de una sesión abierta del usuario desactivado', function (): void {
        $administrador = usuarioGestionAdministrador();
        $usuario = UserFactory::new()->recepcionista()->create();

        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertSessionHasNoErrors();
        $idSesion = session()->getId();

        app('auth')->forgetGuards();
        app('session.store')->flush();

        $this->actingAs($administrador)
            ->patch(route('portal.usuarios.estado', $usuario), ['estado' => 'inactivo'])
            ->assertSessionHasNoErrors();

        usuarioGestionGetConSesion($this, $idSesion, route('portal.citas.index'))
            ->assertForbidden();
    });
});

describe('cuenta vinculada a un profesional', function (): void {
    it('no admite cambiar su nombre, correo ni rol', function (array $datos, string $campo): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $usuario = $profesional->user;

        $this->actingAs(usuarioGestionAdministrador())
            ->put(route('portal.usuarios.update', $usuario), $datos)
            ->assertSessionHasErrors($campo);

        $actual = $usuario->fresh();

        expect($actual->only(['name', 'email', 'role_id']))->toBe($usuario->only(['name', 'email', 'role_id']));
    })->with([
        'nombre' => [['name' => 'Otro nombre'], 'name'],
        'correo' => [['email' => 'otro@clinica.test'], 'email'],
        'rol' => [['rol' => 'Administrador'], 'rol'],
    ]);

    it('admite cambiar su contraseña y su estado sin tocar el profesional', function (): void {
        $administrador = usuarioGestionAdministrador();
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $usuario = $profesional->user;

        $this->actingAs($administrador)
            ->put(route('portal.usuarios.update', $usuario), [
                'password' => 'clave-veterinaria-1',
                'password_confirmation' => 'clave-veterinaria-1',
                'password_actual' => 'password',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($administrador)
            ->patch(route('portal.usuarios.estado', $usuario), ['estado' => 'inactivo'])
            ->assertSessionHasNoErrors();

        $usuario->refresh();

        expect(Hash::check('clave-veterinaria-1', $usuario->password))->toBeTrue()
            ->and($usuario->estado)->toBe('inactivo')
            ->and($profesional->refresh()->estado)->toBe('activo');
    });

    it('muestra sus datos de solo lectura con enlace a la ficha y avisa que el profesional sigue en la agenda', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();

        $this->actingAs(usuarioGestionAdministrador())
            ->get(route('portal.usuarios.edit', $profesional->user))
            ->assertOk()
            ->assertSee(route('portal.profesionales.edit', $profesional))
            ->assertDontSee('name="name"', false)
            ->assertDontSee('name="email"', false)
            ->assertDontSee('name="rol"', false)
            ->assertSee('Su profesional vinculado seguirá activo en la agenda');
    });
});

describe('listado', function (): void {
    it('lista al personal y a las cuentas sin rol, sin Propietarios ni cargas diferidas', function (): void {
        $administrador = UserFactory::new()->administrador()->create(['name' => 'Alicia Admin']);
        UserFactory::new()->recepcionista()->create(['name' => 'Bruno Recepción']);
        UserFactory::new()->recepcionista()->inactivo()->create(['name' => 'Carla Inactiva']);
        ProfesionalFactory::new()->count(2)->veterinario()->create();
        UserFactory::new()->create(['name' => 'Daniel Sin Rol']);
        UserFactory::new()->conRol('Propietario')->create(['name' => 'Elena Propietaria']);

        $this->actingAs($administrador)
            ->get(route('portal.usuarios.index'))
            ->assertOk()
            ->assertSee(['Alicia Admin', 'Bruno Recepción', 'Carla Inactiva', 'Daniel Sin Rol', 'Vinculada a un profesional'])
            ->assertDontSee('Elena Propietaria')
            ->assertViewHas('usuarios', fn (LengthAwarePaginator $paginador): bool => $paginador->total() === 6);
    });

    it('filtra por texto literal, rol y estado', function (array $filtros, array $esperados): void {
        $administrador = UserFactory::new()->administrador()->create(['name' => 'Alicia', 'email' => 'alicia@clinica.test']);
        UserFactory::new()->recepcionista()->create(['name' => 'Bruno 100%', 'email' => 'bruno@clinica.test']);
        UserFactory::new()->recepcionista()->inactivo()->create(['name' => 'Carla', 'email' => 'carla_r@clinica.test']);

        $this->actingAs($administrador)
            ->get(route('portal.usuarios.index', $filtros))
            ->assertOk()
            ->assertViewHas('usuarios', fn (LengthAwarePaginator $paginador): bool => $paginador->getCollection()->pluck('name')->all() === $esperados);
    })->with([
        'porcentaje literal' => [['buscar' => '%'], ['Bruno 100%']],
        'guion bajo literal en el correo' => [['buscar' => '_'], ['Carla']],
        'por correo' => [['buscar' => 'ALICIA@'], ['Alicia']],
        'por rol' => [['rol' => 'Recepcionista'], ['Bruno 100%', 'Carla']],
        'solo inactivos' => [['estado' => 'inactivo'], ['Carla']],
    ]);
});

describe('menú lateral', function (): void {
    it('muestra «Mascotas» a la Recepcionista y no «Usuarios»', function (): void {
        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.citas.index'))
            ->assertOk()
            ->assertSee('href="'.route('portal.mascotas.index').'"', false)
            ->assertDontSee('href="'.route('portal.usuarios.index').'"', false);
    });

    it('muestra «Usuarios» al Administrador', function (): void {
        $this->actingAs(usuarioGestionAdministrador())
            ->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee('href="'.route('portal.usuarios.index').'"', false);
    });
});

describe('actor de la operación', function (): void {
    it('rechaza con 403 al actor que ya no es Administrador activo con rol activo', function (Closure $crearActor, Closure $operacion): void {
        $actor = $crearActor();
        $recepcionista = UserFactory::new()->recepcionista()->create(['name' => 'Sin cambios']);
        $auditoriasAntes = Auditoria::query()->count();
        $usuariosAntes = User::query()->count();

        expect(fn () => $operacion(app(UserService::class), $recepcionista, $actor))
            ->toThrow(AuthorizationException::class, UserService::MENSAJE_ACTOR_NO_AUTORIZADO);

        $recepcionista->refresh();

        expect($recepcionista->name)->toBe('Sin cambios')
            ->and($recepcionista->estado)->toBe('activo')
            ->and(User::query()->count())->toBe($usuariosAntes)
            ->and(Auditoria::query()->count())->toBe($auditoriasAntes);
    })->with([
        'Administrador desactivado' => [fn (): User => UserFactory::new()->administrador()->inactivo()->create()],
        'Recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create()],
        'Administrador con el rol desactivado' => [function (): User {
            $actor = UserFactory::new()->conRol('administrador')->create();
            Role::query()->whereKey($actor->role_id)->update(['activo' => false]);

            return $actor;
        }],
    ])->with([
        'registrarPersonal' => [fn (UserService $servicio, User $usuario, User $actor): User => $servicio
            ->registrarPersonal(['name' => 'Nueva', 'email' => 'nueva@clinica.test', 'rol' => 'Recepcionista', 'password' => 'contraseña-segura-1'], $actor->id, null, null)],
        'actualizarPersonal' => [fn (UserService $servicio, User $usuario, User $actor): User => $servicio
            ->actualizarPersonal($usuario, ['name' => 'Cambiado'], $actor->id, null, null, null)],
        'cambiarEstado' => [fn (UserService $servicio, User $usuario, User $actor): User => $servicio
            ->cambiarEstado($usuario, 'inactivo', $actor->id, null, null)],
        'sincronizarCuentaProfesional' => [fn (UserService $servicio, User $usuario, User $actor): User => $servicio
            ->sincronizarCuentaProfesional(ProfesionalFactory::new()->create(), 'nueva@clinica.test', 'contraseña-segura-1', $actor->id, null, null, null)],
    ]);
});

describe('sesiones con cualquier driver', function (): void {
    it('cierra la sesión abierta del usuario cuya contraseña cambia aunque las sesiones no estén en base de datos', function (): void {
        expect(config('session.driver'))->toBe('array');
        $administrador = usuarioGestionAdministrador();
        $usuario = UserFactory::new()->recepcionista()->create();
        $idSesion = usuarioGestionIniciarSesion($this, $usuario);

        usuarioGestionPeticionConSesion($this, 'get', $idSesion, route('portal.citas.index'))->assertOk();

        app('auth')->forgetGuards();
        app('session.store')->flush();
        $this->withCookie(config('session.cookie'), Str::random(40))
            ->actingAs($administrador)
            ->put(route('portal.usuarios.update', $usuario), [
                'name' => $usuario->name,
                'email' => $usuario->email,
                'rol' => 'Recepcionista',
                'password' => 'nueva-contraseña-1',
                'password_confirmation' => 'nueva-contraseña-1',
                'password_actual' => 'password',
            ])
            ->assertSessionHasNoErrors();

        usuarioGestionPeticionConSesion($this, 'get', $idSesion, route('portal.citas.index'))
            ->assertRedirect(route('login'));
    });

    it('mantiene la sesión actual del Administrador que cambia su contraseña y cierra la de otro dispositivo', function (): void {
        $administrador = usuarioGestionAdministrador();
        $sesionActual = usuarioGestionIniciarSesion($this, $administrador);
        $otroDispositivo = usuarioGestionIniciarSesion($this, $administrador);

        expect($otroDispositivo)->not->toBe($sesionActual);

        usuarioGestionPeticionConSesion($this, 'put', $sesionActual, route('portal.usuarios.update', $administrador), [
            'name' => $administrador->name,
            'email' => $administrador->email,
            'rol' => 'Administrador',
            'password' => 'nueva-contraseña-1',
            'password_confirmation' => 'nueva-contraseña-1',
            'password_actual' => 'password',
        ])->assertRedirect(route('portal.usuarios.index'))->assertSessionHasNoErrors();

        expect(Hash::check('nueva-contraseña-1', $administrador->refresh()->password))->toBeTrue();

        usuarioGestionPeticionConSesion($this, 'get', $sesionActual, route('portal.usuarios.index'))->assertOk();
        usuarioGestionPeticionConSesion($this, 'get', $otroDispositivo, route('portal.usuarios.index'))
            ->assertRedirect(route('login'));
    });
});

describe('asignación masiva', function (): void {
    it('no asigna role_id ni estado al crear un usuario con datos masivos', function (): void {
        $rol = Role::query()->create(['nombre' => 'Administrador', 'activo' => true]);

        $usuario = User::query()->create([
            'name' => 'Intento',
            'email' => 'intento@clinica.test',
            'password' => 'contraseña-segura-1',
            'role_id' => $rol->id,
            'estado' => 'inactivo',
        ])->fresh();

        expect($usuario->role_id)->toBeNull()
            ->and($usuario->estado)->toBe('activo');
    });
});

describe('inicio de sesión', function (): void {
    it('inicia sesión con el correo escrito en mayúsculas y con espacios', function (): void {
        $usuario = UserFactory::new()->recepcionista()->create(['email' => 'ana@clinica.test']);

        $this->post(route('login.store'), ['email' => '  ANA@Clinica.Test ', 'password' => 'password'])
            ->assertRedirect(route('portal.citas.index'))
            ->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($usuario);
    });
});

describe('Superadministrador y Administradores', function (): void {
    it('no permite a un Administrador crear otro Administrador', function (): void {
        $this->actingAs(usuarioGestionAdministrador())
            ->post(route('portal.usuarios.store'), usuarioGestionDatos(['rol' => 'Administrador']))
            ->assertSessionHasErrors('rol');

        expect(User::query()->where('email', 'ana.torres@clinica.test')->exists())->toBeFalse();
    });

    it('rechaza en el servicio que un Administrador asigne el rol Administrador', function (): void {
        $administrador = usuarioGestionAdministrador();

        app(UserService::class)->registrarPersonal(
            ['name' => 'Ana', 'email' => 'ana@clinica.test', 'rol' => 'Administrador', 'password' => 'contraseña-segura-1'],
            $administrador->id,
            null,
            null,
        );
    })->throws(AuthorizationException::class, UserService::MENSAJE_ROL_NO_ASIGNABLE);

    it('no permite asignar el rol Superadministrador desde la gestión de usuarios', function (): void {
        $this->actingAs(usuarioGestionSuperadministrador())
            ->post(route('portal.usuarios.store'), usuarioGestionDatos(['rol' => 'Superadministrador']))
            ->assertSessionHasErrors('rol');
    });

    it('impide a un Administrador gestionar la cuenta de otro Administrador o del Superadministrador', function (string $cuenta, string $metodo, string $ruta, array $datos): void {
        $administrador = usuarioGestionAdministrador();
        $objetivo = $cuenta === 'superadministrador' ? usuarioGestionSuperadministrador() : usuarioGestionAdministrador();
        $original = $objetivo->only(['name', 'estado', 'role_id']);

        $this->actingAs($administrador)
            ->{$metodo}(route($ruta, $objetivo), $datos)
            ->assertForbidden();

        expect($objetivo->refresh()->only(['name', 'estado', 'role_id']))->toBe($original);
    })->with([
        'Administrador' => 'administrador',
        'Superadministrador' => 'superadministrador',
    ])->with([
        'edición (formulario)' => ['get', 'portal.usuarios.edit', []],
        'edición' => ['put', 'portal.usuarios.update', ['name' => 'Cambiado', 'email' => 'cambiado@clinica.test', 'rol' => 'Recepcionista']],
        'estado' => ['patch', 'portal.usuarios.estado', ['estado' => 'inactivo']],
    ]);

    it('rechaza en el servicio que un Administrador desactive a otro Administrador', function (): void {
        $administrador = usuarioGestionAdministrador();
        $otro = usuarioGestionAdministrador();

        app(UserService::class)->cambiarEstado($otro, 'inactivo', $administrador->id, null, null);
    })->throws(AuthorizationException::class, UserService::MENSAJE_CUENTA_NO_GESTIONABLE);

    it('permite al Administrador gestionar Recepcionistas', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();

        $this->actingAs(usuarioGestionAdministrador())
            ->patch(route('portal.usuarios.estado', $recepcionista), ['estado' => 'inactivo'])
            ->assertSessionHasNoErrors();

        expect($recepcionista->refresh()->estado)->toBe('inactivo');
    });

    it('permite al Superadministrador editar sus datos pero no cambiar su rol ni desactivarse', function (): void {
        $superadministrador = usuarioGestionSuperadministrador();

        $this->actingAs($superadministrador)
            ->put(route('portal.usuarios.update', $superadministrador), [
                'name' => 'Cuenta principal',
                'email' => $superadministrador->email,
                'rol' => 'Superadministrador',
            ])
            ->assertSessionHasNoErrors();

        $this->actingAs($superadministrador)
            ->put(route('portal.usuarios.update', $superadministrador), [
                'name' => 'Cuenta principal',
                'email' => $superadministrador->email,
                'rol' => 'Administrador',
            ])
            ->assertSessionHasErrors(['rol' => UserService::MENSAJE_ROL_PROPIO]);

        $this->actingAs($superadministrador)
            ->patch(route('portal.usuarios.estado', $superadministrador), ['estado' => 'inactivo'])
            ->assertSessionHasErrors('estado');

        $superadministrador->refresh()->load('role');

        expect($superadministrador->name)->toBe('Cuenta principal')
            ->and($superadministrador->role->nombre)->toBe('Superadministrador')
            ->and($superadministrador->estado)->toBe('activo');
    });

    it('muestra al Administrador las acciones solo de las cuentas que puede gestionar', function (): void {
        $administrador = usuarioGestionAdministrador();
        $otroAdministrador = usuarioGestionAdministrador();
        $superadministrador = usuarioGestionSuperadministrador();
        $recepcionista = UserFactory::new()->recepcionista()->create();

        $this->actingAs($administrador)
            ->get(route('portal.usuarios.index'))
            ->assertOk()
            ->assertSee(route('portal.usuarios.edit', $recepcionista), false)
            ->assertSee(route('portal.usuarios.edit', $administrador), false)
            ->assertDontSee(route('portal.usuarios.edit', $otroAdministrador), false)
            ->assertDontSee(route('portal.usuarios.edit', $superadministrador), false);
    });

    it('da al Superadministrador el acceso y el menú del Administrador', function (): void {
        $this->actingAs(usuarioGestionSuperadministrador())
            ->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee(route('portal.usuarios.index'), false)
            ->assertSee(route('portal.inventario.index'), false);
    });
});

describe('confirmación del Administrador al cambiar una contraseña', function (): void {
    it('exige la contraseña del actor para cambiar la de otra cuenta', function (array $confirmacion, string $mensaje): void {
        $administrador = usuarioGestionAdministrador();
        $usuario = UserFactory::new()->recepcionista()->create();
        $hashAnterior = $usuario->password;

        $this->actingAs($administrador)
            ->put(route('portal.usuarios.update', $usuario), [
                'name' => $usuario->name,
                'email' => $usuario->email,
                'rol' => 'Recepcionista',
                'password' => 'nueva-contraseña-1',
                'password_confirmation' => 'nueva-contraseña-1',
                ...$confirmacion,
            ])
            ->assertSessionHasErrors(['password_actual' => $mensaje]);

        expect($usuario->fresh()->password)->toBe($hashAnterior);
    })->with([
        'sin confirmar' => [[], 'Escribe tu contraseña para cambiar la de esta cuenta.'],
        'incorrecta' => [['password_actual' => 'no-es-la-mia'], 'Tu contraseña no es correcta.'],
    ]);

    it('no pide la contraseña del actor si no se cambia la contraseña', function (): void {
        $usuario = UserFactory::new()->recepcionista()->create();

        $this->actingAs(usuarioGestionAdministrador())
            ->put(route('portal.usuarios.update', $usuario), [
                'name' => 'Nombre nuevo',
                'email' => $usuario->email,
                'rol' => 'Recepcionista',
            ])
            ->assertSessionHasNoErrors();

        expect($usuario->fresh()->name)->toBe('Nombre nuevo');
    });
});
