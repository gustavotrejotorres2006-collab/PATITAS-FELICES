{{--
    Fila de una línea de venta (producto o servicio).

    - `tipo`: `producto` o `servicio`; define el arreglo (`productos[]` o
      `servicios[]`), el catálogo y el paso de la cantidad.
    - `indice`: índice de la línea (entero) o el marcador `__INDICE__` dentro
      del `<template>` que clona el script del formulario.
    - `linea`: valores previos (`old()`) de la línea; vacío en una fila nueva.
    - `catalogo`: productos vendibles o servicios activos. Su `data-precio`
      (centavos) solo alimenta el total estimado del formulario.
    Los errores se leen de `{arreglo}.{indice}.{campo}`.
--}}
@use('App\Services\Dinero')
@php
    $esProducto = $tipo === 'producto';
    $arreglo = $esProducto ? 'productos' : 'servicios';
    $llave = $esProducto ? 'producto_id' : 'servicio_id';
    $clase = 'min-h-11 w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    $campoId = fn (string $campo): string => "{$arreglo}-{$indice}-{$campo}";
    $campoNombre = fn (string $campo): string => "{$arreglo}[{$indice}][{$campo}]";
    $campoError = fn (string $campo): string => "{$arreglo}.{$indice}.{$campo}";
    $seleccionado = (string) ($linea[$llave] ?? '');
    $numero = is_int($indice) ? $indice + 1 : '';
@endphp
<fieldset data-linea data-tipo="{{ $tipo }}" class="grid min-w-0 grid-cols-1 gap-3 rounded-xl border border-outline-variant/50 bg-surface-container-low p-4 sm:grid-cols-[1fr_10rem_auto] sm:items-end">
    <legend class="px-1 text-sm font-bold text-primary">{{ $esProducto ? 'Producto' : 'Servicio' }} <span data-numero-linea>{{ $numero }}</span></legend>
    <x-campo :name="$campoError($llave)" :id="$campoId($llave)" :idError="$campoId($llave).'-error'" :label="$esProducto ? 'Producto' : 'Servicio'" class="min-w-0">
        <select id="{{ $campoId($llave) }}" name="{{ $campoNombre($llave) }}" data-articulo data-buscable class="{{ $clase }}" @error($campoError($llave)) aria-invalid="true" aria-describedby="{{ $campoId($llave) }}-error" @enderror>
            <option value="">Selecciona {{ $esProducto ? 'un producto' : 'un servicio' }}</option>
            @foreach ($catalogo as $articulo)
                @php($precio = Dinero::aCentavos((string) ($esProducto ? $articulo->precio_venta : $articulo->precio)))
                <option value="{{ $articulo->id }}" data-precio="{{ $precio }}" @if ($esProducto && $articulo->codigo_barras) data-buscar="{{ $articulo->codigo_barras }}" @endif @selected($seleccionado === (string) $articulo->id)>{{ $articulo->codigo }} · {{ $articulo->nombre }} · {{ Dinero::formatear($precio) }}@if ($esProducto) · existencia {{ \App\Services\FormatoNumero::cantidad((float) ($articulo->existencia ?? 0)) }} {{ $articulo->unidad_base }}@endif</option>
            @endforeach
        </select>
    </x-campo>
    <x-campo :name="$campoError('cantidad')" :id="$campoId('cantidad')" :idError="$campoId('cantidad').'-error'" label="Cantidad" class="min-w-0">
        <input id="{{ $campoId('cantidad') }}" name="{{ $campoNombre('cantidad') }}" type="number" inputmode="decimal" min="{{ $esProducto ? '0.001' : '1' }}" max="{{ $esProducto ? \App\Services\VentaService::CANTIDAD_MAXIMA : '99' }}" step="{{ $esProducto ? '0.001' : '1' }}" value="{{ $linea['cantidad'] ?? '1' }}" data-cantidad class="{{ $clase }}" @error($campoError('cantidad')) aria-invalid="true" aria-describedby="{{ $campoId('cantidad') }}-error" @enderror>
    </x-campo>
    <button type="button" data-quitar-linea hidden class="inline-flex min-h-11 items-center justify-center rounded-full border border-error/40 px-3 text-sm font-semibold text-error hover:bg-error/10">Quitar</button>
</fieldset>
