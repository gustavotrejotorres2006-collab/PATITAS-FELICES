<?php

use App\Models\Auditoria;
use App\Models\Cita;
use App\Models\DatosEjemploRegistro;
use App\Models\Mascota;
use App\Models\MovimientoInventario;
use App\Models\Propietario;
use App\Models\Role;
use App\Models\User;
use App\Models\Venta;
use Database\Factories\PagoEnLineaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('carga los datos de ejemplo y guarda las credenciales generadas fuera de la consola', function (): void {
    $rutaCredenciales = sys_get_temp_dir().DIRECTORY_SEPARATOR.'credenciales-datos-ejemplo-'.Str::uuid().'.json';
    DB::table('configuracion_clinica')->insert([
        'clave' => 'telefono',
        'valor' => '5551234567',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])
            ->expectsOutputToContain('Se cargaron 9 usuarios, 40 propietarios, 60 mascotas, 48 citas, 9 servicios, 10 productos, 12 ventas y 2 devoluciones.')
            ->assertSuccessful();

        $credenciales = json_decode(file_get_contents($rutaCredenciales), true, flags: JSON_THROW_ON_ERROR);

        expect($credenciales)->toHaveCount(9);
        expect(collect($credenciales)->pluck('rol')->countBy()->all())->toBe([
            'Administrador' => 1,
            'Recepcionista' => 2,
            'Veterinario' => 3,
            'Propietario' => 3,
        ]);
        expect(collect($credenciales)->every(fn (array $credencial): bool => strlen($credencial['contrasena']) === 16))->toBeTrue();
        expect(User::query()->with('role')->get()->countBy(fn (User $usuario): string => $usuario->role->nombre)->all())->toBe([
            'Administrador' => 1,
            'Recepcionista' => 2,
            'Veterinario' => 3,
            'Propietario' => 3,
        ]);

        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('roles', 4);
        $this->assertDatabaseCount('propietarios', 40);
        $this->assertDatabaseCount('mascotas', 60);
        $this->assertDatabaseCount('mascota_propietario', 60);
        $this->assertDatabaseCount('citas', 48);
        $this->assertDatabaseCount('cita_servicios', 48);
        $this->assertDatabaseCount('categorias_servicio', 5);
        $this->assertDatabaseCount('servicios', 9);
        $this->assertDatabaseCount('productos', 10);
        $this->assertDatabaseCount('lotes_inventario', 20);
        $this->assertDatabaseCount('movimientos_inventario', 24);
        $this->assertDatabaseCount('cajas', 12);
        $this->assertDatabaseCount('ventas', 12);
        $this->assertDatabaseCount('venta_detalles', 12);
        $this->assertDatabaseCount('pagos', 12);
        $this->assertDatabaseCount('devoluciones', 2);
        $this->assertDatabaseCount('devolucion_detalles', 2);
        $this->assertDatabaseCount('reembolsos', 2);
        $this->assertSame(24, DB::table('citas')->where('inicio', '<', now())->count());
        $this->assertSame(24, DB::table('citas')->where('inicio', '>', now())->count());
        $this->assertSame(5, DB::table('productos')->where('publicado_tienda', true)->count());
        $this->assertSame(20, DB::table('lotes_inventario')->whereDate('fecha_caducidad', '>', today())->count());
        $this->assertDatabaseMissing('roles', ['nombre' => 'Superadministrador']);
        $this->assertDatabaseHas('configuracion_clinica', [
            'clave' => 'telefono',
            'valor' => '5551234567',
        ]);

        foreach ($credenciales as $credencial) {
            $usuario = User::query()->where('email', $credencial['correo'])->firstOrFail();

            expect(Hash::check($credencial['contrasena'], $usuario->password))->toBeTrue();
        }
    } finally {
        if (is_file($rutaCredenciales)) {
            unlink($rutaCredenciales);
        }
    }
});

