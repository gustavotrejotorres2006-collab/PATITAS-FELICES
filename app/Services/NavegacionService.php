<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Enlaces de navegación del portal del personal y de /mi-cuenta.
 *
 * Es la única fuente de los menús: el sidebar flotante de escritorio, la barra
 * inferior flotante del móvil y el panel «Menú» leen de aquí, así que un acceso
 * nuevo se agrega en un solo lugar. Los enlaces de cada rol reflejan los
 * middleware `role:` de `routes/web.php`; el Superadministrador hereda los del
 * Administrador (`User::esAdministrador()`).
 *
 * Cada enlace es un arreglo con `route` (nombre de la ruta), `label`, `corto`
 * (etiqueta breve para la barra móvil), `icon` (Material Symbols), `active`
 * (si la página actual pertenece a esa sección) y `principal` (si aparece en la
 * barra inferior del móvil: como máximo cuatro por rol).
 */
class NavegacionService
{
    /**
     * Número máximo de accesos de la barra inferior del móvil.
     */
    public const MAXIMO_PRINCIPALES = 4;

    public function __construct(private Request $request) {}

    /**
     * Navegación del portal del personal agrupada por categorías, en el orden del sidebar.
     *
     * Cada entrada es un enlace suelto (`tipo` = enlace) o un grupo plegable
     * (`tipo` = grupo) con sus enlaces. El grupo con la sección actual viene
     * marcado como activo para que la vista lo abra solo. El Veterinario recibe
     * sus tres secciones sueltas: un único grupo no ayudaría a orientarse.
     *
     * @return list<array<string, mixed>>
     */
    public function navegacionPersonal(?User $usuario): array
    {
        if ($usuario === null) {
            return [];
        }

        $rol = strtolower($usuario->role?->nombre ?? '');

        $agenda = $this->enlace('portal.citas.index', 'Agenda', 'Agenda', 'calendar_month', ['portal.citas.*']);
        $nuevaCita = $this->enlace('portal.citas.create', 'Agendar cita', 'Agendar', 'add', ['portal.citas.create'], 2);
        $hospitalizaciones = $this->enlace('portal.hospitalizaciones.index', 'Quirófano y hospitalización', 'Quirófano', 'local_hospital', ['portal.hospitalizaciones.*', 'portal.cirugias.*', 'portal.espacios.*']);
        $propietarios = $this->enlace('portal.propietarios.index', 'Propietarios', 'Clientes', 'group', ['portal.propietarios.*']);
        $nuevoPropietario = $this->enlace('portal.propietarios.create', 'Registrar propietario', 'Registrar', 'person_add', ['portal.propietarios.create'], 2);
        $mascotas = $this->enlace('portal.mascotas.index', 'Mascotas', 'Mascotas', 'pets', ['portal.mascotas.*', 'portal.propietarios.mascotas.*'], 1);
        $ventas = $this->enlace('portal.ventas.index', 'Ventas', 'Ventas', 'bolt', ['portal.ventas.*']);
        $nuevaVenta = $this->enlace('portal.ventas.create', 'Cobrar una venta', 'Cobrar', 'point_of_sale', ['portal.ventas.create'], 2);
        $caja = $this->enlace('portal.caja.index', 'Caja', 'Caja', 'summarize', ['portal.caja.*', 'portal.cajas.*']);
        $pedidos = $this->enlace('portal.pedidos.index', 'Pedidos en línea', 'Pedidos', 'package_2', ['portal.pedidos.*']);
        $tienda = $this->enlace('portal.tienda.index', 'Ver tienda', 'Tienda', 'storefront', ['portal.tienda.*']);

        if ($rol === 'veterinario') {
            $navegacion = [
                $this->enlace('portal.atenciones.index', 'Atención clínica', 'Atención', 'medical_information', ['portal.atenciones.index', 'portal.atenciones.create']),
                $this->enlace('portal.atenciones.expedientes', 'Expedientes', 'Expedientes', 'clinical_notes', ['portal.atenciones.expedientes', 'portal.atenciones.show']),
                $hospitalizaciones,
            ];
            $principales = ['portal.atenciones.index', 'portal.atenciones.expedientes', 'portal.hospitalizaciones.index'];
        } elseif ($rol === 'recepcionista') {
            $navegacion = [
                $this->grupo('agenda', 'Agenda', 'calendar_month', [$agenda, $nuevaCita]),
                $this->grupo('pacientes', 'Clientes y mascotas', 'pets', [$propietarios, $nuevoPropietario, $mascotas]),
                $this->grupo('ventas', 'Ventas y caja', 'point_of_sale', [$nuevaVenta, $ventas, $caja, $pedidos, $tienda]),
            ];
            $principales = ['portal.citas.index', 'portal.propietarios.index', 'portal.ventas.index', 'portal.caja.index'];
        } elseif ($usuario->esAdministrador()) {
            $navegacion = [
                $this->enlace('portal.dashboard', 'Resumen', 'Resumen', 'space_dashboard', ['portal.dashboard']),
                $this->grupo('agenda', 'Agenda y clínica', 'calendar_month', [$agenda, $nuevaCita, $hospitalizaciones]),
                $this->grupo('pacientes', 'Clientes y mascotas', 'pets', [
                    $propietarios,
                    $nuevoPropietario,
                    $mascotas,
                    $this->enlace('portal.vinculaciones.solicitudes', 'Solicitudes de vinculación', 'Solicitudes', 'how_to_reg', ['portal.vinculaciones.*']),
                ]),
                $this->grupo('ventas', 'Ventas y caja', 'point_of_sale', [
                    $nuevaVenta,
                    $ventas,
                    $caja,
                    $pedidos,
                    $tienda,
                    $this->enlace('portal.ventas.reportes', 'Reportes de ventas', 'Reportes', 'bar_chart', ['portal.ventas.reportes', 'portal.ventas.reportes.*'], 1),
                ]),
                $this->grupo('inventario', 'Inventario', 'inventory_2', [
                    $this->enlace('portal.inventario.index', 'Ver inventario', 'Inventario', 'inventory_2', ['portal.inventario.*']),
                    $this->enlace('portal.inventario.compras.create', 'Registrar entrada', 'Entrada', 'move_to_inbox', ['portal.inventario.compras.create'], 2),
                    $this->enlace('portal.inventario.compras.index', 'Compras', 'Compras', 'receipt_long', ['portal.inventario.compras.*'], 1),
                    $this->enlace('portal.inventario.proveedores.index', 'Proveedores', 'Proveedores', 'local_shipping', ['portal.inventario.proveedores.*'], 1),
                    $this->enlace('portal.inventario.reportes', 'Reportes de inventario', 'Reportes', 'bar_chart', ['portal.inventario.reportes'], 1),
                ]),
                $this->grupo('administracion', 'Administración', 'settings', [
                    $this->enlace('portal.profesionales.index', 'Profesionales', 'Profesionales', 'medical_services', ['portal.profesionales.*', 'portal.especialidades.*', 'portal.bloqueos-agenda.*']),
                    $this->enlace('portal.servicios.index', 'Servicios', 'Servicios', 'clinical_notes', ['portal.servicios.*', 'portal.categorias-servicio.*', 'portal.vacunas.*']),
                    $this->enlace('portal.usuarios.index', 'Usuarios', 'Usuarios', 'lock', ['portal.usuarios.*']),
                    $this->enlace('portal.configuracion.edit', 'Datos de la clínica', 'Clínica', 'edit', ['portal.configuracion.*']),
                ]),
            ];
            $principales = ['portal.dashboard', 'portal.citas.index', 'portal.ventas.index', 'portal.propietarios.index'];
        } else {
            return [];
        }

        return $this->resolverActivos($this->marcarPrincipales($navegacion, $principales));
    }

