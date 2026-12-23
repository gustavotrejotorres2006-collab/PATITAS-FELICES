{{--
    Campos comunes de una devolución (mostrador y pedidos en línea): líneas,
    motivo y autorización del administrador.

    Recibe `$pendientes` (líneas de `DevolucionService::lineas()` con cantidad
    disponible), `$requiereAutorizacion` y `$autorizadores`.
--}}
@use('App\Services\DevolucionService')
@use('App\Services\Dinero')
@use('App\Services\FormatoNumero')
@php
    $claseCampo = 'campo min-h-12 w-full min-w-0 px-4 py-3';
    $cantidad = fn (int $milesimas, bool $esProducto): string => $esProducto
        ? FormatoNumero::cantidad($milesimas / 1000)
        : FormatoNumero::cantidad(intdiv($milesimas, 1000));
@endphp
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
