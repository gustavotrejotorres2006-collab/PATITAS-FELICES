{{--
    Marca, contenido, etapa, tamaño y especies de un producto.

    Variables: $marcasProducto, $especiesProducto, $etapasVida, $tamanosMascota
    (InventarioService::opcionesFormularioProducto), $claseCampo y, al editar,
    $producto y $especiesSeleccionadas.
--}}
@php
    $productoActual = $producto ?? null;
    $claseCampo = $claseCampo ?? 'campo min-h-11 w-full min-w-0 px-3';
    $elegidas = array_map('strval', (array) old('especies', $especiesSeleccionadas ?? []));
    $listas = [
        'marca_id' => ['Marca', 'Sin marca', $marcasProducto],
        'etapa_vida' => ['Etapa de vida', 'Sin especificar', $etapasVida],
        'tamano_mascota' => ['Tamaño de la mascota', 'Sin especificar', $tamanosMascota],
    ];
@endphp
<fieldset class="grid min-w-0 gap-4 sm:col-span-2 sm:grid-cols-2">
    <legend class="mb-3 text-sm font-bold text-primary">Clasificación para la tienda</legend>
    <x-campo name="contenido" label="Contenido" class="min-w-0">
        <input id="contenido_producto" name="contenido" value="{{ old('contenido', $productoActual?->getAttribute('contenido')) }}" maxlength="60" placeholder="Por ejemplo, 4 kg" class="{{ $claseCampo }}">
    </x-campo>
    @foreach ($listas as $campo => [$titulo, $vacio, $opciones])
        <x-campo :name="$campo" :label="$titulo" class="min-w-0">
            <select id="{{ $campo }}" name="{{ $campo }}" @if (str_starts_with($campo, 'marca')) data-buscable @endif class="{{ $claseCampo }}">
                <option value="">{{ $vacio }}</option>
                @foreach ($opciones as $valor => $texto)
                    <option value="{{ $valor }}" @selected((string) old($campo, $productoActual?->getAttribute($campo)) === (string) $valor)>{{ $texto }}</option>
                @endforeach
            </select>
        </x-campo>
    @endforeach
    <fieldset x-data="pildorasMas" class="flex min-w-0 flex-col gap-2 sm:col-span-2">
        <legend class="mb-2 text-sm font-semibold text-primary">Especies de destino</legend>
        {{-- Permite desmarcar todas: sin este campo, el servidor conserva las que había. --}}
        <input type="hidden" name="especies[]" value="">
        @if (count($especiesProducto) > 8)
            <input type="search" x-on:input="filtrar" x-on:keydown.enter.prevent="filtrar" aria-label="Buscar especie de destino" placeholder="Buscar especie" class="campo min-h-11 w-full px-4">
        @endif
        <div class="flex flex-wrap gap-2">
            @foreach ($especiesProducto as $id => $nombre)
                <label data-opcion="{{ $nombre }}" class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-full border border-outline-variant px-3 text-sm has-checked:border-primary-container has-checked:bg-secondary-container has-checked:font-semibold has-checked:text-on-secondary-container">
                    <input type="checkbox" name="especies[]" value="{{ $id }}" @checked(in_array((string) $id, $elegidas, true)) class="size-4 accent-primary">
                    {{ $nombre }}
                </label>
            @endforeach
        </div>
        <p x-ref="vacio" hidden class="text-sm text-on-surface-variant">Sin resultados</p>
        @error('especies.*') <p class="text-sm text-error">{{ $message }}</p> @enderror
    </fieldset>
</fieldset>
