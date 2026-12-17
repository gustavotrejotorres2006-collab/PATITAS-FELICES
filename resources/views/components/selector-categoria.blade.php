{{--
    Categoría y subcategoría dependientes de un producto (`selectorDependiente`).
    Se envían `categoria_raiz_id` y `categoria_id`; si la subcategoría queda en
    «Solo la categoría», `ProductoRequest` guarda la raíz como categoría.

    Props:
    - categorias: categorías raíz con `subcategorias`.
    - seleccionada: id de la categoría guardada o enviada.
    - clase: clases de los controles.
--}}
@props([
    'categorias',
    'seleccionada' => null,
    'clase' => 'campo min-h-11 w-full min-w-0 px-3',
])
@php
    $elegida = (string) $seleccionada;
    $raiz = collect($categorias)->first(fn ($categoria): bool => (string) $categoria->id === $elegida
        || $categoria->subcategorias->contains(fn ($sub): bool => (string) $sub->id === $elegida));
@endphp

<div x-data="selectorDependiente" {{ $attributes->class('grid min-w-0 gap-4 sm:grid-cols-2') }}>
    <div class="flex min-w-0 flex-col gap-2">
        <label for="categoria_raiz" class="text-sm font-semibold text-primary">Categoría</label>
        <select id="categoria_raiz" data-buscable name="categoria_raiz_id" x-ref="padre" x-on:change="cambiarPadre" class="{{ $clase }}">
            <option value="">Sin categoría</option>
            @foreach ($categorias as $categoria)
                <option value="{{ $categoria->id }}" @selected($raiz?->id === $categoria->id)>{{ $categoria->nombre }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex min-w-0 flex-col gap-2">
        <label for="categoria_id" class="text-sm font-semibold text-primary">Subcategoría</label>
        <select id="categoria_id" data-buscable name="categoria_id" x-ref="hijo" class="{{ $clase }}" @error('categoria_id') aria-invalid="true" aria-describedby="categoria_id-error" @enderror>
            <option value="">Solo la categoría</option>
            @foreach ($categorias as $categoria)
                <optgroup label="{{ $categoria->nombre }}">
                    @if ($categoria->subcategorias->isEmpty())
                        <option value="{{ $categoria->id }}" data-padre="{{ $categoria->id }}" @selected($elegida === (string) $categoria->id)>{{ $categoria->nombre }}</option>
                    @endif
                    @foreach ($categoria->subcategorias as $sub)
                        <option value="{{ $sub->id }}" data-padre="{{ $categoria->id }}" @selected($elegida === (string) $sub->id)>{{ $sub->nombre }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        @error('categoria_id') <p id="categoria_id-error" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
</div>
