{{-- Panel de filtros de la tienda; cada grupo aparece solo si hay opciones. --}}
<div class="flex flex-col gap-4 lg:rounded-2xl lg:border lg:border-tarjeta-borde lg:bg-tarjeta lg:p-4">
    @foreach ([
        ['campo' => 'especie', 'etiqueta' => 'Especie', 'todas' => 'Todas las especies', 'opciones' => $especies],
        ['campo' => 'marca', 'etiqueta' => 'Marca', 'todas' => 'Todas las marcas', 'opciones' => $marcas],
        ['campo' => 'etapa', 'etiqueta' => 'Etapa de vida', 'todas' => 'Cualquier etapa', 'opciones' => $etapas],
        ['campo' => 'tamano', 'etiqueta' => 'Tamaño de la mascota', 'todas' => 'Cualquier tamaño', 'opciones' => $tamanos],
    ] as $grupo)
        @if ($grupo['opciones'])
            <x-campo-filtro :para="'tienda-'.$grupo['campo']" :etiqueta="$grupo['etiqueta']">
                <select id="tienda-{{ $grupo['campo'] }}" @if (count($grupo['opciones']) > 15) data-buscable @endif form="tienda-filtros" name="{{ $grupo['campo'] }}" class="campo min-h-11 w-full px-3 py-2 text-sm">
                    <option value="">{{ $grupo['todas'] }}</option>
                    @foreach ($grupo['opciones'] as $valor => $texto)
                        <option value="{{ $valor }}" @selected((string) request()->query($grupo['campo']) === (string) $valor)>{{ $texto }}</option>
                    @endforeach
                </select>
            </x-campo-filtro>
        @endif
    @endforeach

    <fieldset class="flex min-w-0 flex-col gap-1.5">
        <legend class="mb-1.5 text-sm font-semibold text-primary">Precio (MXN)</legend>
        <div class="flex items-center gap-2">
            <label for="tienda-precio-min" class="sr-only">Precio mínimo</label>
            <input id="tienda-precio-min" form="tienda-filtros" name="precio_min" type="number" min="0" step="1" inputmode="numeric" placeholder="Mín." value="{{ request()->query('precio_min') }}" class="campo min-h-11 w-0 flex-1 px-3 py-2 text-sm">
            <span aria-hidden="true">–</span>
            <label for="tienda-precio-max" class="sr-only">Precio máximo</label>
            <input id="tienda-precio-max" form="tienda-filtros" name="precio_max" type="number" min="0" step="1" inputmode="numeric" placeholder="Máx." value="{{ request()->query('precio_max') }}" class="campo min-h-11 w-0 flex-1 px-3 py-2 text-sm">
        </div>
    </fieldset>

    <label class="flex min-h-11 items-center gap-3 text-sm font-semibold text-on-surface">
        <input form="tienda-filtros" name="disponible" type="checkbox" value="1" @checked(request()->boolean('disponible')) class="size-5 rounded border-outline">
        Solo disponibles
    </label>

    <button type="submit" form="tienda-filtros" class="inline-flex min-h-12 items-center justify-center rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary">Aplicar filtros</button>
</div>
