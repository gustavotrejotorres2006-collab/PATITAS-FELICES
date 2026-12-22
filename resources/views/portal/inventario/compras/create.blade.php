@extends('layouts.portal')

@section('title', 'Registrar entrada de inventario')
@section('page-heading', 'Registrar entrada de inventario')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">Inventario</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.inventario.compras.index') }}" class="font-semibold text-primary">Compras</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Registrar entrada</span>
    </nav>
@endsection

@section('content')
    @php
        $claseCampo = 'campo min-h-12 w-full min-w-0 px-4 py-3';
        $lineas = collect(old('detalles', [[]]))
            ->filter(fn (mixed $linea): bool => is_array($linea))
            ->values()
            ->take($maxLineas);
        if ($lineas->isEmpty()) {
            $lineas = collect([[]]);
        }
        $proveedorSeleccionado = (string) old('proveedor_id', '');
        $erroresGenerales = ['proveedor_id', 'folio_proveedor', 'fecha', 'observaciones'];
    @endphp
    <section class="mx-auto flex max-w-5xl min-w-0 flex-col gap-6">
        <x-alerta-errores />
        <div>
            <h2 class="text-2xl font-bold text-primary">Mercancía que llega</h2>
            <p class="mt-1 text-on-surface-variant">Cada línea crea un lote y un movimiento de entrada. El subtotal de cada línea y el total se calculan al guardar. Puedes repetir un producto en varias líneas si llega en lotes distintos.</p>
        </div>

        @if ($productos->isEmpty())
            <p class="rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-5 py-6 text-sm text-on-surface-variant">No hay productos activos. Registra o activa un producto en el <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">panel de inventario</a>.</p>
        @else
            <form method="POST" action="{{ route('portal.inventario.compras.store') }}" data-confirmacion="¿Recibir la compra y actualizar las existencias?" class="tarjeta-bento flex min-w-0 flex-col gap-6 p-5 sm:p-7">
                @csrf
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                    <x-campo name="proveedor_id" label="Proveedor" class="min-w-0">
                        <select id="proveedor_id" name="proveedor_id" class="{{ $claseCampo }}" @error('proveedor_id') aria-invalid="true" aria-describedby="proveedor_id-error" @enderror>
                            <option value="">Sin proveedor</option>
                            @foreach ($proveedores as $proveedor)
                                <option value="{{ $proveedor->id }}" @selected($proveedorSeleccionado === (string) $proveedor->id)>{{ $proveedor->nombre }}</option>
                            @endforeach
                        </select>
                    </x-campo>
                    <x-campo name="folio_proveedor" label="Folio del proveedor" class="min-w-0">
                        <input id="folio_proveedor" name="folio_proveedor" value="{{ old('folio_proveedor') }}" maxlength="100" class="{{ $claseCampo }}" @error('folio_proveedor') aria-invalid="true" aria-describedby="folio_proveedor-error" @enderror>
                    </x-campo>
                    <x-campo name="fecha" label="Fecha" requerido class="min-w-0">
                        <input id="fecha" name="fecha" type="date" value="{{ old('fecha', now()->toDateString()) }}" max="{{ now()->toDateString() }}" required class="{{ $claseCampo }}" @error('fecha') aria-invalid="true" aria-describedby="fecha-error" @enderror>
                    </x-campo>
                </div>

                <div class="flex min-w-0 flex-col gap-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h3 class="font-bold text-primary">Líneas de la compra</h3>
                        <p class="text-sm text-on-surface-variant">Máximo {{ $maxLineas }} líneas.</p>
                    </div>
                    <div data-lineas data-max-lineas="{{ $maxLineas }}" data-siguiente-indice="{{ $lineas->count() }}" class="flex min-w-0 flex-col gap-4">
                        @foreach ($lineas as $indice => $linea)
                            @include('portal.inventario.compras.partials.linea', ['indice' => $indice, 'linea' => $linea, 'productos' => $productos])
                        @endforeach
                    </div>
                    <template id="plantilla-linea-compra">
                        @include('portal.inventario.compras.partials.linea', ['indice' => '__INDICE__', 'linea' => [], 'productos' => $productos])
                    </template>
                    <div>
                        <x-boton type="button" variante="secundario" data-agregar-linea hidden class="border border-outline-variant">Agregar línea</x-boton>
                        <p data-aviso-limite role="status" class="mt-2 text-sm font-semibold text-on-surface"></p>
                    </div>
                </div>

                <x-campo name="observaciones" label="Observaciones">
                    <textarea id="observaciones" name="observaciones" rows="2" maxlength="2000" class="campo w-full min-w-0 px-4 py-3" @error('observaciones') aria-invalid="true" aria-describedby="observaciones-error" @enderror>{{ old('observaciones') }}</textarea>
                </x-campo>

                <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                    <a href="{{ route('portal.inventario.compras.index') }}" class="inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                    <x-boton>Recibir y actualizar existencias</x-boton>
                </div>
            </form>
        @endif
    </section>

    {{--
        Mejora progresiva: sin JS el formulario envía las filas ya presentes
        (una línea en blanco o las líneas de old()). Con JS se pueden agregar
        filas clonando el <template> (sin innerHTML) y quitar filas.
    --}}
    <script nonce="{{ Vite::cspNonce() }}">
        (() => {
            const contenedor = document.querySelector('[data-lineas]');
            const plantilla = document.getElementById('plantilla-linea-compra');
            const agregar = document.querySelector('[data-agregar-linea]');

            if (! contenedor || ! plantilla || ! agregar) {
                return;
            }

            const maximo = Number(contenedor.dataset.maxLineas);
            let siguiente = Number(contenedor.dataset.siguienteIndice);
            const avisoLimite = document.querySelector('[data-aviso-limite]');
            const atributos = ['name', 'id', 'for', 'aria-describedby'];

            const filas = () => Array.from(contenedor.querySelectorAll('[data-linea]'));

            const actualizar = () => {
                const actuales = filas();

                actuales.forEach((fila, posicion) => {
                    fila.querySelector('[data-numero-linea]').textContent = String(posicion + 1);
                    fila.querySelector('[data-quitar-linea]').hidden = actuales.length === 1;
                });
                agregar.disabled = actuales.length >= maximo;
                avisoLimite.textContent = agregar.disabled
                    ? `Llegaste al máximo de ${maximo} líneas. Guarda esta compra y registra el resto en otra.`
                    : '';
            };

            agregar.addEventListener('click', () => {
                if (filas().length >= maximo) {
                    return;
                }

                const fragmento = plantilla.content.cloneNode(true);
                const indice = String(siguiente++);

                fragmento.querySelectorAll('*').forEach((elemento) => {
                    atributos.forEach((atributo) => {
                        const valor = elemento.getAttribute(atributo);

                        if (valor !== null && valor.includes('__INDICE__')) {
                            elemento.setAttribute(atributo, valor.replaceAll('__INDICE__', indice));
                        }
                    });
                });

                const fila = fragmento.querySelector('[data-linea]');
                contenedor.appendChild(fragmento);
                actualizar();
                fila.querySelector('select')?.focus();
            });

            contenedor.addEventListener('click', (evento) => {
                const boton = evento.target instanceof Element ? evento.target.closest('[data-quitar-linea]') : null;

                if (! boton || filas().length === 1) {
                    return;
                }

                boton.closest('[data-linea]').remove();
                actualizar();
                agregar.focus();
            });

            agregar.hidden = false;
            actualizar();
        })();
    </script>
@endsection
