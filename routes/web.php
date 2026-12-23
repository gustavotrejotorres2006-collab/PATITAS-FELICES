<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Auth\RecuperarContrasenaController;
use App\Http\Controllers\Auth\RegistroClienteController;
use App\Http\Controllers\Auth\VerificacionCorreoController;
use App\Http\Controllers\Cliente\AccesoController;
use App\Http\Controllers\Cliente\AltaController;
use App\Http\Controllers\Cliente\CarritoController;
use App\Http\Controllers\Cliente\CitaController as ClienteCitaController;
use App\Http\Controllers\Cliente\InicioController;
use App\Http\Controllers\Cliente\MascotaController as ClienteMascotaController;
use App\Http\Controllers\Cliente\PedidoController as ClientePedidoController;
use App\Http\Controllers\Cliente\TiendaController;
use App\Http\Controllers\Cliente\VinculacionController as ClienteVinculacionController;
use App\Http\Controllers\Portal\AgendaClienteController;
use App\Http\Controllers\Portal\AtencionController;
use App\Http\Controllers\Portal\BloqueoAgendaController;
use App\Http\Controllers\Portal\CajaController;
use App\Http\Controllers\Portal\CatalogoVacunaController;
use App\Http\Controllers\Portal\CategoriaServicioController;
use App\Http\Controllers\Portal\CitaController;
use App\Http\Controllers\Portal\CompraController;
use App\Http\Controllers\Portal\ConfiguracionClinicaController;
use App\Http\Controllers\Portal\CuentaClienteController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\DevolucionController;
use App\Http\Controllers\Portal\DevolucionPedidoController;
use App\Http\Controllers\Portal\EspecialidadController;
use App\Http\Controllers\Portal\FusionMascotaController;
use App\Http\Controllers\Portal\FusionPropietarioController;
use App\Http\Controllers\Portal\HospitalizacionController;
use App\Http\Controllers\Portal\InventarioController;
use App\Http\Controllers\Portal\MascotaController;
use App\Http\Controllers\Portal\PedidoController as PortalPedidoController;
use App\Http\Controllers\Portal\ProductoController;
use App\Http\Controllers\Portal\ProfesionalController;
use App\Http\Controllers\Portal\PropietarioController;
use App\Http\Controllers\Portal\ProveedorController;
use App\Http\Controllers\Portal\ReporteVentasController;
use App\Http\Controllers\Portal\ServicioController;
use App\Http\Controllers\Portal\SolicitudVinculacionController;
use App\Http\Controllers\Portal\UsuarioController;
use App\Http\Controllers\Portal\VentaController;
use App\Http\Controllers\Portal\VinculacionPropietarioController;
use App\Http\Controllers\Portal\VistaPreviaTiendaController;
use App\Http\Controllers\PreguntasFrecuentesController;
use App\Http\Controllers\SitioPublicoController;
use App\Http\Controllers\WebhookMercadoPagoController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/mercado-pago', WebhookMercadoPagoController::class)
    ->middleware('throttle:mp-webhook')
    ->name('webhooks.mercado-pago');

Route::get('/', function () {
    return view('public.home');
})->name('home');

Route::get('/preguntas-frecuentes', PreguntasFrecuentesController::class)
    ->middleware('throttle:60,1')
    ->name('preguntas-frecuentes');

Route::view('/aviso-de-privacidad', 'public.legal.privacidad')->name('legal.privacidad');
Route::view('/terminos-y-condiciones', 'public.legal.terminos')->name('legal.terminos');

/*
 * Archivos para buscadores y herramientas de IA. robots.txt es estático (public/).
 */
