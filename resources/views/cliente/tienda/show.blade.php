@extends('layouts.cliente')

@use('App\Services\Dinero')
@use('Illuminate\Support\Facades\Storage')

@section('title', $producto->nombre)

@section('content')
    <div class="flex flex-col gap-6">
        <nav aria-label="Ruta de navegación" class="text-sm text-on-surface-variant">
            <a href="{{ route('cliente.tienda.index') }}" class="font-semibold text-primary hover:underline">Tienda</a>
            <span aria-hidden="true"> / </span>
            <span>{{ $producto->nombre }}</span>
        </nav>

        <article class="grid overflow-hidden rounded-3xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm md:grid-cols-2">
            @if ($producto->foto_path)
                <img src="{{ Storage::disk('public')->url($producto->foto_path) }}" alt="Fotografía de {{ $producto->nombre }}" class="max-h-[34rem] min-h-64 w-full bg-surface-container-low object-contain">
            @else
                <div class="grid min-h-64 place-items-center bg-surface-container-low text-primary" aria-hidden="true">
                    <span class="material-symbols-outlined text-6xl">inventory_2</span>
                </div>
            @endif

            <div class="flex flex-col gap-5 p-5 sm:p-8">
                @if ($producto->categoria)
                    <p class="text-sm font-bold uppercase tracking-wide text-secondary">{{ $producto->categoria->nombre }}</p>
                @endif
                <h1 class="text-3xl font-bold tracking-tight text-primary">{{ $producto->nombre }}</h1>
                <p class="text-2xl font-bold text-on-surface">${{ Dinero::formatear(Dinero::aCentavos((string) $producto->precio_venta)) }} MXN</p>
                <p class="whitespace-pre-line leading-7 text-on-surface-variant">{{ $producto->descripcion_tienda }}</p>
                <p class="text-sm {{ $existencia > 0 ? 'text-on-surface-variant' : 'font-semibold text-error' }}">
                    {{ $existencia > 0 ? 'Disponible para recoger en recepción.' : 'Por el momento no hay existencias disponibles.' }}
                </p>

                @if ($existencia > 0)
                    <form method="POST" action="{{ route('cliente.carrito.store') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        @csrf
                        <input type="hidden" name="producto_id" value="{{ $producto->id }}">
                        <div class="flex flex-col gap-1.5">
                            <label for="cantidad" class="text-sm font-semibold text-on-surface">Cantidad</label>
                            <input id="cantidad" name="cantidad" type="number" min="0.001" max="{{ min(9999.999, $existencia / 1000) }}" step="0.001" value="{{ min(1, $existencia / 1000) }}" required class="min-h-11 w-32 rounded-lg border border-outline-variant bg-surface-container-lowest px-3 py-2 text-on-surface">
                        </div>
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary px-5 py-2 font-semibold text-on-primary hover:bg-primary/90">
                            <span class="material-symbols-outlined text-xl" aria-hidden="true">add_shopping_cart</span>
                            Agregar al carrito
                        </button>
                    </form>
                @endif

                <div class="flex flex-wrap gap-2 border-t border-outline-variant/40 pt-4">
                    <a href="{{ route('cliente.carrito.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">Ver carrito</a>
                    <a href="{{ route('cliente.pedidos.index') }}" class="inline-flex min-h-11 items-center px-4 py-2 text-sm font-semibold text-primary hover:underline">Mis pedidos</a>
                </div>
            </div>
        </article>
    </div>
@endsection
