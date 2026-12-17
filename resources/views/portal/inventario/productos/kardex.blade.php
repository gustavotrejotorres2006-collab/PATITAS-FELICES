@extends('layouts.portal')

@use('App\Services\FormatoNumero')

@section('title', 'Kardex de producto')
@section('page-heading', 'Kardex de producto')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">Inventario</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.inventario.productos.edit', $producto) }}" class="font-semibold break-words text-primary">{{ $producto->nombre }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Kardex</span>
    </nav>
@endsection

@section('content')
    @php
        $claseFiltro = 'campo min-h-12 w-full min-w-0 bg-surface-container-lowest px-4 py-3';
        $hayFiltros = $desde !== null || $hasta !== null || $tipo !== null;
        $unidad = $producto->unidad_base;
    @endphp
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-errores />
        <div class="min-w-0">
            <h2 class="text-2xl font-bold break-words text-primary">{{ $producto->nombre }}</h2>
            <p class="mt-1 text-on-surface-variant">{{ $producto->codigo }} · Producto {{ $producto->estado === 'activo' ? 'activo' : 'inactivo' }}. Movimientos de entrada y salida en orden cronológico.</p>
        </div>

        <dl class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div class="tarjeta-bento min-w-0 p-4">
                <dt class="text-sm text-on-surface-variant">Existencia actual</dt>
                <dd class="mt-1 text-xl font-bold break-words text-primary">{{ FormatoNumero::cantidad($existenciaActual) }} {{ $unidad }}</dd>
            </div>
            <div class="tarjeta-bento min-w-0 p-4">
                <dt class="text-sm text-on-surface-variant">Existencia vigente (sin caducados)</dt>
                <dd class="mt-1 text-xl font-bold break-words text-primary">{{ FormatoNumero::cantidad($existenciaVigente) }} {{ $unidad }}</dd>
            </div>
            <div class="tarjeta-bento min-w-0 p-4">
                <dt class="text-sm text-on-surface-variant">Saldo inicial del periodo</dt>
                <dd class="mt-1 text-xl font-bold break-words text-primary">{{ FormatoNumero::cantidad($saldoInicial) }} {{ $unidad }}</dd>
            </div>
        </dl>

        <form method="GET" action="{{ route('portal.inventario.productos.kardex', $producto) }}" class="grid grid-cols-1 gap-3 sm:grid-cols-[1fr_1fr_1fr_auto_auto] sm:items-end">
            <div class="flex min-w-0 flex-col gap-2">
                <label for="tipo" class="text-sm font-semibold text-primary">Tipo</label>
                <select id="tipo" name="tipo" class="{{ $claseFiltro }}">
                    <option value="">Todos</option>
                    <option value="entrada" @selected($tipo === 'entrada')>Entradas</option>
                    <option value="salida" @selected($tipo === 'salida')>Salidas</option>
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
            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary hover:bg-primary">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                Filtrar
            </button>
            @if ($hayFiltros)
                <a href="{{ route('portal.inventario.productos.kardex', $producto) }}" class="inline-flex min-h-12 items-center justify-center rounded-full border border-outline-variant px-4 py-3 font-semibold text-primary">Limpiar</a>
            @endif
        </form>

        <div class="tarjeta-bento min-w-0 overflow-hidden">
            @if ($movimientos->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-on-surface-variant">{{ $hayFiltros ? 'No hay movimientos con esos filtros.' : 'Este producto aún no tiene movimientos.' }}</p>
            @else
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-[44rem] border-collapse text-left text-sm">
                        <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">Fecha</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Tipo</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Cantidad</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Lote</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Motivo</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Usuario</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/40">
                            @foreach ($movimientos as $movimiento)
                                @php($esEntrada = $movimiento->tipo === 'entrada')
                                <tr>
                                    <td class="px-5 py-3 whitespace-nowrap text-on-surface-variant">{{ $movimiento->created_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-5 py-3">
                                        <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $esEntrada ? 'bg-secondary-container text-on-secondary-container' : 'bg-surface-container text-on-surface-variant' }}">{{ $esEntrada ? 'Entrada' : 'Salida' }}</span>
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-on-surface">{{ $esEntrada ? '+' : '−' }}{{ FormatoNumero::cantidad((float) $movimiento->cantidad) }}</td>
                                    <td class="px-5 py-3 text-on-surface-variant">{{ $movimiento->lote?->numero_lote ?? '—' }}</td>
                                    <td class="max-w-xs px-5 py-3 break-words text-on-surface-variant">{{ $movimiento->motivo ?? '—' }}</td>
                                    <td class="px-5 py-3 text-on-surface-variant">{{ $movimiento->usuario?->name ?? 'Sistema' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        {{ $movimientos->links() }}
    </section>
@endsection
