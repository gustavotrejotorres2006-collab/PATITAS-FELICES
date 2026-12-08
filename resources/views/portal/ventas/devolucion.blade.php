@extends('layouts.portal')

@section('title', 'Registrar devolución')
@section('portal-section', 'Ventas')
@section('page-heading', 'Registrar devolución')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.ventas.index') }}" class="font-semibold text-primary">Ventas</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.ventas.show', $venta) }}" class="font-semibold break-all text-primary">{{ $venta->folio }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Devolución</span>
    </nav>
@endsection

@section('content')
    @use('App\Services\Dinero')
    @use('App\Services\DevolucionService')
    @php
        $claseCampo = 'campo min-h-12 w-full min-w-0 px-4 py-3';
        $cantidad = fn (int $milesimas, bool $esProducto): string => $esProducto
            ? rtrim(rtrim(number_format($milesimas / 1000, 3, '.', ''), '0'), '.')
            : (string) intdiv($milesimas, 1000);
        $etiquetasMetodo = ['efectivo' => 'efectivo', 'tarjeta' => 'tarjeta', 'transferencia' => 'transferencia'];
        $metodos = $venta->pagos->pluck('metodo')->unique()->map(fn (string $metodo): string => $etiquetasMetodo[$metodo] ?? $metodo)->join(', ', ' y ');
        $pendientes = $lineas->filter(fn (array $linea): bool => $linea['disponible'] > 0);
    @endphp
    <section class="mx-auto flex max-w-4xl min-w-0 flex-col gap-6">
        <x-alerta-errores />

        <div class="min-w-0">
            <h2 class="text-2xl font-bold break-all text-primary">Devolver {{ $venta->folio }}</h2>
            <p class="mt-1 text-on-surface-variant">
                Venta del {{ $venta->fecha?->format('d/m/Y H:i') }} por {{ Dinero::formatear(Dinero::aCentavos((string) $venta->total)) }}, pagada con {{ $metodos }}.
                El reembolso se entrega con el mismo método. Plazo: {{ $plazoDias }} días, hasta el {{ $fechaLimite->format('d/m/Y') }}.
            </p>
        </div>

        @if (! $admite || $pendientes->isEmpty())
            <div class="flex flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                <p class="text-on-surface-variant">
                    {{ $pendientes->isEmpty() || $venta->estado === 'devuelta' ? 'Esta venta ya se devolvió por completo.' : 'El plazo para devolver esta venta ya venció.' }}
                </p>
                <a href="{{ route('portal.ventas.show', $venta) }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:w-auto">Volver a la venta</a>
            </div>
        @elseif ($caja === null)
            <div class="flex flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
                <p class="text-on-surface-variant">Abre tu caja antes de registrar una devolución: el reembolso sale de tu turno.</p>
                <a href="{{ route('portal.caja.index') }}" class="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary sm:w-auto">Ir a mi caja</a>
            </div>
        @else
            <form method="POST" action="{{ route('portal.ventas.devoluciones.store', $venta) }}" data-confirmacion="¿Registrar la devolución y entregar el reembolso?" class="flex min-w-0 flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
                @csrf

                <fieldset class="flex min-w-0 flex-col gap-4">
                    <legend class="font-bold text-primary">¿Qué se devuelve?</legend>
                    <p class="text-sm text-on-surface-variant">Deja en blanco las líneas que no se devuelven. «Merma» no regresa el producto a las existencias; los servicios solo reembolsan el dinero.</p>
                    @error('lineas')
                        <p class="text-sm text-error">{{ $message }}</p>
                    @enderror

                    <ul class="flex flex-col divide-y divide-outline-variant/40 rounded-xl border border-outline-variant/50">
                        @foreach ($pendientes as $linea)
                            @php
                                $detalle = $linea['detalle'];
                                $esProducto = $detalle->tipo === 'producto';
                                $idCantidad = 'linea-'.$detalle->id.'-cantidad';
                                $idDestino = 'linea-'.$detalle->id.'-destino';
                                $unidad = $esProducto ? ($detalle->producto?->unidad_base ?? '') : '';
                            @endphp
                            <li class="grid min-w-0 grid-cols-1 gap-4 p-4 sm:grid-cols-[1fr_9rem] sm:items-start {{ $esProducto ? 'lg:grid-cols-[1fr_9rem_13rem]' : '' }}">
                                <div class="min-w-0">
                                    <p class="font-semibold break-words text-on-surface">{{ $detalle->descripcion }}</p>
                                    <p class="mt-1 text-sm text-on-surface-variant">
                                        {{ $esProducto ? 'Producto' : 'Servicio' }} · vendido {{ $cantidad($linea['vendida'], $esProducto) }} {{ $unidad }}
                                        @if ($linea['devuelta'] > 0)
                                            · ya devuelto {{ $cantidad($linea['devuelta'], $esProducto) }}
                                        @endif
                                        · pendiente {{ Dinero::formatear($linea['importe_disponible']) }}
                                    </p>
                                </div>
                                <x-campo name="lineas.{{ $detalle->id }}.cantidad" :id="$idCantidad" label="Cantidad (máx. {{ $cantidad($linea['disponible'], $esProducto) }})" class="min-w-0">
                                    <input id="{{ $idCantidad }}" name="lineas[{{ $detalle->id }}][cantidad]" type="text" inputmode="decimal" autocomplete="off" maxlength="10" placeholder="0" value="{{ old('lineas.'.$detalle->id.'.cantidad') }}" class="{{ $claseCampo }}" @error('lineas.'.$detalle->id.'.cantidad') aria-invalid="true" aria-describedby="{{ $idCantidad }}-error" @enderror>
                                </x-campo>
                                @if ($esProducto)
                                    <x-campo name="lineas.{{ $detalle->id }}.destino" :id="$idDestino" label="Destino del producto" class="min-w-0 sm:col-start-2 lg:col-start-auto">
                                        <select id="{{ $idDestino }}" name="lineas[{{ $detalle->id }}][destino]" class="{{ $claseCampo }}" @error('lineas.'.$detalle->id.'.destino') aria-invalid="true" aria-describedby="{{ $idDestino }}-error" @enderror>
                                            <option value="{{ DevolucionService::DESTINO_REINGRESO }}" @selected(old('lineas.'.$detalle->id.'.destino', DevolucionService::DESTINO_REINGRESO) === DevolucionService::DESTINO_REINGRESO)>Al inventario</option>
                                            <option value="{{ DevolucionService::DESTINO_MERMA }}" @selected(old('lineas.'.$detalle->id.'.destino') === DevolucionService::DESTINO_MERMA)>Merma</option>
                                        </select>
                                    </x-campo>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </fieldset>

                <x-campo name="motivo" label="Motivo" requerido ayuda="Se guarda en la devolución; evita datos clínicos." class="min-w-0">
                    <textarea id="motivo" name="motivo" rows="3" maxlength="500" required class="campo w-full min-w-0 px-4 py-3" aria-describedby="motivo-ayuda @error('motivo') motivo-error @enderror" @error('motivo') aria-invalid="true" @enderror>{{ old('motivo') }}</textarea>
                </x-campo>

                @if ($requiereAutorizacion)
                    <fieldset class="flex min-w-0 flex-col gap-4 rounded-xl border border-outline-variant/60 bg-surface-container-low p-4">
                        <legend class="px-1 font-bold text-primary">Autorización del administrador</legend>
                        <p class="text-sm text-on-surface-variant">Un administrador debe elegir su cuenta y escribir su contraseña para autorizar el reembolso.</p>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <x-campo name="autorizador_id" label="Administrador" requerido class="min-w-0">
                                <select id="autorizador_id" name="autorizador_id" required class="{{ $claseCampo }}" @error('autorizador_id') aria-invalid="true" aria-describedby="autorizador_id-error" @enderror>
                                    <option value="">Elige…</option>
                                    @foreach ($autorizadores as $autorizador)
                                        <option value="{{ $autorizador->id }}" @selected((string) old('autorizador_id') === (string) $autorizador->id)>{{ $autorizador->name }}</option>
                                    @endforeach
                                </select>
                            </x-campo>
                            <x-campo name="autorizador_password" label="Contraseña del administrador" requerido class="min-w-0">
                                <input id="autorizador_password" name="autorizador_password" type="password" required autocomplete="off" maxlength="255" class="{{ $claseCampo }}" @error('autorizador_password') aria-invalid="true" aria-describedby="autorizador_password-error" @enderror>
                            </x-campo>
                        </div>
                    </fieldset>
                @endif

                <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <a href="{{ route('portal.ventas.show', $venta) }}" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant px-5 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                    <x-boton type="submit">Registrar devolución</x-boton>
                </div>
            </form>
        @endif
    </section>
@endsection
