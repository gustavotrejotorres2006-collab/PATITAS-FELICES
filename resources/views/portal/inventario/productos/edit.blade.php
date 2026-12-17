@extends('layouts.portal')

@section('title', 'Editar producto')
@section('page-heading', 'Editar producto')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">Inventario</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page" class="break-words">{{ $producto->nombre }}</span>
    </nav>
@endsection

@section('content')
    @php
        $claseCampo = 'campo min-h-12 w-full min-w-0 px-4 py-3';
        $categoriaSeleccionada = (string) old('categoria_id', $producto->categoria_id ?? '');
        $activo = $producto->estado === 'activo';
        $banderas = [
            'venta_publico' => 'Disponible para venta al público',
            'uso_interno' => 'Uso interno de la clínica',
            'maneja_lote' => 'Requiere número de lote al recibir',
            'maneja_caducidad' => 'Requiere fecha de caducidad al recibir',
        ];
        $bloqueadas = $tieneLotes ? ['maneja_lote', 'maneja_caducidad'] : [];
        $describeUnidad = trim(($tieneLotes ? 'unidad_base-ayuda ' : '').($errors->has('unidad_base') ? 'unidad_base-error' : ''));
    @endphp
    <section class="mx-auto flex max-w-2xl min-w-0 flex-col gap-6">
        <x-alerta-exito />
        <x-alerta-errores :excepto="['codigo', 'codigo_barras', 'nombre', 'categoria_id', 'unidad_base', 'costo_referencia', 'precio_venta', 'stock_minimo', 'stock_optimo', 'descripcion', 'publicado_tienda', 'descripcion_tienda', 'foto', 'contenido', 'marca_id', 'etapa_vida', 'tamano_mascota', 'especies.*']" />
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h2 class="text-2xl font-bold break-words text-primary">{{ $producto->nombre }}</h2>
                <p class="mt-1 text-on-surface-variant">Producto {{ $activo ? 'activo' : 'inactivo' }}{{ $producto->vacuna ? ' · Vinculado a la vacuna '.$producto->vacuna->nombre : '' }}. Los productos no se eliminan: desactívalo para dejar de comprarlo y consumirlo sin perder su historial.</p>
                <a href="{{ route('portal.inventario.productos.kardex', $producto) }}" class="mt-2 inline-flex min-h-10 items-center gap-2 text-sm font-semibold text-primary">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">summarize</span>
                    Ver kardex
                </a>
            </div>
            @include('portal.inventario.partials.estado', [
                'accion' => route('portal.inventario.productos.estado', $producto),
                'activo' => $activo,
                'mensajeDesactivar' => "¿Desactivar el producto {$producto->nombre}? No se podrá comprar ni consumir hasta que lo actives de nuevo.",
                'mensajeActivar' => "¿Activar el producto {$producto->nombre}? Volverá a estar disponible para compras y salidas.",
            ])
        </div>
        <form method="POST" action="{{ route('portal.inventario.productos.update', $producto) }}" enctype="multipart/form-data" class="tarjeta-bento flex min-w-0 flex-col gap-5 p-5 sm:p-7">
            @csrf
            @method('PUT')
            <nav aria-label="Secciones del producto" class="hidden flex-wrap gap-2 lg:flex">
                @foreach (['datos' => 'Datos', 'clasificacion' => 'Categoría y clasificación', 'precios' => 'Precios y existencias', 'tienda' => 'Tienda y foto', 'uso' => 'Uso y control'] as $seccion => $titulo)
                    <a href="#seccion-{{ $seccion }}" class="inline-flex min-h-10 items-center rounded-full border border-outline-variant px-4 text-sm font-semibold text-primary hover:bg-surface-container-low">{{ $titulo }}</a>
                @endforeach
            </nav>
            <details open id="seccion-datos">
                <summary class="hidden min-h-11 cursor-pointer items-center justify-between gap-2 border-b border-outline-variant/40 text-base font-bold text-primary lg:flex">Datos<span class="material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                <div class="flex min-w-0 flex-col gap-5 lg:pt-4">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-campo name="codigo" label="Código" requerido class="min-w-0">
                    <input id="codigo" name="codigo" value="{{ old('codigo', $producto->codigo) }}" maxlength="100" required class="{{ $claseCampo }}" @error('codigo') aria-invalid="true" aria-describedby="codigo-error" @enderror>
                </x-campo>
                <x-campo name="codigo_barras" label="Código de barras" class="min-w-0">
                    <input id="codigo_barras" name="codigo_barras" value="{{ old('codigo_barras', $producto->codigo_barras) }}" maxlength="100" class="{{ $claseCampo }}" @error('codigo_barras') aria-invalid="true" aria-describedby="codigo_barras-error" @enderror>
                </x-campo>
            </div>
            <x-campo name="nombre" label="Nombre" requerido>
                <input id="nombre" name="nombre" value="{{ old('nombre', $producto->nombre) }}" maxlength="255" required class="{{ $claseCampo }}" @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror>
            </x-campo>
                </div>
            </details>
            <details open id="seccion-clasificacion">
                <summary class="hidden min-h-11 cursor-pointer items-center justify-between gap-2 border-b border-outline-variant/40 text-base font-bold text-primary lg:flex">Categoría y clasificación<span class="material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                <div class="flex min-w-0 flex-col gap-5 lg:pt-4">
            <div class="grid gap-5 sm:grid-cols-2">
                @isset($categoriasJerarquia)
                    <x-selector-categoria :categorias="$categoriasJerarquia" :seleccionada="$categoriaSeleccionada" :clase="$claseCampo" class="sm:col-span-2" />
                @else
                    <x-campo name="categoria_id" label="Categoría" class="min-w-0">
                        <select id="categoria_id" data-buscable name="categoria_id" class="{{ $claseCampo }}" @error('categoria_id') aria-invalid="true" aria-describedby="categoria_id-error" @enderror>
                            <option value="">Sin categoría</option>
                            @foreach ($categorias as $categoria)
                                <option value="{{ $categoria->id }}" @selected($categoriaSeleccionada === (string) $categoria->id)>{{ $categoria->nombre }}{{ $categoria->activo ? '' : ' (inactiva)' }}</option>
                            @endforeach
                        </select>
                    </x-campo>
                @endisset
                <x-campo name="unidad_base" label="Unidad base" requerido class="min-w-0" :ayuda="$tieneLotes ? 'No se puede cambiar: el producto ya tiene lotes registrados.' : null">
                    <input id="unidad_base" name="unidad_base" value="{{ old('unidad_base', $producto->unidad_base) }}" maxlength="50" required @readonly($tieneLotes) class="{{ $claseCampo }} read-only:bg-surface-container-low read-only:text-on-surface-variant" @error('unidad_base') aria-invalid="true" @enderror @if ($describeUnidad !== '') aria-describedby="{{ $describeUnidad }}" @endif>
                </x-campo>
                @isset($marcasProducto)
                    @include('portal.inventario.partials.clasificacion')
                @endisset
            </div>
                </div>
            </details>
            <details open id="seccion-precios">
                <summary class="hidden min-h-11 cursor-pointer items-center justify-between gap-2 border-b border-outline-variant/40 text-base font-bold text-primary lg:flex">Precios y existencias<span class="material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                <div class="flex min-w-0 flex-col gap-5 lg:pt-4">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-campo name="costo_referencia" label="Costo de referencia" requerido class="min-w-0">
                    <input id="costo_referencia" name="costo_referencia" type="number" min="0" max="99999999.99" step="0.01" value="{{ old('costo_referencia', $producto->costo_referencia) }}" required class="{{ $claseCampo }}" @error('costo_referencia') aria-invalid="true" aria-describedby="costo_referencia-error" @enderror>
                </x-campo>
                <x-campo name="precio_venta" label="Precio de venta" requerido class="min-w-0">
                    <input id="precio_venta" name="precio_venta" type="number" min="0" max="99999999.99" step="0.01" value="{{ old('precio_venta', $producto->precio_venta) }}" required class="{{ $claseCampo }}" @error('precio_venta') aria-invalid="true" aria-describedby="precio_venta-error" @enderror>
                </x-campo>
                <x-campo name="stock_minimo" label="Stock mínimo" requerido class="min-w-0">
                    <input id="stock_minimo" name="stock_minimo" type="number" min="0" step="0.001" value="{{ old('stock_minimo', \App\Services\FormatoNumero::cantidadParaCampo($producto->stock_minimo)) }}" required class="{{ $claseCampo }}" @error('stock_minimo') aria-invalid="true" aria-describedby="stock_minimo-error" @enderror>
                </x-campo>
                <x-campo name="stock_optimo" label="Capacidad óptima" :requerido="$producto->vacuna !== null" class="min-w-0" :ayuda="$producto->vacuna ? 'Obligatoria para las vacunas: activa la alerta al 15 %.' : null">
                    <input id="stock_optimo" name="stock_optimo" type="number" min="0.001" step="0.001" value="{{ old('stock_optimo', \App\Services\FormatoNumero::cantidadParaCampo($producto->stock_optimo)) }}" @required($producto->vacuna !== null) class="{{ $claseCampo }}" @error('stock_optimo') aria-invalid="true" aria-describedby="stock_optimo-error" @enderror>
                </x-campo>
            </div>
                </div>
            </details>
            <details open id="seccion-tienda">
                <summary class="hidden min-h-11 cursor-pointer items-center justify-between gap-2 border-b border-outline-variant/40 text-base font-bold text-primary lg:flex">Tienda y foto<span class="material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                <div class="flex min-w-0 flex-col gap-5 lg:pt-4">
            <x-campo name="descripcion" label="Descripción">
                <textarea id="descripcion" name="descripcion" rows="3" maxlength="2000" class="campo w-full min-w-0 px-4 py-3">{{ old('descripcion', $producto->descripcion) }}</textarea>
            </x-campo>
            <x-campo name="descripcion_tienda" label="Descripción para la tienda" :ayuda="'Obligatoria para publicar el producto.'">
                <textarea id="descripcion_tienda" name="descripcion_tienda" rows="3" maxlength="2000" class="campo w-full min-w-0 px-4 py-3" @error('descripcion_tienda') aria-invalid="true" aria-describedby="descripcion_tienda-error" @enderror>{{ old('descripcion_tienda', $producto->descripcion_tienda) }}</textarea>
            </x-campo>
            <label class="flex items-center gap-3 rounded-lg bg-surface-container-low px-3 py-2 text-sm text-on-surface">
                <input type="hidden" name="publicado_tienda" value="0">
                <input type="checkbox" name="publicado_tienda" value="1" @checked((bool) old('publicado_tienda', $producto->publicado_tienda)) class="size-4 accent-primary">
                Publicar en la tienda en línea
            </label>
            @if ($producto->foto_path)
                <img src="{{ Storage::disk('public')->url($producto->foto_path) }}" alt="Fotografía actual de {{ $producto->nombre }}" class="max-h-56 w-fit max-w-full rounded-xl object-contain">
            @endif
            <x-campo name="foto" label="Cambiar fotografía" :ayuda="'JPEG, PNG o WebP; máximo 2 MB.'">
                <input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp" class="{{ $claseCampo }}" @error('foto') aria-invalid="true" aria-describedby="foto-error" @enderror>
            </x-campo>
                </div>
            </details>
            <details open id="seccion-uso">
                <summary class="hidden min-h-11 cursor-pointer items-center justify-between gap-2 border-b border-outline-variant/40 text-base font-bold text-primary lg:flex">Uso y control<span class="material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
                <div class="flex min-w-0 flex-col gap-5 lg:pt-4">
            <fieldset class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                <legend class="mb-2 text-sm font-semibold text-primary">Uso y control</legend>
                @foreach ($banderas as $campo => $etiqueta)
                    @php($bloqueada = in_array($campo, $bloqueadas, true))
                    <label class="flex min-w-0 items-center gap-3 rounded-lg bg-surface-container-low px-3 py-2 text-sm text-on-surface">
                        @if ($bloqueada)
                            <input type="hidden" name="{{ $campo }}" value="{{ $producto->{$campo} ? '1' : '0' }}">
                            <input type="checkbox" @checked($producto->{$campo}) disabled class="size-4 accent-primary">
                        @else
                            <input type="hidden" name="{{ $campo }}" value="0">
                            <input type="checkbox" name="{{ $campo }}" value="1" @checked((bool) old($campo, $producto->{$campo})) class="size-4 accent-primary">
                        @endif
                        <span class="min-w-0">{{ $etiqueta }}</span>
                    </label>
                @endforeach
                @if ($tieneLotes)
                    <p class="text-sm text-on-surface-variant sm:col-span-2">La unidad base y el control por lote y caducidad no se pueden cambiar porque el producto ya tiene lotes registrados.</p>
                @endif
            </fieldset>
                </div>
            </details>
            <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.inventario.index') }}" class="inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <x-boton>Guardar cambios</x-boton>
            </div>
        </form>
    </section>
@endsection
