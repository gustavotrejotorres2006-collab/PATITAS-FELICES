@extends('layouts.portal')

@use('App\Services\FormatoNumero')
@use('App\Services\Dinero')

@section('title', 'Control de inventario')
@section('page-heading', 'Control de inventario')
@section('meta-description', 'Administra productos, compras, salidas y existencias de la clínica.')

@section('portal-header-actions')
    <a href="{{ route('portal.inventario.compras.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
        Registrar entrada
    </a>
    <a href="{{ route('portal.inventario.proveedores.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">inventory_2</span>
        Proveedores
    </a>
    <a href="{{ route('portal.inventario.reportes') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">summarize</span>
        Reporte oficial
    </a>
@endsection

@section('content')
    <x-alerta-exito variante="destacada" class="mb-5" />
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($productosCriticos->isNotEmpty())
        <section role="alert" class="mb-6 rounded-2xl border border-error/30 bg-error-container p-5 text-on-error-container shadow-sm">
            <h2 class="font-bold">Alerta crítica de vacunas</h2>
            <p class="mt-1 text-sm leading-6">
                El inventario de estos productos está al 15% o menos de su capacidad óptima:
                {{ $productosCriticos->pluck('nombre')->join(', ') }}.
            </p>
        </section>
    @endif

    {{-- En escritorio cada tarea va en su panel; en móvil se ve todo seguido, como siempre. --}}
    <div x-data="pestanas" data-inicial="{{ $errors->any() && old('formulario') === 'producto' ? 'producto' : ($errors->any() && old('formulario') === 'proveedor' ? 'proveedor' : 'existencias') }}">
    <div x-ref="barra" hidden class="mb-5 hidden gap-2 lg:flex lg:flex-wrap" role="group" aria-label="Secciones de inventario">
        @foreach (['existencias' => 'Existencias', 'producto' => 'Registrar producto', 'proveedor' => 'Proveedor', 'entrada' => 'Entrada', 'consumo' => 'Consumo'] as $clave => $titulo)
            <button type="button" data-pestana="{{ $clave }}" x-on:click="elegir" class="inline-flex min-h-11 items-center rounded-full border border-outline-variant px-4 text-sm font-semibold text-primary hover:bg-surface-container-low aria-pressed:border-primary-container aria-pressed:bg-primary-container aria-pressed:text-on-primary">{{ $titulo }}</button>
        @endforeach
    </div>

    <div data-panel="existencias">
    {{-- Aparece cuando el controlador entrega el contexto de búsqueda. --}}
    @isset($chips)
        <x-buscador :ordenes="$ordenes ?? []" :orden="$orden ?? null" :accion="route('portal.inventario.index')" id="inventario" etiqueta="Buscar productos" placeholder="Nombre, código o código de barras" :chips="$chips" :url-limpiar="$urlLimpiar ?? null" :total="$productos->total()" class="mb-5">
            <x-slot:filtros>
                {{-- Son demasiadas categorías para píldoras: van en una lista. --}}
                @isset($filtroCategorias)
                    <x-filtro-select campo="categoria_id" etiqueta="Categoría" :opciones="$filtroCategorias" todas="Todas las categorías" />
                @endisset
                <x-filtro-select campo="estado" etiqueta="Estado" :opciones="['activo' => 'Activos', 'inactivo' => 'Inactivos']" todas="Activos e inactivos" />
                @isset($existenciasDisponibles)
                    <x-filtro-select campo="existencias" etiqueta="Existencias" :opciones="$existenciasDisponibles" todas="Cualquier existencia" />
                @endisset
                <x-filtro-select campo="tienda" etiqueta="Tienda en línea" :opciones="['publicado' => 'Publicado', 'no_publicado' => 'No publicado']" />
            </x-slot:filtros>
        </x-buscador>
    @endisset

    <section aria-label="Existencias actuales" class="tarjeta-bento overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-outline-variant/40 px-5 py-4 sm:px-6">
            <div>
                <h2 class="font-bold text-primary">Existencias actuales</h2>
                <p class="mt-1 text-sm text-on-surface-variant">Las salidas consumen primero el lote con caducidad más próxima.</p>
            </div>
            <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $productos->total() }} productos</span>
        </div>
        @if ($productos->isEmpty())
            <p class="px-5 py-10 text-center text-sm text-on-surface-variant">Todavía no hay productos registrados.</p>
        @else
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[62rem] border-collapse text-left text-sm">
                    <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-semibold">Producto</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Código</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Existencia</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Mínimo</th>
                            <th scope="col" class="px-5 py-3 text-right font-semibold">Precio de venta</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Estado</th>
                            <th scope="col" class="px-5 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant/40">
                        @foreach ($productos as $producto)
                            @php($stockActual = (float) ($producto->stock_actual ?? 0))
                            @php($esCritico = $productosCriticos->contains('id', $producto->id))
                            <tr>
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-on-surface">{{ $producto->nombre }}</p>
                                    <p class="mt-1 text-xs text-on-surface-variant">{{ $producto->vacuna?->nombre ?? $producto->categoria?->nombre ?? 'Sin categoría' }}</p>
                                </td>
                                <td class="px-5 py-4 text-on-surface-variant">{{ $producto->codigo }}</td>
                                <td class="px-5 py-4 font-semibold text-on-surface">{{ FormatoNumero::cantidad($stockActual) }} {{ $producto->unidad_base }}</td>
                                <td class="px-5 py-4 text-on-surface-variant">{{ FormatoNumero::cantidad((float) $producto->stock_minimo) }} {{ $producto->unidad_base }}</td>
                                <td class="px-5 py-4 text-right whitespace-nowrap text-on-surface">{{ $producto->precio_venta !== null ? Dinero::formatear(Dinero::aCentavos((string) $producto->precio_venta)) : '—' }}</td>
                                <td class="px-5 py-4">
                                    @if ($producto->estado !== 'activo')
                                        <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">Inactivo</span>
                                    @elseif ($esCritico)
                                        <span class="rounded-full bg-error-container px-3 py-1 text-xs font-semibold text-on-error-container">Vacuna en nivel crítico</span>
                                    @elseif ($stockActual <= (float) $producto->stock_minimo)
                                        <span class="rounded-full bg-error-container/70 px-3 py-1 text-xs font-semibold text-on-error-container">Stock bajo</span>
                                    @else
                                        <span class="rounded-full bg-secondary-container px-3 py-1 text-xs font-semibold text-on-secondary-container">Disponible</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    <div class="flex justify-end gap-2">
                                        <a href="{{ route('portal.inventario.productos.edit', $producto) }}" class="inline-flex min-h-10 items-center gap-1 rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low" aria-label="Editar {{ $producto->nombre }}">
                                            <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
                                            Editar
                                        </a>
                                        <a href="{{ route('portal.inventario.productos.kardex', $producto) }}" class="inline-flex min-h-10 items-center gap-1 rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low" aria-label="Kardex de {{ $producto->nombre }}">
                                            <span class="material-symbols-outlined text-lg" aria-hidden="true">summarize</span>
                                            Kardex
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-outline-variant/40 px-5 py-4">{{ $productos->links() }}</div>
        @endif
    </section>
    </div>

    <section class="mt-8 grid grid-cols-1 gap-6 xl:grid-cols-2 lg:mt-0 lg:grid-cols-1 xl:grid-cols-1">
        <article data-panel="producto" class="tarjeta-bento min-w-0 max-w-4xl p-5 sm:p-6">
            <h2 class="text-lg font-bold text-primary">Registrar producto</h2>
            <p class="mt-1 text-sm text-on-surface-variant">Vincula las vacunas clínicas con su producto de inventario para descontar existencias al aplicarlas.</p>
            <form method="POST" action="{{ route('portal.inventario.productos.store') }}" enctype="multipart/form-data" x-data="asistentePasos" class="mt-5 grid grid-cols-1 gap-4 sm:grid-cols-2">
                @csrf
                <input type="hidden" name="formulario" value="producto">
                <x-barra-pasos :pasos="[['Datos', '#nombre'], ['Precio y existencias', '#precio_venta'], ['Tienda y foto', null]]" class="sm:col-span-2" />
                <div data-paso="1" class="flex flex-col gap-2">
                    <label for="codigo" class="text-sm font-semibold text-primary">Código</label>
                    <input id="codigo" name="codigo" value="{{ old('codigo') }}" required maxlength="100" class="campo min-h-11 px-3">
                </div>
                <div data-paso="1" class="flex flex-col gap-2">
                    <label for="nombre" class="text-sm font-semibold text-primary">Nombre</label>
                    <input id="nombre" name="nombre" value="{{ old('formulario') === 'producto' ? old('nombre') : '' }}" required maxlength="255" class="campo min-h-11 px-3">
                </div>
                @isset($categoriasJerarquia)
                    <x-selector-categoria data-paso="1" :categorias="$categoriasJerarquia" :seleccionada="old('categoria_id')" class="sm:col-span-2" />
                @else
                    <div data-paso="1" class="flex flex-col gap-2">
                        <label for="categoria_id" class="text-sm font-semibold text-primary">Categoría</label>
                        <select id="categoria_id" name="categoria_id" class="campo min-h-11 w-full min-w-0 px-3">
                            <option value="">Sin categoría</option>
                            @foreach ($categorias as $categoria)
                                <option value="{{ $categoria->id }}" @selected(old('categoria_id') == $categoria->id)>{{ $categoria->nombre }}</option>
                            @endforeach
                        </select>
                    </div>
                @endisset
                <div data-paso="1" class="flex flex-col gap-2">
                    <label for="unidad_base" class="text-sm font-semibold text-primary">Unidad base</label>
                    <input id="unidad_base" name="unidad_base" value="{{ old('unidad_base', 'pieza') }}" required maxlength="50" class="campo min-h-11 px-3">
                </div>
                @isset($marcasProducto)
                    <div data-paso="1" class="contents">
                        @include('portal.inventario.partials.clasificacion')
                    </div>
                @endisset
                <div data-paso="2" class="flex flex-col gap-2">
                    <label for="costo_referencia" class="text-sm font-semibold text-primary">Costo de referencia</label>
                    <input id="costo_referencia" name="costo_referencia" type="number" min="0" step="0.01" value="{{ old('costo_referencia', '0.00') }}" required class="campo min-h-11 px-3">
                </div>
                <div data-paso="2" class="flex flex-col gap-2">
                    <label for="precio_venta" class="text-sm font-semibold text-primary">Precio de venta</label>
                    <input id="precio_venta" name="precio_venta" type="number" min="0" step="0.01" value="{{ old('precio_venta', '0.00') }}" required class="campo min-h-11 px-3">
                </div>
                <div data-paso="2" class="flex flex-col gap-2">
                    <label for="stock_minimo" class="text-sm font-semibold text-primary">Stock mínimo</label>
                    <input id="stock_minimo" name="stock_minimo" type="number" min="0" step="0.001" value="{{ old('stock_minimo', '0') }}" required class="campo min-h-11 px-3">
                </div>
                <div data-paso="2" class="flex flex-col gap-2">
                    <label for="stock_optimo" class="text-sm font-semibold text-primary">Capacidad óptima</label>
                    <input id="stock_optimo" name="stock_optimo" type="number" min="0.001" step="0.001" value="{{ old('stock_optimo') }}" class="campo min-h-11 px-3">
                </div>
                <div data-paso="2" class="flex flex-col gap-2 sm:col-span-2">
                    <label for="vacuna_id" class="text-sm font-semibold text-primary">Vincular al catálogo clínico de vacunas (opcional)</label>
                    <select id="vacuna_id" name="vacuna_id" class="campo min-h-11 w-full min-w-0 px-3">
                        <option value="">No es una vacuna clínica</option>
                        @foreach ($vacunas as $vacuna)
                            <option value="{{ $vacuna->id }}" @selected(old('vacuna_id') == $vacuna->id)>{{ $vacuna->nombre }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-on-surface-variant">Las vacunas requieren capacidad óptima para activar la alerta al 15%.</p>
                </div>
                <div data-paso="2" class="grid grid-cols-1 gap-2 sm:col-span-2 sm:grid-cols-2">
                    @foreach ([
                        'venta_publico' => 'Disponible para venta al público',
                        'uso_interno' => 'Uso interno de la clínica',
                        'maneja_lote' => 'Requiere número de lote al recibir',
                        'maneja_caducidad' => 'Requiere fecha de caducidad al recibir',
                    ] as $field => $label)
                        <label class="flex items-center gap-3 rounded-lg bg-surface-container-low px-3 py-2 text-sm text-on-surface">
                            <input type="hidden" name="{{ $field }}" value="0">
                            <input type="checkbox" name="{{ $field }}" value="1" @checked(old($field, in_array($field, ['venta_publico', 'maneja_lote', 'maneja_caducidad'], true))) class="size-4 accent-primary">
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                <div data-paso="3" class="flex flex-col gap-2 sm:col-span-2">
                    <label for="descripcion_tienda" class="text-sm font-semibold text-primary">Descripción para la tienda</label>
                    <textarea id="descripcion_tienda" name="descripcion_tienda" rows="3" maxlength="2000" class="campo min-h-24 px-3 py-2">{{ old('formulario') === 'producto' ? old('descripcion_tienda') : '' }}</textarea>
                </div>
                <label data-paso="3" class="flex items-center gap-3 rounded-lg bg-surface-container-low px-3 py-2 text-sm text-on-surface sm:col-span-2">
                    <input type="hidden" name="publicado_tienda" value="0">
                    <input type="checkbox" name="publicado_tienda" value="1" @checked(old('formulario') === 'producto' && old('publicado_tienda')) class="size-4 accent-primary">
                    Publicar en la tienda en línea
                </label>
                <div data-paso="3" class="flex flex-col gap-2 sm:col-span-2">
                    <label for="foto" class="text-sm font-semibold text-primary">Fotografía del producto (JPEG, PNG o WebP; máximo 2 MB)</label>
                    <input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp" class="campo min-h-11 px-3 py-2">
                </div>
                <button type="submit" data-paso="3" class="min-h-11 rounded-lg bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary sm:col-span-2">Guardar producto</button>
                <x-controles-pasos class="sm:col-span-2" />
            </form>
        </article>

        <div class="flex min-w-0 max-w-4xl flex-col gap-6 lg:contents">
            <article data-panel="proveedor" class="tarjeta-bento min-w-0 max-w-4xl p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Registrar proveedor</h2>
                <form method="POST" action="{{ route('portal.inventario.proveedores.store') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @csrf
                    <input type="hidden" name="formulario" value="proveedor">
                    <label class="flex flex-col gap-2 text-sm font-semibold text-primary sm:col-span-2">
                        Nombre
                        <input name="nombre" value="{{ old('formulario') === 'proveedor' ? old('nombre') : '' }}" required maxlength="255" class="campo min-h-11 px-3 font-normal">
                    </label>
                    <label class="flex flex-col gap-2 text-sm font-semibold text-primary">
                        Teléfono
                        <input name="telefono" value="{{ old('telefono') }}" maxlength="50" class="campo min-h-11 px-3 font-normal">
                    </label>
                    <label class="flex flex-col gap-2 text-sm font-semibold text-primary">
                        Correo
                        <input name="email" type="email" value="{{ old('email') }}" maxlength="255" class="campo min-h-11 px-3 font-normal">
                    </label>
                    <button type="submit" class="min-h-11 rounded-lg border border-outline px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low sm:col-span-2">Guardar proveedor</button>
                </form>
            </article>

            <article data-panel="entrada" class="tarjeta-bento min-w-0 max-w-4xl p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Entrada de mercancía</h2>
                <p class="mt-1 text-sm text-on-surface-variant">Registra compras de una o varias líneas: cada línea crea un lote y un movimiento auditable de entrada.</p>
                <div class="mt-4 flex flex-wrap gap-3">
                    <a href="{{ route('portal.inventario.compras.create') }}" class="inline-flex min-h-11 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
                        Registrar entrada
                    </a>
                    <a href="{{ route('portal.inventario.compras.index') }}" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-outline px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">inventory_2</span>
                        Ver compras
                    </a>
                </div>
            </article>

            <article data-panel="consumo" class="tarjeta-bento min-w-0 max-w-4xl p-5 sm:p-6">
                <h2 class="text-lg font-bold text-primary">Registrar consumo</h2>
                <p class="mt-1 text-sm text-on-surface-variant">El sistema asigna las unidades de los lotes con caducidad más próxima y no permite salidas superiores a las existencias.</p>
                <form method="POST" action="{{ route('portal.inventario.consumos.store') }}" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @csrf
                    <label class="flex flex-col gap-2 text-sm font-semibold text-primary sm:col-span-2">
                        Producto
                        <select name="producto_id" data-buscable required class="campo min-h-11 w-full min-w-0 px-3 font-normal">
                            <option value="">Selecciona un producto</option>
                            @foreach ($productosSeleccionables as $producto)
                                <option value="{{ $producto->id }}">{{ $producto->codigo }} · {{ $producto->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex flex-col gap-2 text-sm font-semibold text-primary">
                        Cantidad
                        <input name="cantidad" type="number" min="0.001" step="0.001" required class="campo min-h-11 px-3 font-normal">
                    </label>
                    <label class="flex flex-col gap-2 text-sm font-semibold text-primary">
                        Motivo
                        <input name="motivo" maxlength="500" required class="campo min-h-11 px-3 font-normal">
                    </label>
                    <button type="submit" class="min-h-11 rounded-lg border border-outline px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low sm:col-span-2">Registrar salida</button>
                </form>
            </article>
        </div>
    </section>
    </div>
@endsection
