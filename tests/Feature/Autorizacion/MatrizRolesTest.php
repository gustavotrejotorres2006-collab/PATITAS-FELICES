<?php

/**
 * Matriz de acceso por rol definida en `routes/web.php` y aplicada por
 * `App\Http\Middleware\RoleMiddleware`:
 *
 * - Portal administrativo (dashboard, inventario, edición de propietarios y de
 *   mascotas, profesionales, bloqueos de agenda, especialidades, servicios,
 *   categorías de servicio y usuarios del personal): solo Administrador.
 * - Registro de clientes en recepción (listado, alta y ficha de propietarios,
 *   alta de mascotas para un propietario, listado y ficha de mascotas, y la
 *   fusión de propietarios y de mascotas duplicados: elegir el duplicado, vista
 *   previa y confirmación): Administrador y Recepcionista.
 * - Citas (index, create, store, cancelar, confirmar, reprogramar, no asistió
 *   y los endpoints JSON de búsqueda de propietarios, de sus mascotas y de
 *   horarios disponibles): Administrador y Recepcionista.
 * - Atenciones y expedientes (incluido el cierre de la atención): solo Veterinario.
 * - Hospitalizaciones, cirugías y espacios clínicos: Administrador y Veterinario.
 * - Caja, ventas y devoluciones: Administrador y Recepcionista. Reportes de
 *   ventas, catálogo de vacunas y datos de la clínica: solo Administrador.
 *
 * Las pruebas negativas dan a todo usuario un profesional activo vinculado y
 * afirman el mensaje propio de `RoleMiddleware`: así el 403 no puede provenir de
 * las comprobaciones de profesional de los controladores clínicos.
 *
 * Además cubre usuarios inactivos, roles desactivados (también a mitad de una
 * sesión real iniciada con `POST /login`), el inicio de sesión con rol inactivo
 * (H-5) y la asignación masiva de `role_id` al actualizar un profesional (H-8).
 */

use App\Models\CatalogoVacuna;
use App\Models\CategoriaServicio;
use App\Models\Cirugia;
use App\Models\Especialidad;
use App\Models\Hospitalizacion;
use App\Models\Mascota;
use App\Models\Role;
use App\Models\User;
use App\Models\Venta;
use Database\Factories\AtencionFactory;
use Database\Factories\BloqueoAgendaFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Vacuna del catálogo para usarla como parámetro de ruta.
 */
function matrizVacuna(): CatalogoVacuna
{
    return CatalogoVacuna::query()->create(['nombre' => 'Vacuna matriz', 'activo' => true]);
}

/**
 * Venta mínima para usarla como parámetro de ruta.
 */
function matrizVenta(): Venta
{
    return Venta::query()->create([
        'folio' => 'VTA-MATRIZ-'.Str::upper((string) Str::ulid()),
        'fecha' => now(),
        'total' => '10.00',
        'subtotal' => '10.00',
        'estado' => 'pagada',
    ]);
}

/**
 * Crea una hospitalización internada en una cama ocupada para usarla como parámetro de ruta.
 */