    /**
     * Enlaces del portal del personal según el rol del usuario, en el orden del sidebar
     * (la navegación agrupada, aplanada). Los usan la barra inferior del móvil y el
     * resaltado del botón «Menú».
     *
     * @return list<array{tipo: string, route: string, label: string, corto: string, icon: string, active: bool, principal: bool}>
     */
    public function enlacesPersonal(?User $usuario): array
    {
        return $this->aplanar($this->navegacionPersonal($usuario));
    }

    /**
     * Enlaces de /mi-cuenta (Propietario). Los cinco van también en su barra inferior.
     *
     * @return list<array{route: string, label: string, corto: string, icon: string, active: bool, principal: bool}>
     */
    public function enlacesCliente(): array
    {
        $enlaces = [
            $this->enlace('cliente.inicio', 'Inicio', 'Inicio', 'space_dashboard', ['cliente.inicio', 'cliente.alta.*']),
            $this->enlace('cliente.mascotas.index', 'Mis mascotas', 'Mascotas', 'pets', ['cliente.mascotas.*']),
            $this->enlace('cliente.citas.index', 'Mis citas', 'Citas', 'calendar_month', ['cliente.citas.*']),
            $this->enlace('cliente.tienda.index', 'Tienda', 'Tienda', 'storefront', ['cliente.tienda.*', 'cliente.carrito.*']),
            $this->enlace('cliente.pedidos.index', 'Mis pedidos', 'Pedidos', 'receipt_long', ['cliente.pedidos.*']),
        ];

        return array_map(function (array $enlace): array {
            unset($enlace['prioridad']);

            return [...$enlace, 'principal' => true];
        }, $enlaces);
    }