it('no duplica los datos ni sobrescribe las credenciales en una segunda carga', function (): void {
    $rutaCredenciales = sys_get_temp_dir().DIRECTORY_SEPARATOR.'credenciales-datos-ejemplo-'.Str::uuid().'.json';

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])
            ->assertSuccessful();
        $contenidoCredenciales = file_get_contents($rutaCredenciales);
        $cantidadRegistrosMarcados = DatosEjemploRegistro::query()->count();

        $this->artisan('datos-ejemplo:cargar')
            ->expectsOutputToContain('Los datos de ejemplo ya están cargados; no se crearon duplicados.')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('propietarios', 40);
        $this->assertDatabaseCount('mascotas', 60);
        $this->assertDatabaseCount('citas', 48);
        $this->assertDatabaseCount('ventas', 12);
        $this->assertSame($cantidadRegistrosMarcados, DatosEjemploRegistro::query()->count());
        $this->assertSame($contenidoCredenciales, file_get_contents($rutaCredenciales));
    } finally {
        if (is_file($rutaCredenciales)) {
            unlink($rutaCredenciales);
        }
    }
});

it('borra los registros marcados y conserva los datos ajenos a la carga', function (): void {
    $rutaCredenciales = sys_get_temp_dir().DIRECTORY_SEPARATOR.'credenciales-datos-ejemplo-'.Str::uuid().'.json';
    $propietarioExistente = PropietarioFactory::new()->create();
    $servicioExistente = ServicioFactory::new()->create();
    DB::table('configuracion_clinica')->insert([
        'clave' => 'correo',
        'valor' => 'clinica@example.test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])
            ->assertSuccessful();

        $this->artisan('datos-ejemplo:borrar')
            ->expectsOutputToContain('Se borraron ')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('propietarios', 1);
        $this->assertDatabaseCount('mascotas', 0);
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('productos', 0);
        $this->assertDatabaseCount('lotes_inventario', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('devoluciones', 0);
        $this->assertDatabaseCount('reembolsos', 0);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 0);
        $this->assertDatabaseCount('datos_ejemplo_registros', 0);
        $this->assertModelExists($propietarioExistente);
        $this->assertModelExists($servicioExistente);
        $this->assertDatabaseHas('configuracion_clinica', [
            'clave' => 'correo',
            'valor' => 'clinica@example.test',
        ]);
        $this->assertDatabaseCount('categorias_servicio', 1);
    } finally {
        if (is_file($rutaCredenciales)) {
            unlink($rutaCredenciales);
        }
    }
});

it('rechaza una ruta de credenciales ya existente sin crear datos', function (): void {
    $rutaCredenciales = sys_get_temp_dir().DIRECTORY_SEPARATOR.'credenciales-datos-ejemplo-'.Str::uuid().'.json';
    file_put_contents($rutaCredenciales, 'archivo existente');

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])
            ->expectsOutputToContain('El archivo de salida ya existe; elige una ruta nueva para no sobrescribirlo.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 0);
        $this->assertSame('archivo existente', file_get_contents($rutaCredenciales));
    } finally {
        if (is_file($rutaCredenciales)) {
            unlink($rutaCredenciales);
        }
    }
});

it('no borra datos ni falla cuando todavía no se ha cargado el conjunto de ejemplo', function (): void {
    $propietarioExistente = PropietarioFactory::new()->create();

    $this->artisan('datos-ejemplo:borrar')
        ->expectsOutputToContain('No hay datos de ejemplo para borrar.')
        ->assertSuccessful();

    $this->assertDatabaseCount('propietarios', 1);
    $this->assertModelExists($propietarioExistente);
});

