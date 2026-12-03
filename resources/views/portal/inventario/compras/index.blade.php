@extends('layouts.portal')

@section('title', 'Compras')
@section('portal-section', 'Administración')
@section('page-heading', 'Compras')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">Inventario</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Compras</span>
    </nav>
@endsection

@section('portal-header-actions')
    <a href="{{ route('portal.inventario.compras.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
        Registrar compra
    </a>
@endsection

@section('content')
    @php
        $claseFiltro = 'min-h-12 w-full min-w-0 rounded-lg border border-outline-variant bg-surface-container-lowest px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
        $hayFiltros = $proveedorId !== null || $desde !== null || $hasta !== null;
    @endphp
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <x-alerta-errores />
        <div>
            <h2 class="text-2xl font-bold text-primary">Compras recibidas</h2>
            <p class="mt-1 text-on-surface-variant">Consulta las compras por proveedor y fecha. Cada compra muestra sus líneas y los lotes que generó.</p>
        </div>

        <form method="GET" action="{{ route('portal.inventario.compras.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto_auto] lg:items-end">
            <div class="flex min-w-0 flex-col gap-2">
                <label for="filtro-proveedor" class="text-sm font-semibold text-primary">Proveedor</label>
                <select id="filtro-proveedor" name="proveedor_id" class="{{ $claseFiltro }}">
                    <option value="">Todos los proveedores</option>
                    @foreach ($proveedores as $proveedor)
                        <option value="{{ $proveedor->id }}" @selected($proveedorId === $proveedor->id)>{{ $proveedor->nombre }}{{ $proveedor->trashed() ? ' (eliminado)' : ($proveedor->estado !== 'activo' ? ' (inactivo)' : '') }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex min-w-0 flex-col gap-2">
                <label for="desde" class="text-sm font-semibold text-primary">Desde</label>
                <input id="desde" name="desde" type="date" value="{{ $desde }}" class="{{ $claseFiltro }}">
            </div>
            <div class="flex min-w-0 flex-col gap-2">
                <label for="hasta" class="text-sm font-semibold text-primary">Hasta</label>
                <input id="hasta" name="hasta" type="date" value="{{ $hasta }}" class="{{ $claseFiltro }}">
            </div>
            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary hover:bg-primary">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                Filtrar
            </button>
            @if ($hayFiltros)
                <a href="{{ route('portal.inventario.compras.index') }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant px-4 py-3 font-semibold text-primary">Limpiar</a>
            @endif
        </form>

        <div class="min-w-0 overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            @if ($compras->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-on-surface-variant">{{ $hayFiltros ? 'No hay compras con esos filtros.' : 'Aún no se han recibido compras.' }}</p>
            @else
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-[44rem] border-collapse text-left text-sm">
                        <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">Fecha</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Folio</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Proveedor</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Líneas</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Total</th>
                                <th scope="col" class="px-5 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/40">
                            @foreach ($compras as $compra)
                                <tr>
                                    <td class="px-5 py-3 whitespace-nowrap text-on-surface-variant">{{ $compra->fecha?->format('d/m/Y') }}</td>
                                    <td class="px-5 py-3 font-semibold break-all text-on-surface">{{ $compra->folio }}</td>
                                    <td class="px-5 py-3 break-words text-on-surface-variant">{{ $compra->proveedor?->nombre ?? 'Sin proveedor' }}</td>
                                    <td class="px-5 py-3 text-right text-on-surface-variant">{{ $compra->detalles_count }}</td>
                                    <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-on-surface">${{ number_format((float) $compra->total, 2) }}</td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ route('portal.inventario.compras.show', $compra) }}" class="inline-flex min-h-10 items-center rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low" aria-label="Ver la compra {{ $compra->folio }}">Ver</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        {{ $compras->links() }}
    </section>
@endsection
