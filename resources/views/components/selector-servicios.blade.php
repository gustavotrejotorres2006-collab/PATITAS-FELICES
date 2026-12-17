{{--
    Selección de servicios con buscador, categorías y elegidos (`selectorServicios`).
    Las casillas `servicios[]` siguen en la página y solo se ocultan, así el envío y el
    cálculo de horarios no cambian. Sin JavaScript se ve la lista completa.

    Props:
    - servicios: servicios agendables con `categoria` cargada.
    - seleccionados: ids marcados (cadenas).
    - frecuentes: ids de los más usados; vacío = los primeros de la lista.
--}}
@props([
    'servicios',
    'seleccionados' => [],
    'frecuentes' => [],
])
@php
    $frecuentes = collect($frecuentes)->intersect($servicios->pluck('id'))->whenEmpty(fn () => $servicios->take(8)->pluck('id'));
    $categorias = $servicios->filter(fn ($servicio): bool => $servicio->categoria !== null)
        ->groupBy('categoria_id')
        ->sortByDesc(fn ($grupo): int => $grupo->count())
        ->map(fn ($grupo) => $grupo->first()->categoria->nombre);
    $clasePildora = 'inline-flex min-h-10 items-center rounded-full border border-outline-variant px-4 text-sm font-semibold text-primary hover:bg-surface-container-low aria-pressed:border-primary-container aria-pressed:bg-primary-container aria-pressed:text-on-primary';
@endphp

<div x-data="selectorServicios" {{ $attributes->class('flex min-w-0 flex-col gap-3') }}>
    <div x-ref="herramientas" hidden class="flex min-w-0 flex-col gap-3">
        <ul x-ref="chips" aria-label="Servicios elegidos" class="flex flex-wrap gap-2 empty:hidden"></ul>
        <p x-ref="totales" class="text-sm font-semibold text-on-surface" data-total-servicios></p>
        <input x-ref="buscar" type="search" x-on:input="filtrar" x-on:keydown.enter.prevent="filtrar" aria-label="Buscar servicio por nombre" placeholder="Buscar servicio" autocomplete="off" class="campo min-h-12 w-full px-4">
        @if ($categorias->count() > 1)
            <div role="group" aria-label="Categorías de servicio" class="flex flex-wrap gap-2">
                <button type="button" data-categoria="" aria-pressed="true" x-on:click="elegirCategoria" class="{{ $clasePildora }}">Todas</button>
                @foreach ($categorias as $id => $nombre)
                    <button type="button" data-categoria="{{ $id }}" aria-pressed="false" x-on:click="elegirCategoria" class="{{ $clasePildora }}" @if ($loop->index >= 6) hidden data-categoria-extra @endif>{{ $nombre }}</button>
                @endforeach
                @if ($categorias->count() > 6)
                    <button type="button" x-on:click="verCategorias" class="{{ $clasePildora }}">Más ({{ $categorias->count() - 6 }})</button>
                @endif
            </div>
        @endif
        <p x-ref="conteo" role="status" class="text-sm text-on-surface-variant"></p>
    </div>

    <div x-ref="lista" class="grid content-start gap-2 sm:grid-cols-2">
        @forelse ($servicios as $servicio)
            <label data-servicio data-categoria="{{ $servicio->categoria_id }}" data-texto="{{ $servicio->nombre }} {{ $servicio->categoria?->nombre }}" data-nombre="{{ $servicio->nombre }}" data-duracion="{{ $servicio->duracion_minutos }}" data-precio="{{ $servicio->precio }}" @if ($frecuentes->contains($servicio->id)) data-frecuente @endif class="flex min-h-12 items-center gap-3 rounded-2xl border border-outline-variant/60 px-3 py-2 text-sm text-on-surface hover:bg-surface-container-low has-checked:border-primary has-checked:bg-surface-container-low has-focus-visible:ring-2 has-focus-visible:ring-secondary/40">
                <input type="checkbox" name="servicios[]" value="{{ $servicio->id }}" data-nombre="{{ $servicio->nombre }}" @checked(in_array((string) $servicio->id, $seleccionados, true)) class="size-4 shrink-0 accent-primary">
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold">{{ $servicio->nombre }}</span>
                    <span class="block text-xs text-on-surface-variant">{{ $servicio->categoria?->nombre ?? 'Sin categoría' }} · {{ $servicio->duracion_minutos }} min · {{ \App\Services\FormatoNumero::moneda((float) $servicio->precio) }}</span>
                </span>
            </label>
        @empty
            <p class="rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">No hay servicios activos disponibles.</p>
        @endforelse
    </div>
    <p x-ref="vacio" hidden class="text-sm text-on-surface-variant">Sin resultados</p>
    <button x-ref="verTodos" type="button" hidden x-on:click="verTodos" class="inline-flex min-h-11 w-fit items-center rounded-full px-3 text-sm font-semibold text-primary underline"></button>
</div>
