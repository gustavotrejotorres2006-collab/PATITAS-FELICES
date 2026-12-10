<?php

use App\Models\Cita;
use App\Models\DatosEjemploRegistro;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Models\User;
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

it('rechaza cargar y borrar datos de ejemplo en producción', function (): void {
    $rutaCredenciales = sys_get_temp_dir().DIRECTORY_SEPARATOR.'credenciales-datos-ejemplo-'.Str::uuid().'.json';
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])
        ->expectsOutputToContain('Los comandos de datos de ejemplo no se pueden ejecutar en producción.')
        ->assertFailed();
    $this->artisan('datos-ejemplo:borrar')
        ->expectsOutputToContain('Los comandos de datos de ejemplo no se pueden ejecutar en producción.')
        ->assertFailed();

    $this->assertDatabaseCount('users', 0);
    $this->assertDatabaseCount('datos_ejemplo_cargas', 0);
    $this->assertFileDoesNotExist($rutaCredenciales);
});
