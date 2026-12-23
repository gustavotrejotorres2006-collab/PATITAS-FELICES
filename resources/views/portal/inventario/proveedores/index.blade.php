@extends('layouts.portal')

@section('title', 'Proveedores')
@section('page-heading', 'Proveedores')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">Inventario</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Proveedores</span>
    </nav>
@endsection

@section('content')
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <x-alerta-errores />
        <div>
            <h2 class="text-2xl font-bold text-primary">Proveedores</h2>
            <p class="mt-1 text-on-surface-variant">Los proveedores no se eliminan: desactívalos para dejar de recibirles compras sin perder su historial. Registra proveedores nuevos desde el <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">panel de inventario</a>.</p>
        </div>

        @isset($chips)
            <x-buscador :ordenes="$ordenes ?? []" :orden="$orden ?? null" :accion="route('portal.inventario.proveedores.index')" id="proveedores" etiqueta="Buscar proveedores" placeholder="Nombre, contacto, teléfono o correo" :chips="$chips" :url-limpiar="$urlLimpiar ?? null" :total="$proveedores->total()">
                <x-slot:filtros>
                    <x-filtro-select campo="estado" etiqueta="Estado" :opciones="['activo' => 'Activos', 'inactivo' => 'Inactivos']" todas="Activos e inactivos" />
                </x-slot:filtros>
            </x-buscador>
        @endisset

        <div class="tarjeta-bento min-w-0 overflow-hidden">
            @forelse ($proveedores as $proveedor)
                @php($activo = $proveedor->estado === 'activo')
                <article class="flex flex-col gap-3 border-b border-outline-variant/40 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex min-w-0 flex-col gap-1">
                        <h3 class="font-bold break-words text-primary">{{ $proveedor->nombre }}</h3>
                        <p class="text-sm break-words text-on-surface-variant">{{ collect([$proveedor->telefono, $proveedor->email])->filter()->join(' · ') ?: 'Sin datos de contacto' }}</p>
                        <span class="text-xs text-on-surface-variant">{{ $proveedor->compras_count }} compras · {{ $activo ? 'Activo' : 'Inactivo' }}</span>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <a href="{{ route('portal.inventario.proveedores.edit', $proveedor) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                            <x-marca.icono nombre="edit" class="text-lg" />
                            Editar
                        </a>
                        @include('portal.inventario.partials.estado', [
                            'accion' => route('portal.inventario.proveedores.estado', $proveedor),
                            'activo' => $activo,
                            'mensajeDesactivar' => "¿Desactivar al proveedor {$proveedor->nombre}? No se le podrán recibir compras hasta que lo actives de nuevo.",
                            'mensajeActivar' => "¿Activar al proveedor {$proveedor->nombre}? Volverá a aparecer al recibir compras.",
                        ])
                    </div>
                </article>
            @empty
                <div class="grid min-h-44 place-items-center px-6 py-10 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <x-marca.cara quien="canela" class="size-24" />
                        <h3 class="font-bold text-primary">{{ $chips !== [] ? 'No encontramos proveedores' : 'Aún no hay proveedores' }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $chips !== [] ? 'Prueba con otra búsqueda o quita algún filtro.' : 'Regístralos desde el panel de inventario.' }}</p>
                    </div>
                </div>
            @endforelse
        </div>
        {{ $proveedores->links() }}
    </section>
@endsection