Route::get('/sitemap.xml', [SitioPublicoController::class, 'sitemap'])->name('sitemap');
Route::get('/llms.txt', [SitioPublicoController::class, 'llms'])->name('llms');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:login')
        ->name('login.store');

    Route::get('/auth/google', [GoogleController::class, 'redirect'])
        ->middleware('throttle:login-google')
        ->name('auth.google.redirect');

    /*
     * El correo de Google ya tiene una cuenta sin verificar: el cliente elige
     * entre demostrar que es suya o empezar una nueva.
     */
    Route::get('/login/cuenta-existente', [GoogleController::class, 'conflicto'])->name('auth.google.conflicto');
    Route::middleware('throttle:google-conflicto')->group(function (): void {
        Route::post('/login/cuenta-existente/contrasena', [GoogleController::class, 'conflictoContrasena'])
            ->name('auth.google.conflicto.contrasena');
        Route::post('/login/cuenta-existente/nueva', [GoogleController::class, 'conflictoNueva'])
            ->name('auth.google.conflicto.nueva');
    });

    /*
     * Registro propio de clientes con correo y contraseña, y recuperación de
     * la contraseña por correo (solo cuentas de Propietario).
     */
    Route::get('/registro', [RegistroClienteController::class, 'create'])->name('registro');
    Route::post('/registro', [RegistroClienteController::class, 'store'])
        ->middleware('throttle:registro')
        ->name('registro.store');

    Route::get('/recuperar-contrasena', [RecuperarContrasenaController::class, 'create'])->name('password.request');
    Route::post('/recuperar-contrasena', [RecuperarContrasenaController::class, 'store'])
        ->middleware('throttle:recuperar-contrasena')
        ->name('password.email');
    Route::get('/restablecer-contrasena/{token}', [RecuperarContrasenaController::class, 'edit'])->name('password.reset');
    Route::post('/restablecer-contrasena', [RecuperarContrasenaController::class, 'update'])
        ->middleware('throttle:restablecer-contrasena')
        ->name('password.update');
});

/*
 * Respuesta de Google, sin `guest`: también completa la vinculación que pide
 * una cuenta con sesión iniciada. Con sesión y sin vinculación en curso,
 * redirige al inicio de la cuenta.
 */
Route::get('/auth/google/callback', [GoogleController::class, 'callback'])
    ->middleware('throttle:login-google')
    ->name('auth.google.callback');

/*
 * Verificación del correo de las cuentas de cliente (`MustVerifyEmail`).
 */
