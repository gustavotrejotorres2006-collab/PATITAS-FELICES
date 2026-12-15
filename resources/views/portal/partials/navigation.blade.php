@php
    $mobile = $mobile ?? false;
    $esRecepcionista = strtolower(auth()->user()?->role?->nombre ?? '') === 'recepcionista';
    $esVeterinario = strtolower(auth()->user()?->role?->nombre ?? '') === 'veterinario';
    $esAdministrador = auth()->user()?->esAdministrador() ?? false;
    $agenda = ['route' => 'portal.citas.index', 'label' => 'Agenda', 'icon' => 'calendar_month', 'active' => request()->routeIs('portal.citas.*')];
    $atencionClinica = ['route' => 'portal.atenciones.index', 'label' => 'Atención clínica', 'icon' => 'medical_information', 'active' => request()->routeIs('portal.atenciones.index', 'portal.atenciones.create')];
    $expedientes = ['route' => 'portal.atenciones.expedientes', 'label' => 'Expedientes', 'icon' => 'clinical_notes', 'active' => request()->routeIs('portal.atenciones.expedientes', 'portal.atenciones.show')];
    $hospitalizaciones = ['route' => 'portal.hospitalizaciones.index', 'label' => 'Quirófano y hospitalización', 'icon' => 'local_hospital', 'active' => request()->routeIs('portal.hospitalizaciones.*', 'portal.cirugias.*', 'portal.espacios.*')];
    $propietarios = ['route' => 'portal.propietarios.index', 'label' => 'Propietarios', 'icon' => 'group', 'active' => request()->routeIs('portal.propietarios.*')];
    $mascotas = ['route' => 'portal.mascotas.index', 'label' => 'Mascotas', 'icon' => 'pets', 'active' => request()->routeIs('portal.mascotas.*', 'portal.propietarios.mascotas.*')];
    $caja = ['route' => 'portal.caja.index', 'label' => 'Caja', 'icon' => 'summarize', 'active' => request()->routeIs('portal.caja.*', 'portal.cajas.*')];
    $ventas = ['route' => 'portal.ventas.index', 'label' => 'Ventas', 'icon' => 'bolt', 'active' => request()->routeIs('portal.ventas.*')];
    $pedidos = ['route' => 'portal.pedidos.index', 'label' => 'Pedidos en línea', 'icon' => 'package_2', 'active' => request()->routeIs('portal.pedidos.*')];
    $links = match (true) {
        $esRecepcionista => [$agenda, $propietarios, $mascotas, $pedidos, $ventas, $caja],
        $esVeterinario => [$atencionClinica, $expedientes, $hospitalizaciones],
        $esAdministrador => [
            ['route' => 'portal.dashboard', 'label' => 'Resumen', 'icon' => 'space_dashboard', 'active' => request()->routeIs('portal.dashboard')],
            ['route' => 'portal.inventario.index', 'label' => 'Inventario', 'icon' => 'inventory_2', 'active' => request()->routeIs('portal.inventario.*')],
            $propietarios,
            ['route' => 'portal.vinculaciones.solicitudes', 'label' => 'Solicitudes de vinculación', 'icon' => 'person_add', 'active' => request()->routeIs('portal.vinculaciones.*')],
            $mascotas,
            ['route' => 'portal.profesionales.index', 'label' => 'Profesionales', 'icon' => 'medical_services', 'active' => request()->routeIs('portal.profesionales.*', 'portal.especialidades.*', 'portal.bloqueos-agenda.*')],
            ['route' => 'portal.servicios.index', 'label' => 'Servicios', 'icon' => 'clinical_notes', 'active' => request()->routeIs('portal.servicios.*', 'portal.categorias-servicio.*', 'portal.vacunas.*')],
            $agenda,
            $pedidos,
            $ventas,
            $caja,
            $hospitalizaciones,
            ['route' => 'portal.usuarios.index', 'label' => 'Usuarios', 'icon' => 'lock', 'active' => request()->routeIs('portal.usuarios.*')],
            ['route' => 'portal.configuracion.edit', 'label' => 'Datos de la clínica', 'icon' => 'edit', 'active' => request()->routeIs('portal.configuracion.*')],
        ],
        default => [],
    };
@endphp

@foreach ($links as $link)
    @if ($lateral ?? false)
        <a
            href="{{ route($link['route']) }}"
            @if ($link['active']) aria-current="page" @endif
            data-portal-item
            data-etiqueta="{{ $link['label'] }}"
            x-on:click="navegar"
            x-on:mouseenter="mostrarEtiqueta"
            x-on:mouseleave="ocultarEtiqueta"
            x-on:focus="mostrarEtiqueta"
            x-on:blur="ocultarEtiqueta"
            class="portal-item"
        >
            <span class="material-symbols-outlined shrink-0 text-[22px]" aria-hidden="true">{{ $link['icon'] }}</span>
            <span class="portal-item__texto">{{ $link['label'] }}</span>
        </a>
        @continue
    @endif
    <a
        href="{{ route($link['route']) }}"
        @if ($link['active']) aria-current="page" @endif
        class="{{ $mobile
            ? ($link['active']
                ? 'shrink-0 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary'
                : 'shrink-0 rounded-full bg-surface-container px-4 py-2 text-sm font-semibold text-primary')
            : ($link['active']
                ? 'flex min-h-11 items-center gap-3 rounded-full bg-primary-container px-3 text-sm font-semibold text-on-primary'
                : 'flex min-h-11 items-center gap-3 rounded-full px-3 text-sm font-semibold text-on-surface-variant transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary') }}"
    >
        @unless ($mobile)
            <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $link['icon'] }}</span>
        @endunless
        {{ $link['label'] }}
    </a>
@endforeach
