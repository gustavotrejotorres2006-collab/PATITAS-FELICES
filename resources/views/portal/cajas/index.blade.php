@extends('layouts.portal')

@section('title', 'Historial de cajas')
@section('page-heading', 'Historial de cajas')

@section('portal-header-actions')
    <a href="{{ route('portal.caja.index') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">summarize</span>
        Mi caja
    </a>
@endsection

@section('content')
    @use('App\Services\Dinero')
    @php
        $claseFiltro = 'campo min-h-12 w-full min-w-0 bg-surface-container-lowest px-4 py-3';
        $hayFiltros = $usuarioId !== null || $desde !== null || $hasta !== null || $estado !== null || $diferencia !== null;
    @endphp
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <x-alerta-errores />
        <div>
            <h2 class="text-2xl font-bold text-primary">{{ $esAdministrador ? 'Cajas de todo el personal' : 'Mis cajas' }}</h2>
            <p class="mt-1 text-on-surface-variant">Consulta los turnos por fecha de apertura y revisa su arqueo.</p>
        </div>

        <form method="GET" action="{{ route('portal.cajas.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-[repeat(auto-fit,minmax(10rem,1fr))] lg:items-end">
            @if ($esAdministrador)
                <div class="flex min-w-0 flex-col gap-2">
                    <label for="filtro-usuario" class="text-sm font-semibold text-primary">Usuario</label>
                    <select id="filtro-usuario" name="usuario_id" class="{{ $claseFiltro }}">
                        <option value="">Todos los usuarios</option>
                        @foreach ($usuarios as $usuario)
                            <option value="{{ $usuario->id }}" @selected($usuarioId === $usuario->id)>{{ $usuario->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="flex min-w-0 flex-col gap-2">
                <label for="desde" class="text-sm font-semibold text-primary">Desde</label>
                <input id="desde" name="desde" type="date" value="{{ $desde }}" class="{{ $claseFiltro }}">
            </div>
            <div class="flex min-w-0 flex-col gap-2">
                <label for="hasta" class="text-sm font-semibold text-primary">Hasta</label>
                <input id="hasta" name="hasta" type="date" value="{{ $hasta }}" class="{{ $claseFiltro }}">
            </div>
            <div class="flex min-w-0 flex-col gap-2">
                <label for="filtro-estado" class="text-sm font-semibold text-primary">Estado</label>
                <select id="filtro-estado" name="estado" class="{{ $claseFiltro }}">
                    <option value="">Todas</option>
                    <option value="abierta" @selected($estado === 'abierta')>Abiertas</option>
                    <option value="cerrada" @selected($estado === 'cerrada')>Cerradas</option>
                </select>
            </div>
            <div class="flex min-w-0 flex-col gap-2">
                <label for="filtro-diferencia" class="text-sm font-semibold text-primary">Arqueo</label>
                <select id="filtro-diferencia" name="diferencia" class="{{ $claseFiltro }}">
                    <option value="">Cualquiera</option>
                    <option value="con" @selected($diferencia === 'con')>Con diferencia</option>
                    <option value="sin" @selected($diferencia === 'sin')>Cuadrada</option>
                </select>
            </div>
            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary hover:bg-primary">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                Filtrar
            </button>
            @if ($hayFiltros)
                <a href="{{ route('portal.cajas.index') }}" class="inline-flex min-h-12 items-center justify-center rounded-full border border-outline-variant px-4 py-3 font-semibold text-primary">Limpiar</a>
            @endif
        </form>

        <div class="tarjeta-bento min-w-0 overflow-hidden">
            @if ($cajas->isEmpty())
                <p class="px-5 py-10 text-center text-sm text-on-surface-variant">{{ $hayFiltros ? 'No hay cajas con esos filtros.' : 'Aún no hay cajas registradas.' }}</p>
            @else
                <div class="relative overflow-x-auto">
                    <table class="w-full min-w-[52rem] border-collapse text-left text-sm">
                        <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                            <tr>
                                <th scope="col" class="px-5 py-3 font-semibold">Caja</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Usuario</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Apertura</th>
                                <th scope="col" class="px-5 py-3 font-semibold">Cierre</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Fondo inicial</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Esperado</th>
                                <th scope="col" class="px-5 py-3 text-right font-semibold">Diferencia</th>
                                <th scope="col" class="px-5 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/40">
                            @foreach ($cajas as $caja)
                                @php($diferencia = $caja->diferencia === null ? null : Dinero::aCentavos((string) $caja->diferencia))
                                <tr>
                                    <td class="px-5 py-3 font-semibold whitespace-nowrap text-on-surface">#{{ $caja->id }}</td>
                                    <td class="px-5 py-3 break-words text-on-surface-variant">{{ $caja->usuario?->name ?? 'Usuario eliminado' }}</td>
                                    <td class="px-5 py-3 whitespace-nowrap text-on-surface-variant">{{ $caja->abierta_at?->format('d/m/Y H:i') }}</td>
                                    <td class="px-5 py-3 whitespace-nowrap text-on-surface-variant">
                                        @if ($caja->estado === \App\Services\CajaService::ESTADO_ABIERTA)
                                            <span class="rounded-full bg-secondary-container px-3 py-1 text-xs font-semibold text-on-secondary-container">Abierta</span>
                                        @else
                                            {{ $caja->cerrada_at?->format('d/m/Y H:i') }}
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap text-on-surface-variant">{{ Dinero::formatear(Dinero::aCentavos((string) $caja->monto_inicial)) }}</td>
                                    <td class="px-5 py-3 text-right whitespace-nowrap text-on-surface">{{ $caja->monto_esperado === null ? '—' : Dinero::formatear(Dinero::aCentavos((string) $caja->monto_esperado)) }}</td>
                                    <td class="px-5 py-3 text-right font-semibold whitespace-nowrap {{ $diferencia === null || $diferencia === 0 ? 'text-on-surface' : 'text-error' }}">{{ $diferencia === null ? '—' : ($diferencia > 0 ? '+' : '').Dinero::formatear($diferencia) }}</td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ route('portal.cajas.show', $caja) }}" class="inline-flex min-h-10 items-center rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low" aria-label="Ver la caja #{{ $caja->id }}">Ver</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
        {{ $cajas->links() }}
    </section>
@endsection
