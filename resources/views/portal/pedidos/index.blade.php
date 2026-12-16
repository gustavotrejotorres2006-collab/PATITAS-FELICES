@extends('layouts.portal')

@use('App\Services\FormatoNumero')

@section('title', 'Pedidos en línea')

@section('content')
    <div class="flex flex-col gap-6">
        <header class="flex flex-col gap-2">
            <h1 class="text-3xl font-bold tracking-tight text-primary">Pedidos en línea</h1>
            <p class="max-w-3xl leading-7 text-on-surface-variant">Revisa pagos, prepara los pedidos y registra su entrega en recepción.</p>
        </header>

        @isset($chips)
            <x-buscador :ordenes="$ordenes ?? []" :orden="$orden ?? null" :accion="route('portal.pedidos.index')" id="pedidos" etiqueta="Buscar pedidos" placeholder="Folio o cliente" :chips="$chips" :url-limpiar="$urlLimpiar ?? null" :total="$pedidos->total()">
                <x-slot:filtros>
                    @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $campo => $titulo)
                        <x-campo-filtro :para="'pedidos-'.$campo" :etiqueta="$titulo">
                            <input id="pedidos-{{ $campo }}" name="{{ $campo }}" type="date" value="{{ request()->query($campo) }}" class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
                        </x-campo-filtro>
                    @endforeach
                </x-slot:filtros>
                @isset($filtroEstados)
                    <x-slot:categorias>
                        <x-pildoras-filtro campo="estado" :opciones="$filtroEstados" etiqueta="Estado del pedido" todas="Todos" />
                    </x-slot:categorias>
                    <x-slot:conservar>
                        <input type="hidden" name="estado" value="{{ request()->query('estado') }}">
                    </x-slot:conservar>
                @endisset
            </x-buscador>
        @endisset

        @if ($pedidos->isEmpty())
            <section class="tarjeta-bento p-6 text-center">
                <p class="font-semibold text-on-surface">No hay pedidos registrados.</p>
            </section>
        @else
            <div class="tarjeta-bento overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[42rem] text-left text-sm">
                        <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                            <tr>
                                <th scope="col" class="px-4 py-3">Pedido</th>
                                <th scope="col" class="px-4 py-3">Cliente</th>
                                <th scope="col" class="px-4 py-3">Estado</th>
                                <th scope="col" class="px-4 py-3">Productos</th>
                                <th scope="col" class="px-4 py-3 text-right">Total</th>
                                <th scope="col" class="px-4 py-3"><span class="sr-only">Acción</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/40">
                            @foreach ($pedidos as $pedido)
                                @php
                                    $estadoPedido = match ($pedido->estado) {
                                        'pendiente_pago' => 'Pendiente de pago',
                                        'pagado' => 'Pagado',
                                        'listo_para_recoger' => 'Listo para recoger',
                                        'entregado' => 'Entregado',
                                        'cancelado' => 'Cancelado',
                                        'reembolsado' => 'Reembolsado',
                                        default => str($pedido->estado)->replace('_', ' ')->ucfirst(),
                                    };
                                @endphp
                                <tr class="hover:bg-surface-container-low/70">
                                    <td class="whitespace-nowrap px-4 py-3">
                                        <x-codigo :valor="$pedido->folio" class="w-44 font-bold text-primary" />
                                        <span class="text-xs text-on-surface-variant">{{ $pedido->created_at->format('d/m/Y H:i') }}</span>
                                    </td>
                                    <td class="px-4 py-3">{{ $pedido->usuario?->name ?? 'Cuenta no disponible' }}</td>
                                    <td class="px-4 py-3">
                                        <span class="rounded-full bg-secondary-container px-3 py-1 text-xs font-semibold text-on-secondary-container">{{ $estadoPedido }}</span>
                                    </td>
                                    <td class="px-4 py-3">{{ $pedido->detalles_count }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ FormatoNumero::moneda((float) $pedido->total) }} MXN</td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('portal.pedidos.show', $pedido) }}" class="inline-flex min-h-10 items-center rounded-full px-3 py-2 font-semibold text-primary hover:bg-surface-container">Ver pedido</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div>{{ $pedidos->links() }}</div>
        @endif
    </div>
@endsection