function matrizHospitalizacion(): Hospitalizacion
{
    $atencion = AtencionFactory::new()->conNotaClinica()->hospitalizacionRecomendada()->create();

    return Hospitalizacion::query()->create([
        'folio' => 'HOS-MATRIZ-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now(),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);
}

/**
 * Crea una cirugía programada para usarla como parámetro de ruta.
 */
function matrizCirugia(): Cirugia
{
    return CirugiaFactory::new()->create();
}

/**
 * Crea una especialidad activa para usarla como parámetro de ruta (no existe factory).
 */
function matrizEspecialidad(): Especialidad
{
    return Especialidad::query()->create([
        'nombre' => 'Especialidad matriz '.fake()->unique()->numerify('####'),
        'activo' => true,
    ]);
}

/**
 * Crea una categoría de servicio activa para usarla como parámetro de ruta (no existe factory).
 */
function matrizCategoriaServicio(): CategoriaServicio
{
    return CategoriaServicio::query()->create([
        'nombre' => 'Categoría matriz '.fake()->unique()->numerify('####'),
        'activo' => true,
    ]);
}

/**
 * Crea dos mascotas activas de la misma especie con el mismo propietario activo,
 * el par válido para la fusión de mascotas: `[conservada, duplicada]`.
 *
 * @return array{0: Mascota, 1: Mascota}
 */
function matrizMascotasDuplicadas(): array
{
    $propietario = PropietarioFactory::new()->create();

    return [
        MascotaFactory::new()->conPropietario($propietario)->create(),
        MascotaFactory::new()->conPropietario($propietario)->create(),
    ];
}

dataset('rutas administrativas', [
    'dashboard' => [fn (): array => ['get', route('portal.dashboard')]],
    'inventario.index' => [fn (): array => ['get', route('portal.inventario.index')]],
    'inventario.reportes' => [fn (): array => ['get', route('portal.inventario.reportes')]],
    'inventario.productos.store' => [fn (): array => ['post', route('portal.inventario.productos.store')]],
    'inventario.proveedores.store' => [fn (): array => ['post', route('portal.inventario.proveedores.store')]],
    'inventario.compras.store' => [fn (): array => ['post', route('portal.inventario.compras.store')]],
    'inventario.consumos.store' => [fn (): array => ['post', route('portal.inventario.consumos.store')]],
    'propietarios.edit' => [fn (): array => ['get', route('portal.propietarios.edit', PropietarioFactory::new()->create())]],
    'propietarios.update' => [fn (): array => ['put', route('portal.propietarios.update', PropietarioFactory::new()->create())]],
    'mascotas.edit' => [fn (): array => ['get', route('portal.mascotas.edit', MascotaFactory::new()->conPropietario()->create())]],
    'mascotas.update' => [fn (): array => ['put', route('portal.mascotas.update', MascotaFactory::new()->conPropietario()->create())]],
    'profesionales.index' => [fn (): array => ['get', route('portal.profesionales.index')]],
    'profesionales.create' => [fn (): array => ['get', route('portal.profesionales.create')]],
    'profesionales.store' => [fn (): array => ['post', route('portal.profesionales.store')]],
    'profesionales.show' => [fn (): array => ['get', route('portal.profesionales.show', ProfesionalFactory::new()->create())]],
    'profesionales.edit' => [fn (): array => ['get', route('portal.profesionales.edit', ProfesionalFactory::new()->create())]],
    'profesionales.update' => [fn (): array => ['put', route('portal.profesionales.update', ProfesionalFactory::new()->create())]],
    'bloqueos-agenda.index' => [fn (): array => ['get', route('portal.bloqueos-agenda.index')]],
    'bloqueos-agenda.create' => [fn (): array => ['get', route('portal.bloqueos-agenda.create')]],
    'bloqueos-agenda.store' => [fn (): array => ['post', route('portal.bloqueos-agenda.store')]],
    'bloqueos-agenda.edit' => [fn (): array => ['get', route('portal.bloqueos-agenda.edit', BloqueoAgendaFactory::new()->create())]],
    'bloqueos-agenda.update' => [fn (): array => ['put', route('portal.bloqueos-agenda.update', BloqueoAgendaFactory::new()->create())]],
    'bloqueos-agenda.destroy' => [fn (): array => ['delete', route('portal.bloqueos-agenda.destroy', BloqueoAgendaFactory::new()->create())]],
    'especialidades.index' => [fn (): array => ['get', route('portal.especialidades.index')]],
    'especialidades.create' => [fn (): array => ['get', route('portal.especialidades.create')]],
    'especialidades.store' => [fn (): array => ['post', route('portal.especialidades.store')]],
    'especialidades.edit' => [fn (): array => ['get', route('portal.especialidades.edit', matrizEspecialidad())]],
    'especialidades.update' => [fn (): array => ['put', route('portal.especialidades.update', matrizEspecialidad())]],
    'servicios.index' => [fn (): array => ['get', route('portal.servicios.index')]],
    'servicios.create' => [fn (): array => ['get', route('portal.servicios.create')]],
    'servicios.store' => [fn (): array => ['post', route('portal.servicios.store')]],
    'servicios.edit' => [fn (): array => ['get', route('portal.servicios.edit', ServicioFactory::new()->create())]],
    'servicios.update' => [fn (): array => ['put', route('portal.servicios.update', ServicioFactory::new()->create())]],
    'categorias-servicio.index' => [fn (): array => ['get', route('portal.categorias-servicio.index')]],
    'categorias-servicio.create' => [fn (): array => ['get', route('portal.categorias-servicio.create')]],
    'categorias-servicio.store' => [fn (): array => ['post', route('portal.categorias-servicio.store')]],
    'categorias-servicio.edit' => [fn (): array => ['get', route('portal.categorias-servicio.edit', matrizCategoriaServicio())]],
    'categorias-servicio.update' => [fn (): array => ['put', route('portal.categorias-servicio.update', matrizCategoriaServicio())]],
    'usuarios.index' => [fn (): array => ['get', route('portal.usuarios.index')]],
    'usuarios.create' => [fn (): array => ['get', route('portal.usuarios.create')]],
    'usuarios.store' => [fn (): array => ['post', route('portal.usuarios.store')]],
    'usuarios.edit' => [fn (): array => ['get', route('portal.usuarios.edit', UserFactory::new()->recepcionista()->create())]],
    'usuarios.update' => [fn (): array => ['put', route('portal.usuarios.update', UserFactory::new()->recepcionista()->create())]],
    'usuarios.estado' => [fn (): array => ['patch', route('portal.usuarios.estado', UserFactory::new()->recepcionista()->create())]],
    'ventas.reportes' => [fn (): array => ['get', route('portal.ventas.reportes')]],
    'ventas.reportes.exportar' => [fn (): array => ['get', route('portal.ventas.reportes.exportar')]],
    'vacunas.index' => [fn (): array => ['get', route('portal.vacunas.index')]],
    'vacunas.update' => [fn (): array => ['patch', route('portal.vacunas.update', matrizVacuna())]],
    'configuracion.edit' => [fn (): array => ['get', route('portal.configuracion.edit')]],
    'configuracion.update' => [fn (): array => ['put', route('portal.configuracion.update')]],
]);

dataset('rutas de caja y ventas', [
    'caja.index' => [fn (): array => ['get', route('portal.caja.index')]],
    'caja.abrir' => [fn (): array => ['post', route('portal.caja.abrir')]],
    'cajas.index' => [fn (): array => ['get', route('portal.cajas.index')]],
    'ventas.index' => [fn (): array => ['get', route('portal.ventas.index')]],
    'ventas.create' => [fn (): array => ['get', route('portal.ventas.create')]],
    'ventas.store' => [fn (): array => ['post', route('portal.ventas.store')]],
    'ventas.show' => [fn (): array => ['get', route('portal.ventas.show', matrizVenta())]],
    'ventas.devoluciones.create' => [fn (): array => ['get', route('portal.ventas.devoluciones.create', matrizVenta())]],
    'ventas.devoluciones.store' => [fn (): array => ['post', route('portal.ventas.devoluciones.store', matrizVenta())]],
    'ventas.propietarios.referencias' => [fn (): array => ['get', route('portal.ventas.propietarios.referencias', PropietarioFactory::new()->create())]],
]);

dataset('rutas de clientes en recepción', [
    'propietarios.index' => [fn (): array => ['get', route('portal.propietarios.index')]],
    'propietarios.create' => [fn (): array => ['get', route('portal.propietarios.create')]],
    'propietarios.store' => [fn (): array => ['post', route('portal.propietarios.store')]],
    'propietarios.show' => [fn (): array => ['get', route('portal.propietarios.show', PropietarioFactory::new()->create())]],
    'propietarios.mascotas.create' => [fn (): array => ['get', route('portal.propietarios.mascotas.create', PropietarioFactory::new()->create())]],
    'propietarios.mascotas.store' => [fn (): array => ['post', route('portal.propietarios.mascotas.store', PropietarioFactory::new()->create())]],
    'mascotas.index' => [fn (): array => ['get', route('portal.mascotas.index')]],
    'mascotas.show' => [fn (): array => ['get', route('portal.mascotas.show', MascotaFactory::new()->conPropietario()->create())]],
    'propietarios.fusion.create' => [fn (): array => ['get', route('portal.propietarios.fusion.create', PropietarioFactory::new()->create())]],
    'propietarios.fusion.preview' => [fn (): array => ['get', route('portal.propietarios.fusion.preview', PropietarioFactory::new()->count(2)->create()->all())]],
    'propietarios.fusion.store' => [fn (): array => ['post', route('portal.propietarios.fusion.store', PropietarioFactory::new()->count(2)->create()->all())]],
    'mascotas.fusion.create' => [fn (): array => ['get', route('portal.mascotas.fusion.create', MascotaFactory::new()->conPropietario()->create())]],
    'mascotas.fusion.preview' => [fn (): array => ['get', route('portal.mascotas.fusion.preview', matrizMascotasDuplicadas())]],
    'mascotas.fusion.store' => [fn (): array => ['post', route('portal.mascotas.fusion.store', matrizMascotasDuplicadas())]],
]);

dataset('rutas de citas', [
    'citas.index' => [fn (): array => ['get', route('portal.citas.index')]],
    'citas.create' => [fn (): array => ['get', route('portal.citas.create')]],
    'citas.store' => [fn (): array => ['post', route('portal.citas.store')]],
    'citas.cancelar' => [fn (): array => ['patch', route('portal.citas.cancelar', CitaFactory::new()->create())]],
    'citas.confirmar' => [fn (): array => ['patch', route('portal.citas.confirmar', CitaFactory::new()->create())]],
    'citas.reprogramar' => [fn (): array => ['get', route('portal.citas.reprogramar', CitaFactory::new()->create())]],
    'citas.reprogramar.update' => [fn (): array => ['patch', route('portal.citas.reprogramar.update', CitaFactory::new()->create())]],
    'citas.no-asistio' => [fn (): array => ['patch', route('portal.citas.no-asistio', CitaFactory::new()->enCurso()->create())]],
    'citas.propietarios.buscar' => [fn (): array => ['get', route('portal.citas.propietarios.buscar', ['q' => 'Ana'])]],
    'citas.propietarios.mascotas' => [fn (): array => ['get', route('portal.citas.propietarios.mascotas', PropietarioFactory::new()->create())]],
    'citas.horarios-disponibles' => [fn (): array => ['get', route('portal.citas.horarios-disponibles', [
        'profesional_id' => ProfesionalFactory::new()->create()->id,
        'fecha' => today()->addDay()->format('Y-m-d'),
        'servicios' => [ServicioFactory::new()->create()->id],
    ])]],
]);

dataset('rutas veterinarias', [
    'atenciones.index' => [fn (): array => ['get', route('portal.atenciones.index')]],
    'atenciones.create' => [fn (): array => ['get', route('portal.atenciones.create', CitaFactory::new()->create())]],
    'atenciones.store' => [fn (): array => ['post', route('portal.atenciones.store', CitaFactory::new()->create())]],
    'atenciones.expedientes' => [fn (): array => ['get', route('portal.atenciones.expedientes')]],
    'atenciones.show' => [fn (): array => ['get', route('portal.atenciones.show', AtencionFactory::new()->create())]],
    'atenciones.notas.store' => [fn (): array => ['post', route('portal.atenciones.notas.store', AtencionFactory::new()->conNotaClinica()->create())]],
    'atenciones.cerrar' => [fn (): array => ['post', route('portal.atenciones.cerrar', AtencionFactory::new()->conNotaClinica()->create())]],
]);

dataset('rutas hospitalarias', [
    'hospitalizaciones.index' => [fn (): array => ['get', route('portal.hospitalizaciones.index')]],
    'hospitalizaciones.store' => [fn (): array => ['post', route('portal.hospitalizaciones.store')]],
    'hospitalizaciones.monitoreos.store' => [fn (): array => ['post', route('portal.hospitalizaciones.monitoreos.store', matrizHospitalizacion())]],
    'hospitalizaciones.alta' => [fn (): array => ['post', route('portal.hospitalizaciones.alta', matrizHospitalizacion())]],
    'cirugias.store' => [fn (): array => ['post', route('portal.cirugias.store')]],
    'cirugias.completar' => [fn (): array => ['post', route('portal.cirugias.completar', matrizCirugia())]],
    'cirugias.cancelar' => [fn (): array => ['post', route('portal.cirugias.cancelar', matrizCirugia())]],
    'cirugias.reprogramar' => [fn (): array => ['get', route('portal.cirugias.reprogramar', matrizCirugia())]],
    'cirugias.reprogramar.update' => [fn (): array => ['post', route('portal.cirugias.reprogramar.update', matrizCirugia())]],
    'espacios.store' => [fn (): array => ['post', route('portal.espacios.store')]],
    'espacios.desinfectar' => [fn (): array => ['post', route('portal.espacios.desinfectar', EspacioClinicoFactory::new()->enLimpieza()->create())]],
]);

/**
 * Una ruta representativa de cada grupo con un rol que sí tiene acceso.
 */
dataset('grupo con rol permitido', [
    'administrativo con Administrador' => ['Administrador', fn (): string => route('portal.dashboard')],
    'citas con Recepcionista' => ['Recepcionista', fn (): string => route('portal.citas.index')],
    'veterinario con Veterinario' => ['Veterinario', fn (): string => route('portal.atenciones.index')],
    'hospitalario con Administrador' => ['Administrador', fn (): string => route('portal.hospitalizaciones.index')],
    'hospitalario con Veterinario' => ['Veterinario', fn (): string => route('portal.hospitalizaciones.index')],
]);

/**
 * Crea un usuario activo con el rol indicado; los veterinarios reciben un
 * profesional activo para que el controlador no rechace la petición.
 */
function matrizUsuario(string $rol, ?UserFactory $factory = null): User
{
    $usuario = ($factory ?? UserFactory::new())->conRol($rol)->create();

    if ($rol === 'Veterinario') {
        ProfesionalFactory::new()->conUsuario($usuario)->create();
    }

    return $usuario;
}

/**
 * Crea un usuario activo con el rol indicado y SIEMPRE con un profesional activo
 * vinculado. Así `authenticatedProfessional()` de los controladores clínicos no
 * rechaza la petición, y un 403 solo puede provenir de `RoleMiddleware`.
 */
function matrizUsuarioConProfesional(string $rol): User
{
    $usuario = UserFactory::new()->conRol($rol)->create();
    ProfesionalFactory::new()->conUsuario($usuario)->create();

    return $usuario;
}

/**
 * Mensaje con el que aborta `RoleMiddleware`. Los `abort(403)` de los controladores
 * no llevan mensaje y la página de error muestra «Forbidden» en su lugar.
 */
function matrizMensajeDelMiddleware(): string
{
    return 'No tienes permisos para acceder a esta sección.';
}

/**
 * Inicia sesión con `POST /login` y devuelve el id de la sesión resultante.
 */
function matrizIniciarSesion(TestCase $prueba, User $usuario): string
{
    $prueba->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
        ->assertSessionHasNoErrors();

    return session()->getId();
}

/**
 * Hace una petición GET como lo haría el navegador en una petición nueva.
 *
 * En las pruebas la aplicación no se reinicia entre peticiones: el guard conserva
 * al usuario ya cargado y el `Store` de sesión conserva sus atributos en memoria.
 * Se descartan ambos para que la sesión se recupere solo con la cookie enviada y
 * el usuario y su rol se vuelvan a leer de la BD, como en producción.
 */
function matrizGetConSesion(TestCase $prueba, string $idSesion, string $url): TestResponse
{
    app('auth')->forgetGuards();
    app('session.store')->flush();

    return $prueba->withCookie(config('session.cookie'), $idSesion)->get($url);
}

describe('invitados', function (): void {
    foreach (['rutas administrativas', 'rutas de clientes en recepción', 'rutas de citas', 'rutas veterinarias', 'rutas hospitalarias'] as $grupo) {
        it("redirige al login a un invitado en las {$grupo}", function (array $ruta): void {
            [$metodo, $url] = $ruta;

            $this->{$metodo}($url)->assertRedirect(route('login'));
        })->with($grupo);
    }

    it('redirige al login a un invitado que intenta cerrar sesión', function (): void {
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->assertGuest();
    });
});

describe('portal administrativo', function (): void {
    it('rechaza desde el middleware a los roles distintos de Administrador', function (string $rol, array $ruta): void {
        [$metodo, $url] = $ruta;

        $this->actingAs(matrizUsuarioConProfesional($rol))
            ->{$metodo}($url)
            ->assertForbidden()
            ->assertSee(matrizMensajeDelMiddleware());
    })->with(['Recepcionista', 'Veterinario', 'Propietario'])->with('rutas administrativas');

    it('permite al Administrador abrir las vistas administrativas', function (string $nombreRuta): void {
        $this->actingAs(matrizUsuario('Administrador'))
            ->get(route($nombreRuta))
            ->assertOk();
    })->with([
        'portal.dashboard',
        'portal.inventario.index',
        'portal.inventario.reportes',
        'portal.propietarios.index',
        'portal.propietarios.create',
        'portal.mascotas.index',
        'portal.profesionales.index',
        'portal.profesionales.create',
        'portal.bloqueos-agenda.index',
        'portal.bloqueos-agenda.create',
        'portal.especialidades.index',
        'portal.especialidades.create',
        'portal.servicios.index',
        'portal.servicios.create',
        'portal.categorias-servicio.index',
        'portal.categorias-servicio.create',
        'portal.usuarios.index',
        'portal.usuarios.create',
        'portal.ventas.reportes',
        'portal.vacunas.index',
        'portal.configuracion.edit',
    ]);

    it('permite al Administrador abrir las vistas de detalle y edición', function (string $url): void {
        $this->actingAs(matrizUsuario('Administrador'))
            ->get($url)
            ->assertOk();
    })->with([
        'propietarios.show' => [fn (): string => route('portal.propietarios.show', PropietarioFactory::new()->create())],
        'propietarios.edit' => [fn (): string => route('portal.propietarios.edit', PropietarioFactory::new()->create())],
        'propietarios.mascotas.create' => [fn (): string => route('portal.propietarios.mascotas.create', PropietarioFactory::new()->create())],
        'mascotas.show' => [fn (): string => route('portal.mascotas.show', MascotaFactory::new()->conPropietario()->create())],
        'mascotas.edit' => [fn (): string => route('portal.mascotas.edit', MascotaFactory::new()->conPropietario()->create())],
        'bloqueos-agenda.edit' => [fn (): string => route('portal.bloqueos-agenda.edit', BloqueoAgendaFactory::new()->create())],
        'profesionales.show' => [fn (): string => route('portal.profesionales.show', ProfesionalFactory::new()->veterinario()->create())],
        'profesionales.edit' => [fn (): string => route('portal.profesionales.edit', ProfesionalFactory::new()->veterinario()->create())],
        'especialidades.edit' => [fn (): string => route('portal.especialidades.edit', matrizEspecialidad())],
        'servicios.edit' => [fn (): string => route('portal.servicios.edit', ServicioFactory::new()->create())],
        'categorias-servicio.edit' => [fn (): string => route('portal.categorias-servicio.edit', matrizCategoriaServicio())],
        'usuarios.edit' => [fn (): string => route('portal.usuarios.edit', UserFactory::new()->recepcionista()->create())],
    ]);
});

describe('caja y ventas', function (): void {
    it('rechaza desde el middleware a los roles distintos de Administrador y Recepcionista', function (string $rol, array $ruta): void {
        [$metodo, $url] = $ruta;

        $this->actingAs(matrizUsuarioConProfesional($rol))
            ->{$metodo}($url)
            ->assertForbidden()
            ->assertSee(matrizMensajeDelMiddleware());
    })->with(['Veterinario', 'Propietario'])->with('rutas de caja y ventas');

    it('permite abrir la caja, el listado y el formulario de ventas', function (string $rol, string $nombreRuta): void {
        $this->actingAs(matrizUsuario($rol))
            ->get(route($nombreRuta))
            ->assertOk();
    })->with(['Administrador', 'Recepcionista'])->with(['portal.caja.index', 'portal.cajas.index', 'portal.ventas.index', 'portal.ventas.create']);
});

describe('clientes en recepción', function (): void {
    it('rechaza desde el middleware a los roles distintos de Administrador y Recepcionista', function (string $rol, array $ruta): void {
        [$metodo, $url] = $ruta;

        $this->actingAs(matrizUsuarioConProfesional($rol))
            ->{$metodo}($url)
            ->assertForbidden()
            ->assertSee(matrizMensajeDelMiddleware());
    })->with(['Veterinario', 'Propietario'])->with('rutas de clientes en recepción');

    it('permite a la Recepcionista abrir el directorio, las altas y las fichas de clientes', function (string $url): void {
        $this->actingAs(matrizUsuario('Recepcionista'))
            ->get($url)
            ->assertOk();
    })->with([
        'propietarios.index' => [fn (): string => route('portal.propietarios.index')],
        'propietarios.create' => [fn (): string => route('portal.propietarios.create')],
        'propietarios.show' => [fn (): string => route('portal.propietarios.show', PropietarioFactory::new()->create())],
        'propietarios.mascotas.create' => [fn (): string => route('portal.propietarios.mascotas.create', PropietarioFactory::new()->create())],
        'mascotas.index' => [fn (): string => route('portal.mascotas.index')],
        'mascotas.show' => [fn (): string => route('portal.mascotas.show', MascotaFactory::new()->conPropietario()->create())],
    ]);

    it('deja pasar a la Recepcionista hasta la validación de las altas', function (string $url, string $campoObligatorio): void {
        $this->actingAs(matrizUsuario('Recepcionista'))
            ->post($url)
            ->assertRedirect()
            ->assertSessionHasErrors($campoObligatorio);
    })->with([
        'propietarios.store' => [fn (): string => route('portal.propietarios.store'), 'nombre'],
        'propietarios.mascotas.store' => [fn (): string => route('portal.propietarios.mascotas.store', PropietarioFactory::new()->create()), 'nombre'],
    ]);

    it('permite abrir la elección del duplicado y la vista previa de la fusión', function (string $rol, string $url): void {
        $this->actingAs(matrizUsuario($rol))
            ->get($url)
            ->assertOk();
    })->with(['Administrador', 'Recepcionista'])->with([
        'propietarios.fusion.create' => [fn (): string => route('portal.propietarios.fusion.create', PropietarioFactory::new()->create())],
        'propietarios.fusion.preview' => [fn (): string => route('portal.propietarios.fusion.preview', PropietarioFactory::new()->count(2)->create()->all())],
        'mascotas.fusion.create' => [fn (): string => route('portal.mascotas.fusion.create', MascotaFactory::new()->conPropietario()->create())],
        'mascotas.fusion.preview' => [fn (): string => route('portal.mascotas.fusion.preview', matrizMascotasDuplicadas())],
    ]);

    it('deja pasar hasta la validación la confirmación de la fusión sin fusionar', function (string $rol, string $nombreRuta, array $par): void {
        [$conservado, $duplicado] = $par;

        $this->actingAs(matrizUsuario($rol))
            ->post(route($nombreRuta, [$conservado, $duplicado]))
            ->assertRedirect()
            ->assertSessionHasErrors(['confirmacion', 'palabra_confirmacion', 'huella']);

        expect($duplicado->fresh()->fusionado_en_id)->toBeNull();
    })->with(['Administrador', 'Recepcionista'])->with([
        'propietarios.fusion.store' => ['portal.propietarios.fusion.store', fn (): array => PropietarioFactory::new()->count(2)->create()->all()],
        'mascotas.fusion.store' => ['portal.mascotas.fusion.store', fn (): array => matrizMascotasDuplicadas()],
    ]);
});

describe('citas', function (): void {
    it('rechaza desde el middleware a los roles distintos de Administrador y Recepcionista', function (string $rol, array $ruta): void {
        [$metodo, $url] = $ruta;

        $this->actingAs(matrizUsuarioConProfesional($rol))
            ->{$metodo}($url)
            ->assertForbidden()
            ->assertSee(matrizMensajeDelMiddleware());
    })->with(['Veterinario', 'Propietario'])->with('rutas de citas');

    it('permite abrir la agenda y el formulario de citas', function (string $rol, string $nombreRuta): void {
        $this->actingAs(matrizUsuario($rol))
            ->get(route($nombreRuta))
            ->assertOk();
    })->with(['Administrador', 'Recepcionista'])->with(['portal.citas.index', 'portal.citas.create']);

    it('deja pasar hasta la validación la consulta de horarios disponibles', function (string $rol): void {
        $this->actingAs(matrizUsuario($rol))
            ->getJson(route('portal.citas.horarios-disponibles'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['profesional_id', 'fecha', 'servicios']);
    })->with(['Administrador', 'Recepcionista']);

    it('permite a la Recepcionista cancelar una cita pendiente', function (): void {
        $cita = CitaFactory::new()->create();

        $this->actingAs(matrizUsuario('Recepcionista'))
            ->patch(route('portal.citas.cancelar', $cita))
            ->assertRedirect(route('portal.citas.index'));

        expect($cita->fresh()->estado)->toBe('cancelada');
    });

    it('permite confirmar, abrir la reprogramación y marcar la inasistencia', function (string $rol): void {
        $usuario = matrizUsuario($rol);
        $futura = CitaFactory::new()->create();
        $iniciada = CitaFactory::new()->enCurso()->create();

        $this->actingAs($usuario)
            ->patch(route('portal.citas.confirmar', $futura))
            ->assertRedirect(route('portal.citas.index'));
        $this->actingAs($usuario)
            ->get(route('portal.citas.reprogramar', $futura))
            ->assertOk();
        $this->actingAs($usuario)
            ->patch(route('portal.citas.no-asistio', $iniciada))
            ->assertRedirect(route('portal.citas.index'));

        expect($futura->fresh()->estado)->toBe('confirmada')
            ->and($iniciada->fresh()->estado)->toBe('no_asistio');
    })->with(['Administrador', 'Recepcionista']);
});

describe('atenciones y expedientes', function (): void {
    it('rechaza desde el middleware a los roles distintos de Veterinario', function (string $rol, array $ruta): void {
        [$metodo, $url] = $ruta;

        $this->actingAs(matrizUsuarioConProfesional($rol))
            ->{$metodo}($url)
            ->assertForbidden()
            ->assertSee(matrizMensajeDelMiddleware());
    })->with(['Administrador', 'Recepcionista', 'Propietario'])->with('rutas veterinarias');

    it('permite al Veterinario con profesional activo abrir su agenda clínica', function (): void {
        $this->actingAs(matrizUsuario('Veterinario'))
            ->get(route('portal.atenciones.index'))
            ->assertOk();
    });
});

describe('hospitalizaciones, cirugías y espacios', function (): void {
    it('rechaza desde el middleware a los roles distintos de Administrador y Veterinario', function (string $rol, array $ruta): void {
        [$metodo, $url] = $ruta;

        $this->actingAs(matrizUsuarioConProfesional($rol))
            ->{$metodo}($url)
            ->assertForbidden()
            ->assertSee(matrizMensajeDelMiddleware());
    })->with(['Recepcionista', 'Propietario'])->with('rutas hospitalarias');

    it('permite abrir el tablero hospitalario', function (string $rol): void {
        $this->actingAs(matrizUsuario($rol))
            ->get(route('portal.hospitalizaciones.index'))
            ->assertOk();
    })->with(['Administrador', 'Veterinario']);
});

describe('usuarios y roles inactivos', function (): void {
    it('rechaza con 403 a un usuario inactivo aunque su rol tenga acceso', function (string $rol, string $url): void {
        $usuario = matrizUsuario($rol, UserFactory::new()->inactivo());

        $this->actingAs($usuario)->get($url)->assertForbidden();
    })->with('grupo con rol permitido');

    it('rechaza con 403 a un usuario cuyo rol está desactivado', function (string $rol, string $url): void {
        $usuario = matrizUsuario($rol);
        $usuario->role->update(['activo' => false]);

        $this->actingAs($usuario->fresh())->get($url)->assertForbidden();
    })->with('grupo con rol permitido');

    it('rechaza con 403 la siguiente petición cuando el rol se desactiva a mitad de sesión', function (string $rol, string $url): void {
        $usuario = matrizUsuario($rol);
        $idSesion = matrizIniciarSesion($this, $usuario);

        matrizGetConSesion($this, $idSesion, $url)->assertOk();

        Role::query()->whereKey($usuario->role_id)->update(['activo' => false]);

        matrizGetConSesion($this, $idSesion, $url)
            ->assertForbidden()
            ->assertSee(matrizMensajeDelMiddleware());
    })->with('grupo con rol permitido');

    it('rechaza con 403 la siguiente petición cuando el usuario se desactiva a mitad de sesión', function (string $rol, string $url): void {
        $usuario = matrizUsuario($rol);
        $idSesion = matrizIniciarSesion($this, $usuario);

        matrizGetConSesion($this, $idSesion, $url)->assertOk();

        User::query()->whereKey($usuario->id)->update(['estado' => 'inactivo']);

        matrizGetConSesion($this, $idSesion, $url)
            ->assertForbidden()
            ->assertSee(matrizMensajeDelMiddleware());
    })->with('grupo con rol permitido');

    it('autentica las peticiones posteriores al login solo mediante la cookie de sesión', function (): void {
        $idSesion = matrizIniciarSesion($this, matrizUsuario('Administrador'));

        matrizGetConSesion($this, $idSesion, route('portal.dashboard'))->assertOk();
        matrizGetConSesion($this, 'sesion-inexistente', route('portal.dashboard'))->assertRedirect(route('login'));
    });
});

describe('inicio de sesión', function (): void {
    it('rechaza el login de un usuario inactivo sin autenticarlo', function (): void {
        $usuario = UserFactory::new()->administrador()->inactivo()->create();

        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.']);

        $this->assertGuest();
    });

    it('rechaza el login de un usuario activo cuyo rol está desactivado', function (): void {
        $usuario = UserFactory::new()->administrador()->create();
        $usuario->role->update(['activo' => false]);

        $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.']);

        $this->assertGuest();
    });
});

describe('asignación masiva al actualizar un profesional (H-8)', function (): void {
    it('conserva el rol Veterinario del usuario vinculado aunque se envíen role_id y estado', function (): void {
        $administrador = matrizUsuario('Administrador');
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $usuarioVinculado = $profesional->user;
        $rolVeterinario = $usuarioVinculado->role_id;

        $horarios = collect(range(1, 7))
            ->mapWithKeys(fn (int $dia): array => [$dia => ['activo' => '0', 'hora_inicio' => null, 'hora_fin' => null]])
            ->all();

        $this->actingAs($administrador)
            ->put(route('portal.profesionales.update', $profesional), [
                'nombre' => 'Laura',
                'apellido' => 'Méndez',
                'estado' => 'activo',
                'usuario_email' => $usuarioVinculado->email,
                'horarios' => $horarios,
                'role_id' => $administrador->role_id,
                'user_id' => $administrador->id,
            ])
            ->assertRedirect(route('portal.profesionales.show', $profesional))
            ->assertSessionHasNoErrors();

        expect($usuarioVinculado->fresh()->role_id)->toBe($rolVeterinario)
            ->and($usuarioVinculado->fresh()->estado)->toBe('activo')
            ->and($profesional->fresh()->user_id)->toBe($usuarioVinculado->id)
            ->and($profesional->fresh()->nombre)->toBe('Laura');
    });
});