Route::middleware('auth')->prefix('correo/verificar')->group(function (): void {
    Route::get('/', [VerificacionCorreoController::class, 'aviso'])->name('verification.notice');
    Route::get('/{id}/{hash}', [VerificacionCorreoController::class, 'verificar'])
        ->middleware(['signed', 'throttle:verificacion-correo'])
        ->name('verification.verify');
    Route::post('/reenviar', [VerificacionCorreoController::class, 'reenviar'])
        ->middleware('throttle:reenvio-verificacion')
        ->name('verification.send');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::get('/productos', [VistaPreviaTiendaController::class, 'redirigir'])
    ->middleware('auth')
    ->name('productos');

/*
 * Vista previa de la tienda, solo de lectura, para todo el personal.
 */
Route::middleware(['auth', 'role:Administrador,Recepcionista,Veterinario'])
    ->prefix('portal/tienda')
    ->name('portal.tienda.')
    ->group(function (): void {
        Route::get('/', [VistaPreviaTiendaController::class, 'index'])->name('index');
        Route::get('{producto}', [VistaPreviaTiendaController::class, 'show'])
            ->whereNumber('producto')
            ->name('show');
    });

/*
 * Portal de propietarios (cuentas de cliente con rol Propietario).
 * `correo.verificado` lleva a `verification.notice` a las cuentas con el
 * correo sin verificar, solo si la clínica puede enviar el enlace.
 */
Route::middleware(['auth', 'role:Propietario', 'correo.verificado'])
    ->prefix('mi-cuenta')
    ->name('cliente.')
    ->group(function (): void {
        Route::get('/', InicioController::class)->name('inicio');

        Route::get('acceso', [AccesoController::class, 'show'])->name('acceso.show');
        Route::middleware('throttle:cliente-acceso')->group(function (): void {
            Route::post('acceso/google', [GoogleController::class, 'vincular'])->name('acceso.google.vincular');
            Route::delete('acceso/google', [AccesoController::class, 'desvincular'])->name('acceso.google.desvincular');
            Route::put('acceso/contrasena', [AccesoController::class, 'crearContrasena'])->name('acceso.contrasena.crear');
        });

        Route::get('mascotas', [ClienteMascotaController::class, 'index'])->name('mascotas.index');
        Route::get('mascotas/create', [ClienteMascotaController::class, 'create'])->name('mascotas.create');
        Route::get('mascotas/{mascota}', [ClienteMascotaController::class, 'show'])
            ->whereNumber('mascota')
            ->name('mascotas.show');
        Route::get('citas/create', [ClienteCitaController::class, 'create'])->name('citas.create');
        Route::get('citas/horarios', [ClienteCitaController::class, 'horarios'])
            ->middleware('throttle:agenda-horarios')
            ->name('citas.horarios');
        Route::get('citas', [ClienteCitaController::class, 'index'])->name('citas.index');
        Route::get('citas/{cita}', [ClienteCitaController::class, 'show'])
            ->whereNumber('cita')
            ->name('citas.show');
        Route::get('pagos/retorno', [ClienteCitaController::class, 'retorno'])
            ->middleware('throttle:cliente-pago-retorno')
            ->name('pagos.retorno');
        Route::get('alta', [AltaController::class, 'create'])->name('alta.create');
        Route::get('tienda', [TiendaController::class, 'index'])->name('tienda.index');
        Route::get('tienda/{producto}', [TiendaController::class, 'show'])
            ->whereNumber('producto')
            ->name('tienda.show');
        Route::get('carrito', [CarritoController::class, 'index'])->name('carrito.index');
        Route::get('pedidos', [ClientePedidoController::class, 'index'])->name('pedidos.index');
        Route::get('pedidos/{pedido}', [ClientePedidoController::class, 'show'])
            ->whereNumber('pedido')
            ->name('pedidos.show');

        Route::middleware('throttle:cliente-pago')->group(function (): void {
            Route::post('citas', [ClienteCitaController::class, 'store'])->name('citas.store');
            Route::patch('citas/{cita}/cancelar', [ClienteCitaController::class, 'cancelar'])
                ->whereNumber('cita')
                ->name('citas.cancelar');
            Route::post('pedidos', [ClientePedidoController::class, 'store'])->name('pedidos.store');
            Route::post('pedidos/{pedido}/pagar', [ClientePedidoController::class, 'pagar'])
                ->whereNumber('pedido')
                ->name('pedidos.pagar');
        });

        Route::middleware('throttle:cliente-escritura')->group(function (): void {
            Route::post('carrito', [CarritoController::class, 'store'])->name('carrito.store');
            Route::put('carrito/{producto}', [CarritoController::class, 'update'])
                ->whereNumber('producto')
                ->name('carrito.update');
            Route::delete('carrito/{producto}', [CarritoController::class, 'destroy'])
                ->whereNumber('producto')
                ->name('carrito.destroy');
            Route::post('mascotas', [ClienteMascotaController::class, 'store'])->name('mascotas.store');
            Route::post('alta', [AltaController::class, 'store'])->name('alta.store');
            Route::post('vinculacion', [ClienteVinculacionController::class, 'store'])->name('vinculacion.solicitar');
        });
    });

Route::middleware(['auth', 'role:Administrador'])
    ->prefix('portal')
    ->name('portal.')
    ->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::get('inventario', [InventarioController::class, 'index'])->name('inventario.index');
        Route::post('inventario/productos', [InventarioController::class, 'storeProduct'])->name('inventario.productos.store');
        Route::get('inventario/productos/{producto}/edit', [ProductoController::class, 'edit'])->name('inventario.productos.edit');
        Route::put('inventario/productos/{producto}', [ProductoController::class, 'update'])->name('inventario.productos.update');
        Route::patch('inventario/productos/{producto}/estado', [ProductoController::class, 'cambiarEstado'])->name('inventario.productos.estado');
        Route::get('inventario/productos/{producto}/kardex', [ProductoController::class, 'kardex'])->name('inventario.productos.kardex');
        Route::get('inventario/proveedores', [ProveedorController::class, 'index'])->name('inventario.proveedores.index');
        Route::post('inventario/proveedores', [InventarioController::class, 'storeProvider'])->name('inventario.proveedores.store');
        Route::get('inventario/proveedores/{proveedor}/edit', [ProveedorController::class, 'edit'])->name('inventario.proveedores.edit');
        Route::put('inventario/proveedores/{proveedor}', [ProveedorController::class, 'update'])->name('inventario.proveedores.update');
        Route::patch('inventario/proveedores/{proveedor}/estado', [ProveedorController::class, 'cambiarEstado'])->name('inventario.proveedores.estado');
        Route::get('inventario/compras', [CompraController::class, 'index'])->name('inventario.compras.index');
        Route::get('inventario/compras/create', [CompraController::class, 'create'])->name('inventario.compras.create');
        Route::post('inventario/compras', [CompraController::class, 'store'])->name('inventario.compras.store');
        Route::get('inventario/compras/{compra}', [CompraController::class, 'show'])->name('inventario.compras.show');
        Route::post('inventario/consumos', [InventarioController::class, 'storeConsumption'])->name('inventario.consumos.store');
        Route::get('inventario/reportes', [InventarioController::class, 'report'])->name('inventario.reportes');

        Route::get('ventas/reportes', [ReporteVentasController::class, 'index'])->name('ventas.reportes');
        Route::get('ventas/reportes/exportar', [ReporteVentasController::class, 'exportar'])->name('ventas.reportes.exportar');

        Route::resource('propietarios', PropietarioController::class)->only(['edit', 'update']);
        Route::get('propietarios/{propietario}/vinculacion', [VinculacionPropietarioController::class, 'create'])
            ->middleware('throttle:vinculacion-consulta')
            ->name('propietarios.vinculacion.create');
        Route::get('vinculaciones/solicitudes', [SolicitudVinculacionController::class, 'index'])
            ->middleware('throttle:vinculacion-consulta')
            ->name('vinculaciones.solicitudes');
        Route::middleware('throttle:vinculacion-escritura')->group(function (): void {
            Route::post('propietarios/{propietario}/vinculaciones', [VinculacionPropietarioController::class, 'store'])
                ->name('propietarios.vinculaciones.store');
            Route::post('vinculaciones/{vinculacion}/revertir', [VinculacionPropietarioController::class, 'revert'])
                ->name('vinculaciones.revertir');
            Route::post('vinculaciones/{vinculacion}/confirmar', [SolicitudVinculacionController::class, 'confirmar'])
                ->whereNumber('vinculacion')
                ->name('vinculaciones.confirmar');
            Route::post('vinculaciones/{vinculacion}/rechazar', [SolicitudVinculacionController::class, 'rechazar'])
                ->whereNumber('vinculacion')
                ->name('vinculaciones.rechazar');
            Route::patch('cuentas-cliente/{cuenta}/estado', [CuentaClienteController::class, 'cambiarEstado'])
                ->whereNumber('cuenta')
                ->name('cuentas-cliente.estado');
        });
        Route::resource('mascotas', MascotaController::class)->only(['edit', 'update']);
        Route::resource('profesionales', ProfesionalController::class)
            ->except(['destroy'])
            ->parameters(['profesionales' => 'profesional']);
        Route::resource('bloqueos-agenda', BloqueoAgendaController::class)
            ->except(['show'])
            ->parameters(['bloqueos-agenda' => 'bloqueo']);
        Route::resource('especialidades', EspecialidadController::class)
            ->except(['show', 'destroy'])
            ->parameters(['especialidades' => 'especialidad']);
        Route::resource('categorias-servicio', CategoriaServicioController::class)
            ->except(['show', 'destroy'])
            ->parameters(['categorias-servicio' => 'categoria']);
        Route::resource('servicios', ServicioController::class)
            ->except(['show', 'destroy']);
        Route::get('vacunas', [CatalogoVacunaController::class, 'index'])->name('vacunas.index');
        Route::patch('vacunas/{vacuna}', [CatalogoVacunaController::class, 'update'])
            ->whereNumber('vacuna')
            ->name('vacunas.update');
        Route::resource('usuarios', UsuarioController::class)
            ->except(['show', 'destroy'])
            ->parameters(['usuarios' => 'usuario']);
        Route::patch('usuarios/{usuario}/estado', [UsuarioController::class, 'cambiarEstado'])
            ->name('usuarios.estado');

        Route::get('configuracion', [ConfiguracionClinicaController::class, 'edit'])->name('configuracion.edit');
        Route::put('configuracion', [ConfiguracionClinicaController::class, 'update'])->name('configuracion.update');
    });