it('conserva todos los datos de ejemplo si un registro externo depende de ellos', function (): void {
    $rutaCredenciales = sys_get_temp_dir().DIRECTORY_SEPARATOR.'credenciales-datos-ejemplo-'.Str::uuid().'.json';

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])
            ->assertSuccessful();

        $mascota = Mascota::query()->firstOrFail();
        $propietario = Propietario::query()->firstOrFail();
        $citaExterna = Cita::query()->create([
            'folio' => 'EXTERNA-DATOS-EJEMPLO',
            'mascota_id' => $mascota->id,
            'propietario_id' => $propietario->id,
            'inicio' => now()->addWeek(),
            'fin' => now()->addWeek()->addMinutes(30),
            'estado' => 'pendiente',
            'urgente' => false,
        ]);

        $this->artisan('datos-ejemplo:borrar')
            ->expectsOutputToContain('Hay registros externos que dependen de datos de ejemplo; no se borró ningún registro.')
            ->assertFailed();

        $this->assertModelExists($citaExterna);
        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 1);
        expect(DatosEjemploRegistro::query()->count())->toBeGreaterThan(0);
    } finally {
        if (is_file($rutaCredenciales)) {
            unlink($rutaCredenciales);
        }
    }
});

const PREGUNTA_CARGA_PRODUCCION = 'Se crearán cuentas, clientes, ventas y productos de ejemplo en la base de PRODUCCIÓN. ¿Deseas continuar?';
const PREGUNTA_BORRADO_PRODUCCION = 'Se borrarán los registros marcados como datos de ejemplo en la base de PRODUCCIÓN. ¿Deseas continuar?';

function rutaCredencialesTemporal(): string
{
    return sys_get_temp_dir().DIRECTORY_SEPARATOR.'credenciales-datos-ejemplo-'.Str::uuid().'.json';
}

function retirarArchivo(string $ruta): void
{
    if (is_file($ruta)) {
        unlink($ruta);
    }
}

