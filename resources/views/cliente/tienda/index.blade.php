@extends('layouts.cliente')

@use('App\Services\Dinero')
@use('Illuminate\Support\Facades\Storage')

@section('title', 'Tienda en línea')

@section('content')
    <div class="flex flex-col gap-6">
        <header class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
            <div class="flex flex-col gap-2">
                <p class="text-sm font-bold uppercase tracking-wider text-secondary">Patitas Felices</p>
                <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Tienda en línea</h1>
                <p class="max-w-2xl leading-7 text-on-surface-variant">Productos para el cuidado de tus mascotas, listos para recoger en recepción.</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <a href="{{ route('cliente.carrito.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">
                    <span class="material-symbols-outlined text-xl" aria-hidden="true">shopping_cart</span>
                    Carrito
                </a>
                <a href="{{ route('cliente.pedidos.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">
                    Mis pedidos
                </a>
            </div>
        </header>

        @if ($productos->isEmpty())
            <section class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-6 text-center shadow-sm">
                <p class="font-semibold text-on-surface">Aún no hay productos publicados.</p>
                <p class="mt-2 text-sm text-on-surface-variant">Vuelve pronto para consultar el catálogo.</p>
            </section>
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($productos as $producto)
                    @php($existencia = $existencias[$producto->id] ?? 0)
                    <article class="flex min-w-0 flex-col overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
                        <a href="{{ route('cliente.tienda.show', $producto) }}" class="group flex flex-1 flex-col focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                            @if ($producto->foto_path)
                                <img src="{{ Storage::disk('public')->url($producto->foto_path) }}" alt="" loading="lazy" class="aspect-[4/3] w-full bg-surface-container-low object-cover">
                            @else
                                <div class="grid aspect-[4/3] place-items-center bg-surface-container-low text-primary" aria-hidden="true">
                                    <span class="material-symbols-outlined text-5xl">inventory_2</span>
                                </div>
                            @endif
                            <div class="flex flex-1 flex-col gap-2 p-4">
                                @if ($producto->categoria)
                                    <span class="text-xs font-bold uppercase tracking-wide text-secondary">{{ $producto->categoria->nombre }}</span>
                                @endif
                                <h2 class="text-lg font-bold text-primary group-hover:underline">{{ $producto->nombre }}</h2>
                                <p class="line-clamp-3 text-sm leading-6 text-on-surface-variant">{{ $producto->descripcion_tienda }}</p>
                                <p class="mt-auto pt-2 text-lg font-bold text-on-surface">${{ Dinero::formatear(Dinero::aCentavos((string) $producto->precio_venta)) }} MXN</p>
                            </div>
                        </a>
                        <div class="flex items-center justify-between gap-3 border-t border-outline-variant/40 px-4 py-3">
                            <span class="text-sm {{ $existencia > 0 ? 'text-on-surface-variant' : 'font-semibold text-error' }}">
                                {{ $existencia > 0 ? 'Disponible para recoger' : 'Agotado' }}
                            </span>
                            @if ($existencia > 0)
                                <form method="POST" action="{{ route('cliente.carrito.store') }}">
                                    @csrf
                                    <input type="hidden" name="producto_id" value="{{ $producto->id }}">
                                    <input type="hidden" name="cantidad" value="1">
                                    <button type="submit" class="inline-flex min-h-10 items-center gap-1 rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-on-primary hover:bg-primary/90">
                                        <span class="material-symbols-outlined text-lg" aria-hidden="true">add_shopping_cart</span>
                                        Agregar
                                    </button>
                                </form>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div>{{ $productos->links() }}</div>
        @endif
    </div>
@endsection
