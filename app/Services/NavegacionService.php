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
     * Enlaces del portal del personal según el rol del usuario, en el orden del sidebar.
     *
     * @return list<array{route: string, label: string, corto: string, icon: string, active: bool, principal: bool}>
     */
    public function enlacesPersonal(?User $usuario): array
    {
        if ($usuario === null) {
            return [];
        }

        $rol = strtolower($usuario->role?->nombre ?? '');

        $resumen = $this->enlace('portal.dashboard', 'Resumen', 'Resumen', 'space_dashboard', ['portal.dashboard']);
        $agenda = $this->enlace('portal.citas.index', 'Agenda', 'Agenda', 'calendar_month', ['portal.citas.*']);
        $atencionClinica = $this->enlace('portal.atenciones.index', 'Atención clínica', 'Atención', 'medical_information', ['portal.atenciones.index', 'portal.atenciones.create']);
        $expedientes = $this->enlace('portal.atenciones.expedientes', 'Expedientes', 'Expedientes', 'clinical_notes', ['portal.atenciones.expedientes', 'portal.atenciones.show']);
        $hospitalizaciones = $this->enlace('portal.hospitalizaciones.index', 'Quirófano y hospitalización', 'Quirófano', 'local_hospital', ['portal.hospitalizaciones.*', 'portal.cirugias.*', 'portal.espacios.*']);
        $propietarios = $this->enlace('portal.propietarios.index', 'Propietarios', 'Clientes', 'group', ['portal.propietarios.*']);
        $mascotas = $this->enlace('portal.mascotas.index', 'Mascotas', 'Mascotas', 'pets', ['portal.mascotas.*', 'portal.propietarios.mascotas.*']);
        $caja = $this->enlace('portal.caja.index', 'Caja', 'Caja', 'summarize', ['portal.caja.*', 'portal.cajas.*']);
        $ventas = $this->enlace('portal.ventas.index', 'Ventas', 'Ventas', 'bolt', ['portal.ventas.*']);
        $pedidos = $this->enlace('portal.pedidos.index', 'Pedidos en línea', 'Pedidos', 'package_2', ['portal.pedidos.*']);

        if ($rol === 'recepcionista') {
            return $this->marcarPrincipales(
                [$agenda, $propietarios, $mascotas, $pedidos, $ventas, $caja],
                ['portal.citas.index', 'portal.propietarios.index', 'portal.ventas.index', 'portal.caja.index'],
            );
        }

        if ($rol === 'veterinario') {
            return $this->marcarPrincipales(
                [$atencionClinica, $expedientes, $hospitalizaciones],
                ['portal.atenciones.index', 'portal.atenciones.expedientes', 'portal.hospitalizaciones.index'],
            );
        }

        if (! $usuario->esAdministrador()) {
            return [];
        }

        return $this->marcarPrincipales(
            [
                $resumen,
                $this->enlace('portal.inventario.index', 'Inventario', 'Inventario', 'inventory_2', ['portal.inventario.*']),
                $propietarios,
                $this->enlace('portal.vinculaciones.solicitudes', 'Solicitudes de vinculación', 'Solicitudes', 'person_add', ['portal.vinculaciones.*']),
                $mascotas,
                $this->enlace('portal.profesionales.index', 'Profesionales', 'Profesionales', 'medical_services', ['portal.profesionales.*', 'portal.especialidades.*', 'portal.bloqueos-agenda.*']),
                $this->enlace('portal.servicios.index', 'Servicios', 'Servicios', 'clinical_notes', ['portal.servicios.*', 'portal.categorias-servicio.*', 'portal.vacunas.*']),
                $agenda,
                $pedidos,
                $ventas,
                $caja,
                $hospitalizaciones,
                $this->enlace('portal.usuarios.index', 'Usuarios', 'Usuarios', 'lock', ['portal.usuarios.*']),
                $this->enlace('portal.configuracion.edit', 'Datos de la clínica', 'Clínica', 'edit', ['portal.configuracion.*']),
            ],
            ['portal.dashboard', 'portal.citas.index', 'portal.ventas.index', 'portal.propietarios.index'],
        );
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

        return array_map(fn (array $enlace): array => [...$enlace, 'principal' => true], $enlaces);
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
     * @return array{route: string, label: string, corto: string, icon: string, active: bool, principal: bool}
     */
    private function enlace(string $ruta, string $etiqueta, string $corto, string $icono, array $patrones): array
    {
        return [
            'route' => $ruta,
            'label' => $etiqueta,
            'corto' => $corto,
            'icon' => $icono,
            'active' => $this->request->routeIs(...$patrones),
            'principal' => false,
        ];
    }

    /**
     * @param  list<array{route: string, label: string, corto: string, icon: string, active: bool, principal: bool}>  $enlaces
     * @param  list<string>  $principales  Rutas que van en la barra inferior (máximo cuatro).
     * @return list<array{route: string, label: string, corto: string, icon: string, active: bool, principal: bool}>
     */
    private function marcarPrincipales(array $enlaces, array $principales): array
    {
        $principales = array_slice($principales, 0, self::MAXIMO_PRINCIPALES);

        return array_map(
            fn (array $enlace): array => [...$enlace, 'principal' => in_array($enlace['route'], $principales, true)],
            $enlaces,
        );
    }
}
