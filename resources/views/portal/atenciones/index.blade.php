@extends('layouts.portal')

@section('title', 'Atención clínica')
@section('page-heading', 'Citas pendientes de atención')
@section('meta-description', 'Atiende tus citas y consulta expedientes clínicos veterinarios.')

@section('content')
    @if ($errors->any())
        <div role="alert" class="mb-5 rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
            <ul class="list-inside list-disc">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <section class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <p class="max-w-3xl leading-7 text-on-surface-variant">Solo se muestran las citas asignadas a tu perfil. Los expedientes y notas clínicas son confidenciales y no se pueden eliminar.</p>
        <a href="{{ route('portal.atenciones.expedientes') }}" class="inline-flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-full border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">clinical_notes</span>
            Ver expedientes
        </a>
    </section>

    @php($hayFiltros = $termino !== '' || $fecha !== null)
    <form method="GET" action="{{ route('portal.atenciones.index') }}" role="search" class="mt-6 grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,1fr)_auto_auto] sm:items-end">
        <x-campo-filtro para="citas-buscar" etiqueta="Mascota o propietario">
            <input id="citas-buscar" name="buscar" type="search" maxlength="100" value="{{ $termino }}" class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
        </x-campo-filtro>
        <x-campo-filtro para="citas-fecha" etiqueta="Fecha">
            <input id="citas-fecha" name="fecha" type="date" value="{{ $fecha }}" class="campo min-h-12 w-full min-w-0 bg-surface-container-lowest px-4 py-3">
        </x-campo-filtro>
        <button type="submit" class="inline-flex min-h-12 items-center justify-center rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary">Buscar</button>
    </form>
    @if ($hayFiltros)
        <a href="{{ route('portal.atenciones.index') }}" class="mt-2 inline-flex min-h-9 items-center text-sm font-semibold text-primary underline">Limpiar</a>
    @endif

    <section aria-label="Citas pendientes de atención" class="tarjeta-bento mt-6 overflow-hidden">
        @if ($citas->isEmpty())
            <div class="grid min-h-48 place-items-center px-6 py-10 text-center">
                <div>
                    <span class="material-symbols-outlined text-4xl text-secondary" aria-hidden="true">event_available</span>
                    <p class="mt-2 font-semibold text-primary">{{ $hayFiltros ? 'Ninguna cita coincide con la búsqueda' : 'No tienes citas pendientes de atención' }}</p>
                    <p class="mt-1 text-sm text-on-surface-variant">Las nuevas citas aparecerán aquí cuando estén asignadas a tu perfil.</p>
                </div>
            </div>
        @else
            <div class="relative overflow-x-auto">
                <table class="w-full min-w-[42rem] border-collapse text-left text-sm">
                    <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                        <tr>
                            <th scope="col" class="px-5 py-3 font-semibold">Fecha</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Paciente</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Propietario</th>
                            <th scope="col" class="px-5 py-3 font-semibold">Servicios</th>
                            <th scope="col" class="px-5 py-3"><span class="sr-only">Acciones</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-outline-variant/40">
                        @foreach ($citas as $cita)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-4">
                                    <p class="font-semibold text-on-surface">{{ $cita->inicio->format('d/m/Y H:i') }}</p>
                                    @if ($cita->urgente)
                                        <span class="mt-2 inline-flex rounded-full bg-error-container px-2.5 py-1 text-xs font-semibold text-on-error-container">Urgencia</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-on-surface">{{ $cita->mascota->nombre }}</p>
                                    <p class="mt-1 text-xs text-on-surface-variant">{{ ucfirst($cita->mascota->especie) }}</p>
                                </td>
                                <td class="px-5 py-4">{{ $cita->propietario?->nombre ?? 'Sin propietario' }}</td>
                                <td class="px-5 py-4">
                                    @forelse ($cita->servicios as $servicio)
                                        <p>{{ $servicio->nombre }}</p>
                                    @empty
                                        <span class="text-on-surface-variant">Sin servicio indicado</span>
                                    @endforelse
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-right">
                                    @if ($cita->puedeAtenderse())
                                        <a href="{{ route('portal.atenciones.create', $cita) }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                            Atender
                                            <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                                        </a>
                                    @else
                                        <span aria-disabled="true" class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-surface-container-low px-4 py-2 text-sm font-semibold text-on-surface-variant">
                                            <span class="material-symbols-outlined text-lg" aria-hidden="true">schedule</span>
                                            Disponible desde {{ $cita->atendibleDesde()->format('d/m/Y H:i') }}
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-outline-variant/40 px-5 py-4">
                {{ $citas->links() }}
            </div>
        @endif
    </section>
@endsection
