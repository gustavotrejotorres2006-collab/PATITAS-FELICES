{{--
    Fila de una línea de compra.

    - `indice`: índice de la línea (entero) o el marcador `__INDICE__` dentro
      del `<template>` que clona el script del formulario; el script sustituye
      el marcador en los atributos `name`, `id`, `for` y `aria-describedby`.
    - `linea`: valores previos (`old()`) de la línea; vacío en una fila nueva.
    - `productos`: productos activos seleccionables.
    Los errores se leen de `detalles.{indice}.{campo}`.
--}}
@php
    $clase = 'min-h-11 w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    $campoId = fn (string $campo): string => "detalles-{$indice}-{$campo}";
    $campoNombre = fn (string $campo): string => "detalles[{$indice}][{$campo}]";
    $campoError = fn (string $campo): string => "detalles.{$indice}.{$campo}";
    $productoSeleccionado = (string) ($linea['producto_id'] ?? '');
    $numero = is_int($indice) ? $indice + 1 : '';
@endphp
<fieldset data-linea class="grid min-w-0 grid-cols-1 gap-3 rounded-xl border border-outline-variant/50 bg-surface-container-low p-4 sm:grid-cols-2 lg:grid-cols-6">
    <legend class="px-1 text-sm font-bold text-primary">Línea <span data-numero-linea>{{ $numero }}</span></legend>
    <x-campo :name="$campoError('producto_id')" :id="$campoId('producto_id')" :idError="$campoId('producto_id').'-error'" label="Producto" requerido class="min-w-0 sm:col-span-2">
        <select id="{{ $campoId('producto_id') }}" data-buscable name="{{ $campoNombre('producto_id') }}" required class="{{ $clase }}" @error($campoError('producto_id')) aria-invalid="true" aria-describedby="{{ $campoId('producto_id') }}-error" @enderror>
            <option value="">Selecciona un producto</option>
            @foreach ($productos as $producto)
                <option value="{{ $producto->id }}" @if ($producto->codigo_barras) data-buscar="{{ $producto->codigo_barras }}" @endif @selected($productoSeleccionado === (string) $producto->id)>{{ $producto->codigo }} · {{ $producto->nombre }} ({{ $producto->unidad_base }}){{ $producto->maneja_lote ? ' · requiere lote' : '' }}{{ $producto->maneja_caducidad ? ' · requiere caducidad' : '' }}</option>
            @endforeach
        </select>
    </x-campo>
    <x-campo :name="$campoError('cantidad')" :id="$campoId('cantidad')" :idError="$campoId('cantidad').'-error'" label="Cantidad" requerido class="min-w-0">
        <input id="{{ $campoId('cantidad') }}" name="{{ $campoNombre('cantidad') }}" type="number" min="0.001" step="0.001" value="{{ $linea['cantidad'] ?? '' }}" required class="{{ $clase }}" @error($campoError('cantidad')) aria-invalid="true" aria-describedby="{{ $campoId('cantidad') }}-error" @enderror>
    </x-campo>
    <x-campo :name="$campoError('costo_unitario')" :id="$campoId('costo_unitario')" :idError="$campoId('costo_unitario').'-error'" label="Costo unitario" requerido class="min-w-0">
        <input id="{{ $campoId('costo_unitario') }}" name="{{ $campoNombre('costo_unitario') }}" type="number" min="0" step="0.0001" value="{{ $linea['costo_unitario'] ?? '' }}" required class="{{ $clase }}" @error($campoError('costo_unitario')) aria-invalid="true" aria-describedby="{{ $campoId('costo_unitario') }}-error" @enderror>
    </x-campo>
    <x-campo :name="$campoError('numero_lote')" :id="$campoId('numero_lote')" :idError="$campoId('numero_lote').'-error'" label="Número de lote" class="min-w-0">
        <input id="{{ $campoId('numero_lote') }}" name="{{ $campoNombre('numero_lote') }}" value="{{ $linea['numero_lote'] ?? '' }}" maxlength="255" class="{{ $clase }}" @error($campoError('numero_lote')) aria-invalid="true" aria-describedby="{{ $campoId('numero_lote') }}-error" @enderror>
    </x-campo>
    <x-campo :name="$campoError('fecha_caducidad')" :id="$campoId('fecha_caducidad')" :idError="$campoId('fecha_caducidad').'-error'" label="Caducidad" class="min-w-0">
        <input id="{{ $campoId('fecha_caducidad') }}" name="{{ $campoNombre('fecha_caducidad') }}" type="date" min="{{ now()->toDateString() }}" value="{{ $linea['fecha_caducidad'] ?? '' }}" class="{{ $clase }}" @error($campoError('fecha_caducidad')) aria-invalid="true" aria-describedby="{{ $campoId('fecha_caducidad') }}-error" @enderror>
    </x-campo>
    <div class="flex justify-end sm:col-span-2 lg:col-span-6">
        <button type="button" data-quitar-linea hidden class="inline-flex min-h-10 items-center gap-2 rounded-full border border-error/40 px-3 text-sm font-semibold text-error hover:bg-error/10">Quitar línea</button>
    </div>
</fieldset>