it('permite cargar y borrar en producción con --force y confirmación, y lo registra en auditoría', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales, '--force' => true])
            ->expectsConfirmation(PREGUNTA_CARGA_PRODUCCION, 'yes')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 9);

        $this->artisan('datos-ejemplo:borrar', ['--force' => true])
            ->expectsConfirmation(PREGUNTA_BORRADO_PRODUCCION, 'yes')
            ->assertSuccessful();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 0);

        $carga = Auditoria::query()->where('accion', 'datos_ejemplo_cargados')->sole();
        $borrado = Auditoria::query()->where('accion', 'datos_ejemplo_borrados')->sole();

        expect($carga->entidad)->toBe('datos_ejemplo')
            ->and($carga->user_id)->toBeNull()
            ->and($carga->user_agent)->toBe('consola')
            ->and($carga->datos_nuevos['entorno'])->toBe('production')
            ->and($carga->datos_nuevos['operador'])->toBeString()->not->toBe('')
            ->and($carga->datos_nuevos['resumen']['usuarios'])->toBe(9)
            ->and($borrado->datos_nuevos['entorno'])->toBe('production')
            ->and($borrado->datos_nuevos['resumen']['registros'])->toBeGreaterThan(0);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('exige --force en producción para cargar y para borrar', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])
            ->expectsOutputToContain('En producción, la carga de datos de ejemplo requiere la opción --force.')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 0);
        expect(is_file($rutaCredenciales))->toBeFalse();

        $this->artisan('datos-ejemplo:borrar')
            ->expectsOutputToContain('En producción, el borrado de datos de ejemplo requiere la opción --force.')
            ->assertFailed();

        $this->assertDatabaseCount('auditoria', 0);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('cancela en producción si se rechaza la confirmación o no hay interacción', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])->assertSuccessful();
        app()->detectEnvironment(fn (): string => 'production');

        $this->artisan('datos-ejemplo:borrar', ['--force' => true])
            ->expectsConfirmation(PREGUNTA_BORRADO_PRODUCCION, 'no')
            ->expectsOutputToContain('Operación cancelada; no se borraron datos de ejemplo.')
            ->assertFailed();

        expect($this->withoutMockingConsoleOutput()->artisan('datos-ejemplo:borrar', ['--force' => true, '--no-interaction' => true]))
            ->toBe(1);

        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 1);
        $this->assertDatabaseMissing('auditoria', ['accion' => 'datos_ejemplo_borrados']);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('rechaza la carga en producción si se responde que no a la confirmación', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();
    app()->detectEnvironment(fn (): string => 'production');

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales, '--force' => true])
            ->expectsConfirmation(PREGUNTA_CARGA_PRODUCCION, 'no')
            ->expectsOutputToContain('Operación cancelada; no se cargaron datos de ejemplo.')
            ->assertFailed();

        expect($this->withoutMockingConsoleOutput()->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales, '--force' => true, '--no-interaction' => true]))
            ->toBe(1);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 0);
        expect(is_file($rutaCredenciales))->toBeFalse();
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('no pide --force ni confirmación fuera de producción y registra la operación en auditoría', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales, '--no-interaction' => true])
            ->assertSuccessful();
        $this->artisan('datos-ejemplo:borrar', ['--no-interaction' => true])
            ->assertSuccessful();

        expect(Auditoria::query()->where('accion', 'datos_ejemplo_cargados')->sole()->datos_nuevos['entorno'])->toBe('testing');
        $this->assertDatabaseHas('auditoria', ['accion' => 'datos_ejemplo_borrados', 'entidad' => 'datos_ejemplo']);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('conserva los roles creados por la carga al borrar los datos de ejemplo', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])->assertSuccessful();

        $this->assertDatabaseMissing('datos_ejemplo_registros', ['tabla' => 'roles']);

        $this->artisan('datos-ejemplo:borrar')->assertSuccessful();

        expect(Role::query()->pluck('nombre')->sort()->values()->all())
            ->toBe(['Administrador', 'Propietario', 'Recepcionista', 'Veterinario']);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('conserva roles marcados por cargas anteriores aunque los usen cuentas reales', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])->assertSuccessful();

        $rolAdministrador = Role::query()->where('nombre', 'Administrador')->firstOrFail();
        DatosEjemploRegistro::query()->create([
            'datos_ejemplo_carga_id' => DatosEjemploRegistro::query()->value('datos_ejemplo_carga_id'),
            'tabla' => 'roles',
            'registro_id' => $rolAdministrador->id,
        ]);
        $cuentaReal = User::factory()->create(['role_id' => $rolAdministrador->id]);

        $this->artisan('datos-ejemplo:borrar')->assertSuccessful();

        $this->assertModelExists($rolAdministrador);
        $this->assertModelExists($cuentaReal);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 0);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('desvincula las referencias externas nullOnDelete en lugar de fallar al borrar', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])->assertSuccessful();

        $usuarioEjemplo = User::query()->firstOrFail();
        $propietarioEjemplo = Propietario::query()->firstOrFail();
        $auditoriaExterna = Auditoria::query()->create([
            'user_id' => $usuarioEjemplo->id,
            'accion' => 'inicio_sesion',
            'entidad' => 'usuario',
            'entidad_id' => $usuarioEjemplo->id,
        ]);
        $ventaExterna = Venta::query()->create([
            'folio' => 'EXTERNA-VENTA-001',
            'propietario_id' => $propietarioEjemplo->id,
            'usuario_id' => $usuarioEjemplo->id,
            'fecha' => now(),
            'subtotal' => '100.00',
            'descuento' => '0.00',
            'total' => '100.00',
            'estado' => 'pagada',
        ]);

        $this->artisan('datos-ejemplo:borrar')->assertSuccessful();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseHas('auditoria', ['id' => $auditoriaExterna->id, 'user_id' => null, 'accion' => 'inicio_sesion']);
        $this->assertDatabaseHas('ventas', ['id' => $ventaExterna->id, 'propietario_id' => null, 'usuario_id' => null]);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('rechaza rutas de credenciales dentro del proyecto o del directorio público', function (string $ruta): void {
    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $ruta])
            ->expectsOutputToContain('Guarda las credenciales fuera del proyecto y del directorio público')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 0);
        expect(is_file($ruta))->toBeFalse();
    } finally {
        retirarArchivo($ruta);
    }
})->with([
    'raíz del proyecto' => fn (): string => base_path('credenciales-'.Str::uuid().'.json'),
    'directorio público' => fn (): string => public_path('credenciales-'.Str::uuid().'.json'),
    'storage público' => fn (): string => storage_path('app/public/credenciales-'.Str::uuid().'.json'),
    'evasión con .. desde storage privado' => fn (): string => storage_path('app'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'..'.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'credenciales-'.Str::uuid().'.json'),
    'separadores mixtos' => fn (): string => str_replace(DIRECTORY_SEPARATOR, '/', base_path()).'/config/credenciales-'.Str::uuid().'.json',
]);