Route::middleware(['auth', 'role:Administrador,Recepcionista'])
    ->prefix('portal')
    ->name('portal.')
    ->group(function (): void {
        Route::get('pedidos', [PortalPedidoController::class, 'index'])->name('pedidos.index');
        Route::get('pedidos/{pedido}', [PortalPedidoController::class, 'show'])
            ->whereNumber('pedido')
            ->name('pedidos.show');
        Route::get('pedidos/{pedido}/devoluciones/create', [DevolucionPedidoController::class, 'create'])
            ->whereNumber('pedido')
            ->name('pedidos.devoluciones.create');
        Route::middleware('throttle:comercial-escritura')->group(function (): void {
            Route::post('pedidos/{pedido}/devoluciones', [DevolucionPedidoController::class, 'store'])
                ->whereNumber('pedido')
                ->name('pedidos.devoluciones.store');
            Route::patch('pedidos/{pedido}/devoluciones/{solicitud}/comprobar', [DevolucionPedidoController::class, 'comprobar'])
                ->whereNumber(['pedido', 'solicitud'])
                ->name('pedidos.devoluciones.comprobar');
            Route::patch('pedidos/{pedido}/devoluciones/{solicitud}/resolver', [DevolucionPedidoController::class, 'resolver'])
                ->middleware('role:Administrador')
                ->whereNumber(['pedido', 'solicitud'])
                ->name('pedidos.devoluciones.resolver');
            Route::patch('pedidos/{pedido}/listo', [PortalPedidoController::class, 'marcarListo'])
                ->whereNumber('pedido')
                ->name('pedidos.listo');
            Route::patch('pedidos/{pedido}/entregar', [PortalPedidoController::class, 'entregar'])
                ->whereNumber('pedido')
                ->name('pedidos.entregar');
            Route::patch('pedidos/{pedido}/cancelar', [PortalPedidoController::class, 'cancelar'])
                ->whereNumber('pedido')
                ->name('pedidos.cancelar');
        });
        Route::middleware('throttle:agenda-clientes')->group(function (): void {
            Route::get('citas/propietarios/buscar', [AgendaClienteController::class, 'buscarPropietarios'])
                ->name('citas.propietarios.buscar');
            Route::get('citas/propietarios/{propietario}/mascotas', [AgendaClienteController::class, 'mascotas'])
                ->name('citas.propietarios.mascotas');
        });

        Route::get('citas/horarios-disponibles', [AgendaClienteController::class, 'horariosDisponibles'])
            ->middleware('throttle:agenda-horarios')
            ->name('citas.horarios-disponibles');

        Route::resource('propietarios', PropietarioController::class)
            ->only(['index', 'create', 'store', 'show']);
        Route::resource('mascotas', MascotaController::class)->only(['index', 'show']);
        Route::patch('mascotas/{mascota}/validar', [MascotaController::class, 'validar'])
            ->whereNumber('mascota')
            ->name('mascotas.validar');
        Route::middleware('throttle:fusion-consulta')->group(function (): void {
            Route::get('propietarios/{propietario}/fusion', [FusionPropietarioController::class, 'create'])
                ->whereNumber('propietario')
                ->name('propietarios.fusion.create');
            Route::get('propietarios/{propietario}/fusion/{duplicado}', [FusionPropietarioController::class, 'preview'])
                ->whereNumber(['propietario', 'duplicado'])
                ->name('propietarios.fusion.preview');
            Route::get('mascotas/{mascota}/fusion', [FusionMascotaController::class, 'create'])
                ->whereNumber('mascota')
                ->name('mascotas.fusion.create');
            Route::get('mascotas/{mascota}/fusion/{duplicado}', [FusionMascotaController::class, 'preview'])
                ->whereNumber(['mascota', 'duplicado'])
                ->name('mascotas.fusion.preview');
        });
        Route::middleware('throttle:fusion-escritura')->group(function (): void {
            Route::post('propietarios/{propietario}/fusion/{duplicado}', [FusionPropietarioController::class, 'store'])
                ->whereNumber(['propietario', 'duplicado'])
                ->name('propietarios.fusion.store');
            Route::post('mascotas/{mascota}/fusion/{duplicado}', [FusionMascotaController::class, 'store'])
                ->whereNumber(['mascota', 'duplicado'])
                ->name('mascotas.fusion.store');
        });
        Route::get('propietarios/{propietario}/mascotas/create', [MascotaController::class, 'create'])
            ->name('propietarios.mascotas.create');
        Route::post('propietarios/{propietario}/mascotas', [MascotaController::class, 'store'])
            ->name('propietarios.mascotas.store');

        Route::resource('citas', CitaController::class)
            ->only(['index', 'create', 'store']);
        Route::patch('citas/{cita}/cancelar', [CitaController::class, 'cancel'])
            ->name('citas.cancelar');
        Route::patch('citas/{cita}/confirmar', [CitaController::class, 'confirm'])
            ->name('citas.confirmar');
        Route::get('citas/{cita}/reprogramar', [CitaController::class, 'editSchedule'])
            ->name('citas.reprogramar');
        Route::patch('citas/{cita}/reprogramar', [CitaController::class, 'reschedule'])
            ->name('citas.reprogramar.update');
        Route::patch('citas/{cita}/no-asistio', [CitaController::class, 'markNoShow'])
            ->name('citas.no-asistio');

        Route::get('caja', [CajaController::class, 'index'])->name('caja.index');
        Route::get('caja/{caja}/cierre', [CajaController::class, 'cierre'])
            ->whereNumber('caja')
            ->name('caja.cierre');
        Route::middleware('throttle:comercial-escritura')->group(function (): void {
            Route::post('caja/abrir', [CajaController::class, 'abrir'])->name('caja.abrir');
            Route::post('caja/{caja}/movimientos', [CajaController::class, 'storeMovimiento'])
                ->whereNumber('caja')
                ->name('caja.movimientos.store');
            Route::post('caja/{caja}/cerrar', [CajaController::class, 'cerrar'])
                ->whereNumber('caja')
                ->name('caja.cerrar');
            Route::post('ventas', [VentaController::class, 'store'])->name('ventas.store');
            Route::post('ventas/{venta}/devoluciones', [DevolucionController::class, 'store'])
                ->whereNumber('venta')
                ->name('ventas.devoluciones.store');
        });
        Route::get('cajas', [CajaController::class, 'historial'])->name('cajas.index');
        Route::get('cajas/{caja}', [CajaController::class, 'show'])
            ->whereNumber('caja')
            ->name('cajas.show');

        Route::get('ventas', [VentaController::class, 'index'])->name('ventas.index');
        Route::get('ventas/create', [VentaController::class, 'create'])->name('ventas.create');
        Route::get('ventas/{venta}', [VentaController::class, 'show'])
            ->whereNumber('venta')
            ->name('ventas.show');
        Route::get('ventas/{venta}/devoluciones/create', [DevolucionController::class, 'create'])
            ->whereNumber('venta')
            ->name('ventas.devoluciones.create');
        Route::get('ventas/propietarios/{propietario}/referencias', [VentaController::class, 'referencias'])
            ->middleware('throttle:agenda-clientes')
            ->whereNumber('propietario')
            ->name('ventas.propietarios.referencias');
    });

