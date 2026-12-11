@extends('layouts.cliente')

@use('App\Services\Dinero')
@use('Illuminate\Support\Facades\Storage')

@section('title', 'Mi carrito')

@section('content')
    <div class="flex flex-col gap-6">
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-wider text-secondary">Tienda en línea</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Mi carrito</h1>
                <p class="leading-7 text-on-surface-variant">Revisa cantidades y existencias antes de continuar al pago.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('cliente.tienda.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">Seguir comprando</a>
                <a href="{{ route('cliente.pedidos.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">Mis pedidos</a>
            </div>
        </header>

        @if ($carritoVacio)
            <section class="flex flex-col items-center gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-8 text-center shadow-sm">
                <span class="material-symbols-outlined text-5xl text-primary" aria-hidden="true">shopping_cart</span>
                <h2 class="text-lg font-bold text-on-surface">Tu carrito está vacío</h2>
                <a href="{{ route('cliente.tienda.index') }}" class="inline-flex min-h-11 items-center rounded-lg bg-primary px-4 py-2 font-semibold text-on-primary hover:bg-primary/90">Explorar la tienda</a>
            </section>
        @else
            <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section aria-label="Productos del carrito" class="flex flex-col gap-3">
                    @foreach ($lineas as $linea)
                        <article class="grid min-w-0 grid-cols-[5rem_minmax(0,1fr)] gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm sm:grid-cols-[7rem_minmax(0,1fr)]">
                            @if ($linea['producto']?->foto_path)
                                <img src="{{ Storage::disk('public')->url($linea['producto']->foto_path) }}" alt="" class="aspect-square size-20 rounded-xl bg-surface-container-low object-cover sm:size-28">
                            @else
                                <div class="grid size-20 place-items-center rounded-xl bg-surface-container-low text-primary sm:size-28" aria-hidden="true">
                                    <span class="material-symbols-outlined text-3xl">inventory_2</span>
                                </div>
                            @endif
                            <div class="flex min-w-0 flex-col gap-3">
                                <div class="flex flex-col gap-1 sm:flex-row sm:items-start sm:justify-between sm:gap-4">
                                    <div class="min-w-0">
                                        @if ($linea['producto'])
                                            <a href="{{ route('cliente.tienda.show', $linea['producto']) }}" class="font-bold text-primary hover:underline">{{ $linea['producto']->nombre }}</a>
                                            <p class="text-sm text-on-surface-variant">${{ Dinero::formatear(Dinero::aCentavos((string) $linea['producto']->precio_venta)) }} MXN por {{ $linea['producto']->unidad_base }}</p>
                                        @else
                                            <p class="font-bold text-error">Producto ya no disponible</p>
                                            <p class="text-sm text-on-surface-variant">Quítalo del carrito para continuar.</p>
                                        @endif
                                    </div>
                                    <p class="font-bold text-on-surface">${{ $linea['total'] }} MXN</p>
                                </div>

                                @if ($linea['producto'])
                                    <div class="flex flex-wrap items-end justify-between gap-3">
                                        <form method="POST" action="{{ route('cliente.carrito.update', $linea['producto_id']) }}" class="flex items-end gap-2">
                                            @csrf
                                            @method('PUT')
                                            <div class="flex flex-col gap-1">
                                                <label for="cantidad-{{ $linea['producto_id'] }}" class="text-xs font-semibold text-on-surface-variant">Cantidad ({{ $linea['producto']->unidad_base }})</label>
                                                <input id="cantidad-{{ $linea['producto_id'] }}" name="cantidad" type="number" min="0.001" max="9999.999" step="0.001" value="{{ $linea['cantidad'] }}" required class="min-h-10 w-32 rounded-lg border border-outline-variant bg-surface-container-lowest px-3 py-2 text-sm text-on-surface">
                                            </div>
                                            <button type="submit" class="min-h-10 rounded-lg border border-outline-variant px-3 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">Actualizar</button>
                                        </form>
                                        <span class="text-xs {{ $linea['disponible'] ? 'text-on-surface-variant' : 'font-semibold text-error' }}">
                                            {{ $linea['disponible'] ? 'Existencia disponible: '.number_format($linea['existencia'] / 1000, 3) : 'Existencias insuficientes' }}
                                        </span>
                                    </div>
                                @endif

                                <form method="POST" action="{{ route('cliente.carrito.destroy', $linea['producto_id']) }}" class="self-start">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="min-h-9 rounded-lg px-2 text-sm font-semibold text-error hover:bg-error-container">Quitar</button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </section>

                <aside class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm lg:sticky lg:top-24">
                    <h2 class="text-lg font-bold text-primary">Resumen</h2>
                    <div class="flex items-center justify-between border-t border-outline-variant/40 pt-4">
                        <span class="font-semibold text-on-surface-variant">Total</span>
                        <span class="text-xl font-bold text-on-surface">${{ $total }} MXN</span>
                    </div>
                    @if (! $pagosDisponibles)
                        <p class="rounded-lg bg-surface-container-low p-3 text-sm leading-6 text-on-surface-variant">Pagos en línea no disponibles. Inténtalo más tarde.</p>
                    @elseif (collect($lineas)->every(fn (array $linea): bool => $linea['disponible']))
                        <form method="POST" action="{{ route('cliente.pedidos.store') }}">
                            @csrf
                            <button type="submit" class="min-h-12 w-full rounded-lg bg-primary px-4 py-3 font-bold text-on-primary hover:bg-primary/90">Continuar al pago</button>
                        </form>
                    @else
                        <p class="rounded-lg bg-error-container p-3 text-sm leading-6 text-on-error-container">Ajusta el carrito antes de continuar; hay productos no disponibles o con existencias insuficientes.</p>
                    @endif
                    @error('carrito')
                        <p class="text-sm font-semibold text-error">{{ $message }}</p>
                    @enderror
                    <p class="text-xs leading-5 text-on-surface-variant">Las existencias se reservan durante 30 minutos al iniciar el pago. El pedido se recoge en recepción.</p>
                </aside>
            </div>
        @endif
    </div>
@endsection