it('rechaza rutas del proyecto escritas con otras mayúsculas en Windows', function (): void {
    $ruta = mb_strtoupper(base_path()).DIRECTORY_SEPARATOR.'credenciales-'.Str::uuid().'.json';

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $ruta])
            ->expectsOutputToContain('Guarda las credenciales fuera del proyecto y del directorio público')
            ->assertFailed();

        $this->assertDatabaseCount('datos_ejemplo_cargas', 0);
    } finally {
        retirarArchivo($ruta);
    }
})->onlyOnWindows();

it('permite guardar las credenciales dentro de storage/app/private', function (): void {
    $ruta = storage_path('app'.DIRECTORY_SEPARATOR.'private'.DIRECTORY_SEPARATOR.'credenciales-'.Str::uuid().'.json');

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $ruta])->assertSuccessful();

        expect(is_file($ruta))->toBeTrue();
    } finally {
        retirarArchivo($ruta);
    }
});

it('limpia las referencias polimórficas a registros de ejemplo sin tocar datos reales', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])->assertSuccessful();

        $ventaEjemplo = Venta::query()->firstOrFail();
        $productoReal = ProductoFactory::new()->create();
        $movimientoExterno = MovimientoInventario::query()->create([
            'producto_id' => $productoReal->id,
            'tipo' => 'entrada',
            'cantidad' => '1.000',
            'referencia_tipo' => Venta::class,
            'referencia_id' => $ventaEjemplo->id,
            'motivo' => 'Ajuste real.',
        ]);
        $movimientoReal = MovimientoInventario::query()->create([
            'producto_id' => $productoReal->id,
            'tipo' => 'entrada',
            'cantidad' => '2.000',
            'referencia_tipo' => Venta::class,
            'referencia_id' => 999999,
            'motivo' => 'Movimiento real.',
        ]);
        $pagoDeEjemplo = PagoEnLineaFactory::new()->create([
            'pagable_type' => (new Venta)->getMorphClass(),
            'pagable_id' => $ventaEjemplo->id,
        ]);
        $pagoReal = PagoEnLineaFactory::new()->create([
            'pagable_type' => (new Venta)->getMorphClass(),
            'pagable_id' => 999999,
        ]);

        $this->artisan('datos-ejemplo:borrar')->assertSuccessful();

        $this->assertDatabaseHas('movimientos_inventario', ['id' => $movimientoExterno->id, 'referencia_tipo' => null, 'referencia_id' => null]);
        $this->assertDatabaseHas('movimientos_inventario', ['id' => $movimientoReal->id, 'referencia_tipo' => Venta::class, 'referencia_id' => 999999]);
        $this->assertModelMissing($pagoDeEjemplo);
        $this->assertModelExists($pagoReal);
        $this->assertModelExists($productoReal);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});

it('no borra nada si un pago en línea con cobro registrado apunta a un registro de ejemplo', function (): void {
    $rutaCredenciales = rutaCredencialesTemporal();

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])->assertSuccessful();

        $pagoCobrado = PagoEnLineaFactory::new()->create([
            'pagable_type' => (new Venta)->getMorphClass(),
            'pagable_id' => Venta::query()->value('id'),
            'mp_payment_id' => 'MP-123',
            'aprobado_at' => now(),
        ]);

        $this->artisan('datos-ejemplo:borrar')
            ->expectsOutputToContain('Hay pagos en línea con cobro registrado asociados a datos de ejemplo; no se borró ningún registro.')
            ->assertFailed();

        $this->assertModelExists($pagoCobrado);
        $this->assertDatabaseCount('users', 9);
        $this->assertDatabaseCount('datos_ejemplo_cargas', 1);
    } finally {
        retirarArchivo($rutaCredenciales);
    }
});