Route::middleware(['auth', 'role:Administrador'])
    ->prefix('portal')
    ->name('portal.')
    ->group(function (): void {
        Route::patch('pedidos/{pedido}/reembolsar', [PortalPedidoController::class, 'reembolsar'])
            ->middleware('throttle:comercial-escritura')
            ->whereNumber('pedido')
            ->name('pedidos.reembolsar');
    });

Route::middleware(['auth', 'role:Veterinario'])
    ->prefix('portal')
    ->name('portal.')
    ->group(function (): void {
        Route::get('atenciones', [AtencionController::class, 'index'])->name('atenciones.index');
        Route::get('atenciones/{cita}/create', [AtencionController::class, 'create'])->name('atenciones.create');
        Route::post('atenciones/{cita}', [AtencionController::class, 'store'])->name('atenciones.store');
        Route::get('expedientes', [AtencionController::class, 'expedientes'])->name('atenciones.expedientes');
        Route::get('expedientes/{atencion}', [AtencionController::class, 'show'])->name('atenciones.show');
        Route::post('expedientes/{atencion}/notas', [AtencionController::class, 'storeNote'])->name('atenciones.notas.store');
        Route::post('expedientes/{atencion}/cerrar', [AtencionController::class, 'close'])->name('atenciones.cerrar');
        Route::post('expedientes/{atencion}/alergias', [AtencionController::class, 'storeAllergy'])->name('atenciones.alergias.store');
        Route::post('expedientes/{atencion}/alergias/{alergia}/desactivar', [AtencionController::class, 'deactivateAllergy'])->name('atenciones.alergias.desactivar');
    });