    /**
     * Accesos de la barra inferior del móvil, en el orden del sidebar.
     *
     * @param  list<array{route: string, label: string, corto: string, icon: string, active: bool, principal: bool}>  $enlaces
     * @return list<array{route: string, label: string, corto: string, icon: string, active: bool, principal: bool}>
     */
    public function principales(array $enlaces): array
    {
        return array_values(array_filter($enlaces, fn (array $enlace): bool => $enlace['principal']));
    }

    /**
     * Indica si la página actual pertenece a una sección que solo está en el panel «Menú».
     *
     * @param  list<array{route: string, label: string, corto: string, icon: string, active: bool, principal: bool}>  $enlaces
     */
    public function seccionActivaEnMenu(array $enlaces): bool
    {
        foreach ($enlaces as $enlace) {
            if ($enlace['active'] && ! $enlace['principal']) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $patrones  Patrones de `routeIs` que marcan la sección como activa.
     * @param  int  $prioridad  Si varias secciones coinciden con la página actual, solo queda
     *                          activa la de mayor prioridad (la acción concreta, p. ej.
     *                          «Agendar cita», gana a la sección general «Agenda»).
     * @return array<string, mixed>
     */
    private function enlace(string $ruta, string $etiqueta, string $corto, string $icono, array $patrones, int $prioridad = 0): array
    {
        return [
            'tipo' => 'enlace',
            'route' => $ruta,
            'label' => $etiqueta,
            'corto' => $corto,
            'icon' => $icono,
            'active' => $this->request->routeIs(...$patrones),
            'principal' => false,
            'prioridad' => $prioridad,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $enlaces
     * @return array<string, mixed>
     */
    private function grupo(string $clave, string $etiqueta, string $icono, array $enlaces): array
    {
        return [
            'tipo' => 'grupo',
            'clave' => $clave,
            'label' => $etiqueta,
            'icon' => $icono,
            'active' => false,
            'enlaces' => $enlaces,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $navegacion
     * @param  list<string>  $principales  Rutas que van en la barra inferior (máximo cuatro).
     * @return list<array<string, mixed>>
     */
    private function marcarPrincipales(array $navegacion, array $principales): array
    {
        $principales = array_slice($principales, 0, self::MAXIMO_PRINCIPALES);

        return $this->mapearEnlaces(
            $navegacion,
            fn (array $enlace): array => [...$enlace, 'principal' => in_array($enlace['route'], $principales, true)],
        );
    }

    /**
     * Deja activa solo la sección más concreta de la página actual, marca su grupo y
     * retira la prioridad interna.
     *
     * @param  list<array<string, mixed>>  $navegacion
     * @return list<array<string, mixed>>
     */
    private function resolverActivos(array $navegacion): array
    {
        $activos = array_filter($this->aplanar($navegacion), fn (array $enlace): bool => $enlace['active']);
        $prioridadGanadora = $activos === [] ? 0 : max(array_column($activos, 'prioridad'));

        $navegacion = $this->mapearEnlaces($navegacion, function (array $enlace) use ($prioridadGanadora): array {
            $enlace['active'] = $enlace['active'] && $enlace['prioridad'] === $prioridadGanadora;
            unset($enlace['prioridad']);

            return $enlace;
        });

        return array_map(function (array $entrada): array {
            if ($entrada['tipo'] === 'grupo') {
                $entrada['active'] = in_array(true, array_column($entrada['enlaces'], 'active'), true);
            }

            return $entrada;
        }, $navegacion);
    }

    /**
     * @param  list<array<string, mixed>>  $navegacion
     * @param  callable(array<string, mixed>): array<string, mixed>  $transformar
     * @return list<array<string, mixed>>
     */
    private function mapearEnlaces(array $navegacion, callable $transformar): array
    {
        return array_map(function (array $entrada) use ($transformar): array {
            if ($entrada['tipo'] === 'grupo') {
                $entrada['enlaces'] = array_map($transformar, $entrada['enlaces']);

                return $entrada;
            }

            return $transformar($entrada);
        }, $navegacion);
    }

    /**
     * Enlaces de una navegación agrupada, sin los grupos, en el mismo orden.
     *
     * @param  list<array<string, mixed>>  $navegacion
     * @return list<array<string, mixed>>
     */
    public function aplanar(array $navegacion): array
    {
        $enlaces = [];

        foreach ($navegacion as $entrada) {
            array_push($enlaces, ...($entrada['tipo'] === 'grupo' ? $entrada['enlaces'] : [$entrada]));
        }

        return $enlaces;
    }
}
