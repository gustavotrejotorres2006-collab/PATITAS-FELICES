@extends('layouts.portal')

@use('App\Services\FormatoNumero')

@section('title', 'Reporte de inventario')
@section('page-heading', 'Reporte oficial de inventario')
@section('meta-description', 'Existencias y alertas de inventario emitidas para revisión administrativa.')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 flex items-center gap-2 text-sm text-on-surface-variant">
        <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary underline">Inventario</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page">Reporte oficial</span>
    </nav>
@endsection

@section('content')
    <section class="tarjeta-bento mb-6 flex flex-wrap items-center justify-between gap-4 p-5 sm:p-6">
        <div>
            <h2 class="text-lg font-bold text-primary">Existencias al {{ now()->format('d/m/Y H:i') }}</h2>
            <p class="mt-1 text-sm text-on-surface-variant">Reporte consultado y registrado en la bitácora administrativa.</p>
        </div>
        <span class="rounded-full bg-surface-container px-3 py-1 text-sm font-semibold text-on-surface-variant">{{ $productos->count() }} productos</span>
    </section>

    @if ($productosCriticos->isNotEmpty())
        <section role="alert" class="mb-6 rounded-xl border border-error/30 bg-error-container px-5 py-4 text-sm text-on-error-container">
            <h2 class="font-bold">Vacunas en nivel crítico</h2>
            <p class="mt-1">{{ $productosCriticos->pluck('nombre')->join(', ') }}</p>
        </section>
    @endif

    <div x-data="filtroFilas" class="flex min-w-0 flex-col gap-4">
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3 sm:items-end">
        <x-campo-filtro para="reporte-buscar" etiqueta="Producto o código">
            <input id="reporte-buscar" type="search" maxlength="100" autocomplete="off" x-on:input="filtrar" data-filtro="texto" class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
        </x-campo-filtro>
        <x-campo-filtro para="reporte-categoria" etiqueta="Categoría">
            <select id="reporte-categoria" x-on:change="filtrar" data-filtro="categoria" class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
                <option value="">Todas</option>
                @foreach ($productos->map(fn ($producto) => $producto->vacuna?->nombre ?? $producto->categoria?->nombre ?? 'Sin categoría')->unique()->sort() as $categoria)
                    <option value="{{ $categoria }}">{{ $categoria }}</option>
                @endforeach
            </select>
        </x-campo-filtro>
        <x-campo-filtro para="reporte-stock" etiqueta="Existencia">
            <select id="reporte-stock" x-on:change="filtrar" data-filtro="stock" class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
                <option value="">Todas</option>
                <option value="bajo">Bajo el mínimo</option>
                <option value="suficiente">Suficiente</option>
            </select>
        </x-campo-filtro>
    </div>
    <p x-ref="vacio" hidden role="status" class="text-sm text-on-surface-variant">Ningún producto coincide con los filtros.</p>

    <section class="tarjeta-bento overflow-hidden">
        <div class="relative overflow-x-auto">
            <table class="w-full min-w-[42rem] border-collapse text-left text-sm">
                <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                    <tr>
                        <th scope="col" class="px-5 py-3 font-semibold">Producto</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Código</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Categoría</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Existencia</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Stock mínimo</th>
                        <th scope="col" class="px-5 py-3 font-semibold">Capacidad óptima</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-outline-variant/40">
                    @forelse ($productos as $producto)
                        <tr data-fila data-texto="{{ $producto->nombre }} {{ $producto->codigo }}" data-categoria="{{ $producto->vacuna?->nombre ?? $producto->categoria?->nombre ?? 'Sin categoría' }}" data-stock="{{ (float) ($producto->stock_actual ?? 0) < (float) $producto->stock_minimo ? 'bajo' : 'suficiente' }}">
                            <td class="px-5 py-4 font-semibold text-on-surface">{{ $producto->nombre }}</td>
                            <td class="px-5 py-4 text-on-surface-variant">{{ $producto->codigo }}</td>
                            <td class="px-5 py-4 text-on-surface-variant">{{ $producto->vacuna?->nombre ?? $producto->categoria?->nombre ?? 'Sin categoría' }}</td>
                            <td class="px-5 py-4 font-semibold text-on-surface">{{ FormatoNumero::cantidad((float) ($producto->stock_actual ?? 0)) }} {{ $producto->unidad_base }}</td>
                            <td class="px-5 py-4 text-on-surface-variant">{{ FormatoNumero::cantidad((float) $producto->stock_minimo) }}</td>
                            <td class="px-5 py-4 text-on-surface-variant">{{ $producto->stock_optimo !== null ? FormatoNumero::cantidad((float) $producto->stock_optimo) : '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center text-on-surface-variant">No hay existencias registradas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    </div>
@endsection