Route::middleware(['auth', 'role:Administrador,Veterinario'])
    ->prefix('portal')
    ->name('portal.')
    ->group(function (): void {
        Route::get('hospitalizaciones', [HospitalizacionController::class, 'index'])
            ->name('hospitalizaciones.index');
        Route::post('hospitalizaciones', [HospitalizacionController::class, 'storeHospitalization'])
            ->name('hospitalizaciones.store');
        Route::post('hospitalizaciones/{hospitalizacion}/monitoreos', [HospitalizacionController::class, 'storeMonitoring'])
            ->name('hospitalizaciones.monitoreos.store');
        Route::post('hospitalizaciones/{hospitalizacion}/alta', [HospitalizacionController::class, 'discharge'])
            ->name('hospitalizaciones.alta');
        Route::post('cirugias', [HospitalizacionController::class, 'storeSurgery'])
            ->name('cirugias.store');
        Route::post('cirugias/{cirugia}/completar', [HospitalizacionController::class, 'completeSurgery'])
            ->name('cirugias.completar');
        Route::post('cirugias/{cirugia}/cancelar', [HospitalizacionController::class, 'cancelSurgery'])
            ->name('cirugias.cancelar');
        Route::get('cirugias/{cirugia}/reprogramar', [HospitalizacionController::class, 'editSurgerySchedule'])
            ->name('cirugias.reprogramar');
        Route::post('cirugias/{cirugia}/reprogramar', [HospitalizacionController::class, 'rescheduleSurgery'])
            ->name('cirugias.reprogramar.update');
        Route::post('espacios-clinicos', [HospitalizacionController::class, 'storeSpace'])
            ->name('espacios.store');
        Route::post('espacios-clinicos/{espacio}/desinfectar', [HospitalizacionController::class, 'disinfect'])
            ->name('espacios.desinfectar');
    });

/*
 * Direcciones inexistentes: pasar por el grupo `web` carga la sesión, así la
 * página 404 ofrece volver al portal o a la cuenta en lugar de «Iniciar sesión».
 * Se descarta la ruta para que la sesión no guarde esta dirección como página
 * anterior (la usa `back()`), por ejemplo cuando falta una imagen.
 */
Route::fallback(function (Request $request): never {
    $request->setRouteResolver(fn (): null => null);

    abort(404);
});
