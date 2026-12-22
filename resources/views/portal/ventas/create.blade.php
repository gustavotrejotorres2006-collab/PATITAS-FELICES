@extends('layouts.portal')

@section('title', 'Cobrar una venta')
@section('page-heading', 'Cobrar una venta')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.ventas.index') }}" class="font-semibold text-primary">Ventas</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Registrar</span>
    </nav>
@endsection

@section('content')
    @php
        $claseCampo = 'campo min-h-12 w-full min-w-0 px-4 py-3';
        $filas = fn (string $campo): \Illuminate\Support\Collection => collect(old($campo, [[]]))
            ->filter(fn (mixed $linea): bool => is_array($linea))
            ->values()
            ->take($maxLineas)
            ->whenEmpty(fn ($coleccion) => collect([[]]));
        $lineasProducto = $filas('productos');
        $lineasServicio = $filas('servicios');
        $pagosPrevios = collect(old('pagos', []))->filter(fn (mixed $pago): bool => is_array($pago))->keyBy('metodo');
        $etiquetasMetodo = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'anticipo' => 'Anticipo de cita'];
        $citaPrevia = (string) old('cita_id', '');
        $atencionPrevia = (string) old('atencion_id', '');
        if ($citaPrevia === '' && $atencionPrevia !== '') {
            $citaPrevia = (string) (collect($referencias['atenciones'] ?? [])->firstWhere('id', (int) $atencionPrevia)['cita_id'] ?? '');
        }
        $anticipoPrevio = collect($referencias['citas'] ?? [])->firstWhere('id', (int) $citaPrevia)['anticipo'] ?? null;
    @endphp
    <section class="mx-auto flex max-w-5xl min-w-0 flex-col gap-6">
        <x-alerta-exito />
        <x-alerta-errores :excepto="$caja === null ? ['monto_inicial'] : []" />

        @if ($caja === null)
            <div class="mx-auto flex w-full max-w-xl min-w-0 flex-col gap-5">
                <div>
                    <h2 class="text-2xl font-bold text-primary">Abre tu caja para cobrar</h2>
                    <p class="mt-1 text-on-surface-variant">Los cobros se registran en tu turno. Indica el efectivo con el que inicias y seguirás con la venta.</p>
                </div>
                @include('portal.caja.partials.abrir-form', ['destino' => 'venta'])
            </div>
        @else
            <div>
                <h2 class="text-2xl font-bold text-primary">Nueva venta</h2>
                <p class="mt-1 text-on-surface-variant">Los precios se toman del catálogo (o de la cita, si cobras una) al guardar. Los pagos deben sumar exactamente el total.</p>
            </div>

            <form method="POST" action="{{ route('portal.ventas.store') }}" data-formulario-venta data-confirmacion="¿Registrar la venta y descontar las existencias?" class="tarjeta-bento flex min-w-0 flex-col gap-6 p-5 sm:p-7">
                @csrf

                <fieldset class="flex min-w-0 flex-col gap-4">
                    <legend class="font-bold text-primary">Cliente (opcional)</legend>
                    <input type="hidden" name="propietario_id" value="{{ $propietario?->id }}" data-propietario-id>
                    <p data-propietario-elegido class="rounded-lg bg-secondary-container/40 px-4 py-3 text-sm font-semibold break-words text-on-secondary-container" @if (! $propietario) hidden @endif>
                        <span data-propietario-nombre>{{ $propietario ? $propietario->codigo.' · '.trim($propietario->nombre.' '.$propietario->apellido) : '' }}</span>
                    </p>
                    <div data-buscador-propietario hidden class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
                        <div class="flex min-w-0 flex-col gap-2">
                            <label for="buscar-propietario" class="text-sm font-semibold text-primary">Buscar propietario</label>
                            <input id="buscar-propietario" type="search" minlength="2" maxlength="100" autocomplete="off" placeholder="Nombre, código, teléfono o correo" class="{{ $claseCampo }}" data-url="{{ route('portal.citas.propietarios.buscar') }}">
                        </div>
                        <div class="flex gap-2">
                            <x-boton type="button" variante="secundario" data-buscar class="border border-outline-variant">Buscar</x-boton>
                            <x-boton type="button" variante="secundario" data-quitar-propietario class="border border-outline-variant">Sin cliente</x-boton>
                        </div>
                        <ul data-resultados class="flex flex-col gap-2 sm:col-span-2" aria-live="polite"></ul>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <x-campo name="cita_id" label="Cita que se cobra" class="min-w-0">
                            <select id="cita_id" name="cita_id" data-cita class="{{ $claseCampo }}" data-url-plantilla="{{ route('portal.ventas.propietarios.referencias', ['propietario' => '__PROPIETARIO__']) }}" @error('cita_id') aria-invalid="true" aria-describedby="cita_id-error" @enderror>
                                <option value="">Sin cita</option>
                                @foreach ($referencias['citas'] ?? [] as $cita)
                                    <option value="{{ $cita['id'] }}" data-servicios="{{ json_encode($cita['servicios']) }}" data-anticipo="{{ $cita['anticipo'] ?? '' }}" @selected($citaPrevia === (string) $cita['id'])>{{ $cita['folio'] }} · {{ $cita['inicio'] }}</option>
                                @endforeach
                            </select>
                        </x-campo>
                        <x-campo name="atencion_id" label="Atención que se cobra" class="min-w-0">
                            <select id="atencion_id" name="atencion_id" data-atencion class="{{ $claseCampo }}" @error('atencion_id') aria-invalid="true" aria-describedby="atencion_id-error" @enderror>
                                <option value="">Sin atención</option>
                                @foreach ($referencias['atenciones'] ?? [] as $atencion)
                                    <option value="{{ $atencion['id'] }}" data-cita-id="{{ $atencion['cita_id'] }}" @selected($atencionPrevia === (string) $atencion['id'])>{{ $atencion['folio'] }} · {{ $atencion['fecha'] }}</option>
                                @endforeach
                            </select>
                        </x-campo>
                    </div>
                </fieldset>

                @foreach (['producto' => [$lineasProducto, $productos, 'Productos'], 'servicio' => [$lineasServicio, $servicios, 'Servicios']] as $tipo => [$lineas, $catalogo, $titulo])
                    <div class="flex min-w-0 flex-col gap-4">
                        <h3 class="font-bold text-primary">{{ $titulo }}</h3>
                        <div data-lineas="{{ $tipo }}" data-siguiente-indice="{{ $lineas->count() }}" class="flex min-w-0 flex-col gap-4">
                            @foreach ($lineas as $indice => $linea)
                                @include('portal.ventas.partials.linea', ['tipo' => $tipo, 'indice' => $indice, 'linea' => $linea, 'catalogo' => $catalogo])
                            @endforeach
                        </div>
                        <template data-plantilla="{{ $tipo }}">
                            @include('portal.ventas.partials.linea', ['tipo' => $tipo, 'indice' => '__INDICE__', 'linea' => [], 'catalogo' => $catalogo])
                        </template>
                        <div>
                            <x-boton type="button" variante="secundario" data-agregar-linea="{{ $tipo }}" hidden class="border border-outline-variant">Agregar {{ $tipo }}</x-boton>
                        </div>
                    </div>
                @endforeach
                <p class="text-sm text-on-surface-variant">Máximo {{ $maxLineas }} líneas entre productos y servicios. Las filas sin seleccionar se ignoran.</p>

                <fieldset class="flex min-w-0 flex-col gap-4">
                    <legend class="font-bold text-primary">Pagos</legend>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-4">
                        @foreach ($metodos as $posicion => $metodo)
                            <div class="flex min-w-0 flex-col gap-2">
                                <input type="hidden" name="pagos[{{ $posicion }}][metodo]" value="{{ $metodo }}">
                                <label for="pago-{{ $metodo }}" class="text-sm font-semibold text-primary">{{ $etiquetasMetodo[$metodo] ?? $metodo }}</label>
                                @php
                                    $valorPago = $metodo === 'anticipo' && $anticipoPrevio !== null
                                        ? number_format($anticipoPrevio / 100, 2, '.', '')
                                        : ($metodo === 'anticipo' ? '' : ($pagosPrevios->get($metodo)['monto'] ?? ''));
                                @endphp
                                <input id="pago-{{ $metodo }}" name="pagos[{{ $posicion }}][monto]" type="number" inputmode="decimal" min="0.01" max="{{ \App\Services\CajaService::MONTO_MAXIMO }}" step="0.01" value="{{ $valorPago }}" data-pago="{{ $metodo }}" class="{{ $claseCampo }}" @if ($metodo === 'anticipo') readonly @if ($anticipoPrevio === null) disabled @endif @endif>
                            </div>
                        @endforeach
                    </div>
                    <p class="text-sm text-on-surface-variant sm:col-span-4">El anticipo se carga automáticamente al seleccionar una cita; el importe definitivo siempre se toma de la base de datos.</p>
                    <div data-resumen hidden class="grid min-w-0 grid-cols-1 gap-3 rounded-xl bg-surface-container-low p-4 text-sm sm:grid-cols-2">
                        <p>Total estimado: <strong data-total-estimado class="text-primary">$0.00</strong></p>
                        <p>Pagos: <strong data-total-pagos class="text-primary">$0.00</strong> <span data-diferencia-pagos class="text-error"></span></p>
                        <div class="flex min-w-0 flex-col gap-2">
                            <label for="efectivo-recibido" class="font-semibold text-primary">Efectivo recibido (solo para calcular el cambio)</label>
                            <input id="efectivo-recibido" type="number" inputmode="decimal" min="0" step="0.01" data-efectivo-recibido class="{{ $claseCampo }}">
                        </div>
                        <p class="self-end">Cambio: <strong data-cambio class="text-primary">$0.00</strong></p>
                        <p class="text-xs text-on-surface-variant sm:col-span-2">El total y el cambio son estimados para el mostrador; el total definitivo lo calcula el sistema al guardar y el cambio no se registra.</p>
                    </div>
                </fieldset>

                <x-campo name="observaciones" label="Observaciones">
                    <textarea id="observaciones" name="observaciones" rows="2" maxlength="1000" class="campo w-full min-w-0 px-4 py-3" @error('observaciones') aria-invalid="true" aria-describedby="observaciones-error" @enderror>{{ old('observaciones') }}</textarea>
                </x-campo>

                <div class="flex flex-wrap items-center justify-end gap-3 border-t border-outline-variant/40 pt-5 lg:sticky lg:bottom-3 lg:z-10 lg:rounded-2xl lg:border lg:bg-tarjeta lg:p-3 lg:shadow-lg">
                    <p data-resumen hidden class="mr-auto text-sm max-lg:hidden">Total estimado: <strong data-total-estimado class="text-lg text-primary">$0.00</strong></p>
                    <a href="{{ route('portal.ventas.index') }}" class="inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                    <x-boton>Cobrar venta</x-boton>
                </div>
            </form>
        @endif
    </section>

    {{--
        Mejora progresiva: sin JS se envían las filas presentes (una de producto
        y una de servicio, o las de old()) sin cliente. Con JS se agregan filas
        clonando <template> (sin innerHTML), se busca el propietario con el
        endpoint de la agenda, se cargan sus citas y atenciones y se estima el
        total y el cambio. Ningún cálculo del navegador se envía al servidor.
    --}}
    <script nonce="{{ Vite::cspNonce() }}">
        (() => {
            const formulario = document.querySelector('[data-formulario-venta]');

            if (! formulario) {
                return;
            }

            const maximo = {{ $maxLineas }};
            const atributos = ['name', 'id', 'for', 'aria-describedby'];
            const moneda = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN' });
            const centavos = (valor) => {
                const numero = Number.parseFloat(valor);

                return Number.isFinite(numero) && numero > 0 ? Math.round(numero * 100) : 0;
            };
            const todasLasFilas = () => Array.from(formulario.querySelectorAll('[data-linea]'));
            const selectCita = formulario.querySelector('[data-cita]');
            const selectAtencion = formulario.querySelector('[data-atencion]');

            const opcionCitaSeleccionada = () => {
                let opcion = selectCita.selectedOptions[0];
                const atencion = selectAtencion.selectedOptions[0];

                if ((! opcion || opcion.value === '') && atencion && atencion.dataset.citaId) {
                    opcion = Array.from(selectCita.options).find((o) => o.value === atencion.dataset.citaId);
                }

                return opcion;
            };

            const preciosDeCita = () => {
                const opcion = opcionCitaSeleccionada();

                try {
                    return opcion && opcion.dataset.servicios ? JSON.parse(opcion.dataset.servicios) : {};
                } catch {
                    return {};
                }
            };

            const actualizarPagoAnticipo = () => {
                const campo = formulario.querySelector('[data-pago="anticipo"]');
                const monto = Number.parseInt(opcionCitaSeleccionada()?.dataset.anticipo ?? '', 10);
                const disponible = Number.isSafeInteger(monto) && monto > 0;

                campo.disabled = ! disponible;
                campo.value = disponible ? (monto / 100).toFixed(2) : '';
            };

            const recalcular = () => {
                actualizarPagoAnticipo();
                const precios = preciosDeCita();
                let total = 0;

                todasLasFilas().forEach((fila) => {
                    const opcion = fila.querySelector('[data-articulo]').selectedOptions[0];

                    if (! opcion || opcion.value === '') {
                        return;
                    }

                    const precio = fila.dataset.tipo === 'servicio' && precios[opcion.value] !== undefined
                        ? Number(precios[opcion.value])
                        : Number(opcion.dataset.precio);
                    const cantidad = Number.parseFloat(fila.querySelector('[data-cantidad]').value) || 0;
                    total += Math.round(precio * cantidad);
                });

                let pagos = 0;
                formulario.querySelectorAll('[data-pago]').forEach((campo) => { pagos += centavos(campo.value); });
                const efectivo = centavos(formulario.querySelector('[data-pago="efectivo"]')?.value);
                const recibido = centavos(formulario.querySelector('[data-efectivo-recibido]').value);

                formulario.querySelectorAll('[data-total-estimado]').forEach((elemento) => { elemento.textContent = moneda.format(total / 100); });
                formulario.querySelector('[data-total-pagos]').textContent = moneda.format(pagos / 100);
                formulario.querySelector('[data-diferencia-pagos]').textContent = pagos === total ? '' : `(faltan o sobran ${moneda.format(Math.abs(total - pagos) / 100)})`;
                formulario.querySelector('[data-cambio]').textContent = moneda.format(Math.max(recibido - efectivo, 0) / 100);
            };

            const actualizarFilas = () => {
                const filas = todasLasFilas();

                ['producto', 'servicio'].forEach((tipo) => {
                    const propias = filas.filter((fila) => fila.dataset.tipo === tipo);

                    propias.forEach((fila, posicion) => {
                        fila.querySelector('[data-numero-linea]').textContent = String(posicion + 1);
                        fila.querySelector('[data-quitar-linea]').hidden = propias.length === 1;
                    });
                    formulario.querySelector(`[data-agregar-linea="${tipo}"]`).disabled = filas.length >= maximo;
                });
                recalcular();
            };

            formulario.querySelectorAll('[data-agregar-linea]').forEach((boton) => {
                const tipo = boton.dataset.agregarLinea;
                const contenedor = formulario.querySelector(`[data-lineas="${tipo}"]`);
                const plantilla = formulario.querySelector(`[data-plantilla="${tipo}"]`);
                let siguiente = Number(contenedor.dataset.siguienteIndice);

                boton.addEventListener('click', () => {
                    if (todasLasFilas().length >= maximo) {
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
                    actualizarFilas();
                    fila.querySelector('select')?.focus();
                });
                boton.hidden = false;
            });

            formulario.addEventListener('click', (evento) => {
                const boton = evento.target instanceof Element ? evento.target.closest('[data-quitar-linea]') : null;

                if (! boton) {
                    return;
                }

                const fila = boton.closest('[data-linea]');

                if (todasLasFilas().filter((otra) => otra.dataset.tipo === fila.dataset.tipo).length > 1) {
                    fila.remove();
                    actualizarFilas();
                }
            });

            formulario.addEventListener('input', recalcular);
            formulario.addEventListener('change', recalcular);

            /*
             * Coherencia cita ↔ atención: al elegir una atención se selecciona
             * su cita (el servidor cobra esa cita); al elegir otra cita se
             * limpia la atención que no le corresponde.
             */
            const sincronizarCitaDesdeAtencion = () => {
                const citaId = selectAtencion.selectedOptions[0]?.dataset.citaId ?? '';

                if (citaId !== '' && Array.from(selectCita.options).some((opcion) => opcion.value === citaId)) {
                    selectCita.value = citaId;
                }
            };

            selectAtencion.addEventListener('change', () => {
                sincronizarCitaDesdeAtencion();
                recalcular();
            });

            selectCita.addEventListener('change', () => {
                const atencion = selectAtencion.selectedOptions[0];

                if (atencion && atencion.value !== '' && (atencion.dataset.citaId ?? '') !== selectCita.value) {
                    selectAtencion.value = '';
                }

                recalcular();
            });

            const buscador = formulario.querySelector('[data-buscador-propietario]');
            const campoBusqueda = buscador.querySelector('input[type="search"]');
            const resultados = buscador.querySelector('[data-resultados]');
            const propietarioId = formulario.querySelector('[data-propietario-id]');
            const elegido = formulario.querySelector('[data-propietario-elegido]');

            const reemplazarOpciones = (select, vacio, elementos, texto, datos) => {
                select.replaceChildren(new Option(vacio, ''));
                elementos.forEach((elemento) => {
                    const opcion = new Option(texto(elemento), String(elemento.id));
                    Object.entries(datos(elemento)).forEach(([clave, valor]) => { opcion.dataset[clave] = valor; });
                    select.add(opcion);
                });
            };

            const cargarReferencias = async (id) => {
                reemplazarOpciones(selectCita, 'Sin cita', [], () => '', () => ({}));
                reemplazarOpciones(selectAtencion, 'Sin atención', [], () => '', () => ({}));

                if (! id) {
                    recalcular();

                    return;
                }

                const url = selectCita.dataset.urlPlantilla.replace('__PROPIETARIO__', encodeURIComponent(id));
                const respuesta = await fetch(url, { headers: { Accept: 'application/json' } });

                if (! respuesta.ok) {
                    return;
                }

                const { data } = await respuesta.json();
                reemplazarOpciones(selectCita, 'Sin cita', data.citas, (cita) => `${cita.folio} · ${cita.inicio ?? ''}`, (cita) => ({
                    servicios: JSON.stringify(cita.servicios),
                    anticipo: cita.anticipo === null ? '' : String(cita.anticipo),
                }));
                reemplazarOpciones(selectAtencion, 'Sin atención', data.atenciones, (atencion) => `${atencion.folio} · ${atencion.fecha ?? ''}`, (atencion) => ({ citaId: atencion.cita_id === null ? '' : String(atencion.cita_id) }));
                recalcular();
            };

            const elegir = (propietario) => {
                propietarioId.value = propietario ? String(propietario.id) : '';
                elegido.hidden = ! propietario;
                elegido.querySelector('[data-propietario-nombre]').textContent = propietario ? `${propietario.codigo} · ${propietario.nombre_completo}` : '';
                resultados.replaceChildren();
                cargarReferencias(propietarioId.value);
            };

            const buscar = async () => {
                const termino = campoBusqueda.value.trim();
                resultados.replaceChildren();

                if (termino.length < 2) {
                    return;
                }

                const respuesta = await fetch(`${campoBusqueda.dataset.url}?q=${encodeURIComponent(termino)}`, { headers: { Accept: 'application/json' } });

                if (! respuesta.ok) {
                    return;
                }

                const { data } = await respuesta.json();

                if (data.length === 0) {
                    const vacio = document.createElement('li');
                    vacio.className = 'text-sm text-on-surface-variant';
                    vacio.textContent = 'Sin coincidencias.';
                    resultados.append(vacio);
                }

                data.forEach((propietario) => {
                    const elemento = document.createElement('li');
                    const boton = document.createElement('button');
                    boton.type = 'button';
                    boton.className = 'min-h-11 w-full rounded-lg border border-outline-variant px-4 text-left text-sm font-semibold break-words text-primary hover:bg-surface-container-low';
                    boton.textContent = `${propietario.codigo} · ${propietario.nombre_completo}${propietario.telefono ? ' · ' + propietario.telefono : ''}`;
                    boton.addEventListener('click', () => elegir(propietario));
                    elemento.append(boton);
                    resultados.append(elemento);
                });
            };

            buscador.querySelector('[data-buscar]').addEventListener('click', buscar);
            buscador.querySelector('[data-quitar-propietario]').addEventListener('click', () => elegir(null));
            campoBusqueda.addEventListener('keydown', (evento) => {
                if (evento.key === 'Enter') {
                    evento.preventDefault();
                    buscar();
                }
            });

            sincronizarCitaDesdeAtencion();
            buscador.hidden = false;
            formulario.querySelectorAll('[data-resumen]').forEach((elemento) => { elemento.hidden = false; });
            actualizarFilas();
        })();
    </script>
@endsection
