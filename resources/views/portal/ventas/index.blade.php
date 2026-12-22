@extends('layouts.portal')

@section('title', 'Ventas')
@section('page-heading', 'Ventas')

@section('portal-header-actions')
    @if (auth()->user()->esAdministrador())
        <a href="{{ route('portal.ventas.reportes') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">summarize</span>
            Reportes
        </a>
    @endif
    <a href="{{ route('portal.ventas.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
        Cobrar una venta
    </a>
@endsection

@section('content')
    @use('App\Services\Dinero')
    @php
        $claseFiltro = 'campo min-h-12 w-full min-w-0 bg-surface-container-lowest px-4 py-3';
        $hayFiltros = $usuarioId !== null || $desde !== null || $hasta !== null;
    @endphp
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <x-alerta-errores />
        <div>
            <h2 class="text-2xl font-bold text-primary">{{ $esAdministrador ? 'Ventas de todo el personal' : 'Mis ventas' }}</h2>
            <p class="mt-1 text-on-surface-variant">Consulta las ventas por fecha y abre cada una para ver sus líneas, lotes y pagos.</p>
        </div>

        <x-buscador :ordenes="$ordenes ?? []" :orden="$orden ?? null" :accion="route('portal.ventas.index')" id="ventas" etiqueta="Buscar ventas" placeholder="Folio, cliente, producto o servicio" :sin-texto="! isset($chips)" :chips="$chips ?? []" :url-limpiar="$urlLimpiar ?? null" :hay-filtros="$hayFiltros || count($chips ?? []) > 0" :total="$ventas->total()">
            <x-slot:filtros>
                @foreach (['estado' => ['Estado', $estados ?? []], 'canal' => ['Canal', $canales ?? []]] as $campo => [$titulo, $valores])
                    @if ($valores)
                        <x-filtro-select :campo="$campo" :etiqueta="$titulo" :opciones="collect($valores)->mapWithKeys(fn (string $valor): array => [$valor => str($valor)->replace('_', ' ')->ucfirst()->toString()])" />
                    @endif
                @endforeach
                @if ($esAdministrador)
                    <x-campo-filtro para="filtro-usuario" etiqueta="Usuario">
                        <select id="filtro-usuario" name="usuario_id" class="{{ $claseFiltro }}">
                            <option value="">Todos los usuarios</option>
                            @foreach ($usuarios as $usuario)
                                <option value="{{ $usuario->id }}" @selected($usuarioId === $usuario->id)>{{ $usuario->name }}</option>
                            @endforeach
                        </select>
                    </x-campo-filtro>
                @endif
                <x-campo-filtro para="desde" etiqueta="Desde">
                    <input id="desde" name="desde" type="date" value="{{ $desde }}" class="{{ $claseFiltro }}">
                </x-campo-filtro>
                <x-campo-filtro para="hasta" etiqueta="Hasta">
                    <input id="hasta" name="hasta" type="date" value="{{ $hasta }}" class="{{ $claseFiltro }}">
                </x-campo-filtro>
            </x-slot:filtros>
        </x-buscador>

        <div class="tarjeta-bento min-w-0 overflow-hidden">
            @if ($ventas->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-on-surface-variant">{{ $hayFiltros ? 'No hay ventas con esos filtros.' : 'Aún no hay ventas registradas.' }}</p>
            @else
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-[48rem] border-collapse text-left text-sm">
                        <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">Fecha</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Folio</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Cliente</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Registró</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Líneas</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Total</th>
                                <th scope="col" class="px-5 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/40">
                            @foreach ($ventas as $venta)
                                <tr>
                                    <td class="px-5 py-3 whitespace-nowrap text-on-surface-variant">{{ $venta->fecha?->format('d/m/Y H:i') }}</td>
                                    <td class="px-5 py-3 font-semibold text-on-surface"><x-codigo :valor="$venta->folio" class="w-44" /></td>
                                    <td class="px-5 py-3 break-words text-on-surface-variant">{{ $venta->propietario ? trim($venta->propietario->nombre.' '.$venta->propietario->apellido) : 'Mostrador' }}</td>
                                    <td class="px-5 py-3 break-words text-on-surface-variant">{{ $venta->usuario?->name ?? '—' }}</td>
                                    <td class="px-5 py-3 text-right text-on-surface-variant">{{ $venta->detalles_count }}</td>
                                    <td class="px-5 py-3 text-right font-semibold whitespace-nowrap text-on-surface">
                                        {{ Dinero::formatear(Dinero::aCentavos((string) $venta->total)) }}
                                        @if (in_array($venta->estado, ['devuelta', 'devuelta_parcial'], true))
                                            <span class="mt-1 block text-xs font-semibold text-error">{{ $venta->estado === 'devuelta' ? 'Devuelta' : 'Devolución parcial' }}</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ route('portal.ventas.show', $venta) }}" class="inline-flex min-h-10 items-center rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low" aria-label="Ver la venta {{ $venta->folio }}">Ver</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        {{ $ventas->links() }}
    </section>
@endsection
