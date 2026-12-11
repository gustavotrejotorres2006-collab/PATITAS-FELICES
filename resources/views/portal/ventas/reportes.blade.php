@extends('layouts.portal')

@section('title', 'Reporte de ventas')
@section('portal-section', 'Ventas')
@section('page-heading', 'Reporte de ventas')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.ventas.index') }}" class="font-semibold text-primary">Ventas</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Reporte</span>
    </nav>
@endsection

@section('content')
    @use('App\Services\Dinero')
    @php
        $claseFiltro = 'campo min-h-12 w-full min-w-0 bg-surface-container-lowest px-4 py-3';
        $etiquetasMetodo = ['efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'transferencia' => 'Transferencia', 'anticipo' => 'Anticipo de cita', 'mercado_pago' => 'Mercado Pago'];
        $resumen = $reporte['resumen'];
        $filtros = ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()];
        $diasConMovimiento = collect($reporte['dias'])->filter(fn (array $dia): bool => $dia['ventas'] > 0 || $dia['reembolsado'] > 0);
    @endphp
    <section class="flex min-w-0 flex-col gap-6">
        <x-alerta-errores />

        <div>
            <h2 class="text-2xl font-bold text-primary">Del {{ $desde->format('d/m/Y') }} al {{ $hasta->format('d/m/Y') }}</h2>
            <p class="mt-1 text-on-surface-variant">Las devoluciones restan el día en que se entregó el reembolso. Rango máximo: {{ $maxDias }} días.</p>
        </div>

        <form method="GET" action="{{ route('portal.ventas.reportes') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto_auto] lg:items-end">
            <x-campo name="desde" label="Desde" class="min-w-0">
                <input id="desde" name="desde" type="date" value="{{ $filtros['desde'] }}" class="{{ $claseFiltro }}" @error('desde') aria-invalid="true" aria-describedby="desde-error" @enderror>
            </x-campo>
            <x-campo name="hasta" label="Hasta" class="min-w-0">
                <input id="hasta" name="hasta" type="date" value="{{ $filtros['hasta'] }}" class="{{ $claseFiltro }}" @error('hasta') aria-invalid="true" aria-describedby="hasta-error" @enderror>
            </x-campo>
            <x-boton type="submit" class="min-h-12 justify-center">Consultar</x-boton>
            <a href="{{ route('portal.ventas.reportes.exportar', $filtros) }}" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 font-semibold text-primary hover:bg-surface-container-low">
                Exportar CSV
            </a>
        </form>

        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Ventas</dt>
                <dd class="mt-1 text-xl font-bold break-words text-primary tabular-nums sm:text-2xl">{{ number_format($resumen['ventas']) }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Vendido</dt>
                <dd class="mt-1 text-xl font-bold break-words text-primary tabular-nums sm:text-2xl">{{ Dinero::formatear($resumen['vendido']) }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Reembolsado · {{ $resumen['devoluciones'] }} {{ $resumen['devoluciones'] === 1 ? 'devolución' : 'devoluciones' }}</dt>
                <dd class="mt-1 text-xl font-bold break-words text-error tabular-nums sm:text-2xl">{{ Dinero::formatear(-$resumen['reembolsado']) }}</dd>
            </div>
            <div class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm">
                <dt class="text-sm text-on-surface-variant">Neto</dt>
                <dd class="mt-1 text-xl font-bold break-words text-primary tabular-nums sm:text-2xl">{{ Dinero::formatear($resumen['neto']) }}</dd>
            </div>
        </dl>

        <div class="grid min-w-0 grid-cols-1 gap-6 xl:grid-cols-2">
            <section aria-labelledby="metodos-titulo" class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm">
                <h3 id="metodos-titulo" class="font-bold text-primary">Por método de pago</h3>
                <div class="relative mt-3 overflow-x-auto">
                    <table class="w-full min-w-[28rem] border-collapse text-left text-sm">
                        <thead class="text-xs uppercase tracking-wide text-on-surface-variant">
                            <tr>
                                <th scope="col" class="py-2 pr-4 font-semibold">Método</th>
                                <th scope="col" class="py-2 pr-4 text-right font-semibold">Cobrado</th>
                                <th scope="col" class="py-2 pr-4 text-right font-semibold">Reembolsado</th>
                                <th scope="col" class="py-2 text-right font-semibold">Neto</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/40 tabular-nums">
                            @foreach ($reporte['metodos'] as $metodo)
                                <tr>
                                    <th scope="row" class="py-2 pr-4 font-semibold text-on-surface">{{ $etiquetasMetodo[$metodo['metodo']] ?? $metodo['metodo'] }}</th>
                                    <td class="py-2 pr-4 text-right whitespace-nowrap">{{ Dinero::formatear($metodo['cobrado']) }}</td>
                                    <td class="py-2 pr-4 text-right whitespace-nowrap text-error">{{ $metodo['reembolsado'] > 0 ? Dinero::formatear(-$metodo['reembolsado']) : '—' }}</td>
                                    <td class="py-2 text-right font-semibold whitespace-nowrap">{{ Dinero::formatear($metodo['neto']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section aria-labelledby="usuarios-titulo" class="min-w-0 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm">
                <h3 id="usuarios-titulo" class="font-bold text-primary">Por empleado y canal</h3>
                @if ($reporte['usuarios'] === [])
                    <p class="mt-3 text-sm text-on-surface-variant">Sin ventas ni devoluciones en el rango.</p>
                @else
                    <div class="relative mt-3 overflow-x-auto">
                        <table class="w-full min-w-[30rem] border-collapse text-left text-sm">
                            <thead class="text-xs uppercase tracking-wide text-on-surface-variant">
                                <tr>
                                    <th scope="col" class="py-2 pr-4 font-semibold">Empleado / canal</th>
                                    <th scope="col" class="py-2 pr-4 text-right font-semibold">Ventas</th>
                                    <th scope="col" class="py-2 pr-4 text-right font-semibold">Vendido</th>
                                    <th scope="col" class="py-2 pr-4 text-right font-semibold">Reembolsó</th>
                                    <th scope="col" class="py-2 text-right font-semibold">Neto</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-outline-variant/40 tabular-nums">
                                @foreach ($reporte['usuarios'] as $usuario)
                                    <tr>
                                        <th scope="row" class="py-2 pr-4 font-semibold break-words text-on-surface">{{ $usuario['nombre'] }}</th>
                                        <td class="py-2 pr-4 text-right">{{ number_format($usuario['ventas']) }}</td>
                                        <td class="py-2 pr-4 text-right whitespace-nowrap">{{ Dinero::formatear($usuario['vendido']) }}</td>
                                        <td class="py-2 pr-4 text-right whitespace-nowrap text-error">{{ $usuario['reembolsado'] > 0 ? Dinero::formatear(-$usuario['reembolsado']) : '—' }}</td>
                                        <td class="py-2 text-right font-semibold whitespace-nowrap">{{ Dinero::formatear($usuario['neto']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        <section aria-labelledby="dias-titulo" class="min-w-0 overflow-hidden rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
            <h3 id="dias-titulo" class="px-5 pt-5 font-bold text-primary">Por día</h3>
            @if ($diasConMovimiento->isEmpty())
                <p class="px-5 pt-3 pb-5 text-sm text-on-surface-variant">Sin ventas ni devoluciones en el rango.</p>
            @else
                <p class="px-5 pt-1 text-sm text-on-surface-variant">Solo se muestran los días con movimientos; el CSV incluye todos.</p>
                <div class="relative mt-3 overflow-x-auto">
                    <table class="w-full min-w-[60rem] border-collapse text-left text-sm">
                        <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">Fecha</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Ventas</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Efectivo</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Tarjeta</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Transferencia</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Anticipo</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Mercado Pago</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Vendido</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Reembolsado</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Neto</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/40 tabular-nums">
                            @foreach ($diasConMovimiento as $dia)
                                <tr>
                                    <th scope="row" class="px-5 py-3 font-semibold whitespace-nowrap text-on-surface">{{ $dia['fecha']->format('d/m/Y') }}</th>
                                    <td class="px-5 py-3 text-right">{{ number_format($dia['ventas']) }}</td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap">{{ Dinero::formatear($dia['efectivo']) }}</td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap">{{ Dinero::formatear($dia['tarjeta']) }}</td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap">{{ Dinero::formatear($dia['transferencia']) }}</td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap">{{ Dinero::formatear($dia['anticipo']) }}</td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap">{{ Dinero::formatear($dia['mercado_pago']) }}</td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap">{{ Dinero::formatear($dia['vendido']) }}</td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap text-error">{{ $dia['reembolsado'] > 0 ? Dinero::formatear(-$dia['reembolsado']) : '—' }}</td>
                                    <td class="px-5 py-3 text-right font-semibold whitespace-nowrap">{{ Dinero::formatear($dia['neto']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </section>
@endsection
