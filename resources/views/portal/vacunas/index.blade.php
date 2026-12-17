@extends('layouts.portal')

@section('title', 'Catálogo de vacunas')
@section('page-heading', 'Catálogo de vacunas')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.servicios.index') }}" class="font-semibold text-primary">Servicios</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Vacunas</span>
    </nav>
@endsection

@section('content')
    <section class="flex min-w-0 flex-col gap-5">
        <x-alerta-exito />
        <div>
            <h2 class="text-2xl font-bold text-primary">Intervalos de refuerzo</h2>
            <p class="mt-1 text-on-surface-variant">La cartilla calcula la próxima aplicación sumando estos días a la fecha de la vacuna. Déjalo vacío si la vacuna no lleva refuerzo programado.</p>
        </div>

        <x-buscador :accion="route('portal.vacunas.index')" id="buscador-vacunas" etiqueta="Buscar vacunas" placeholder="Nombre de la vacuna" :valor="$termino" />

        @if ($vacunas->isEmpty())
            <p class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 text-on-surface-variant shadow-sm">{{ $termino === '' ? 'Todavía no hay vacunas en el catálogo.' : 'Ninguna vacuna coincide con la búsqueda.' }}</p>
        @else
            <ul class="tarjeta-bento flex min-w-0 flex-col divide-y divide-outline-variant/40">
                @foreach ($vacunas as $vacuna)
                    @php
                        $bolsa = 'vacuna'.$vacuna->id;
                        $idCampo = 'intervalo-'.$vacuna->id;
                        $conError = $errors->getBag($bolsa)->has('intervalo_refuerzo_dias');
                    @endphp
                    <li class="grid min-w-0 grid-cols-1 gap-4 p-5 md:grid-cols-[1fr_auto] md:items-end">
                        <div class="min-w-0">
                            <p class="font-semibold break-words text-on-surface">
                                {{ $vacuna->nombre }}
                                @unless ($vacuna->activo)
                                    <span class="ml-2 rounded-full bg-surface-container px-2 py-0.5 text-xs font-semibold text-on-surface-variant">Inactiva</span>
                                @endunless
                            </p>
                            <p class="mt-1 text-sm text-on-surface-variant">
                                {{ filled($vacuna->especie) ? $vacuna->especie : 'Todas las especies' }}
                                · {{ $vacuna->producto ? 'Producto '.$vacuna->producto->codigo.' · '.$vacuna->producto->nombre : 'Sin producto de inventario' }}
                            </p>
                        </div>
                        <form method="POST" action="{{ route('portal.vacunas.update', $vacuna) }}" class="flex min-w-0 flex-col gap-2 sm:flex-row sm:items-end">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="page" value="{{ $vacunas->currentPage() }}">
                            <x-campo name="intervalo_refuerzo_dias" :id="$idCampo" :bag="$bolsa" label="Refuerzo cada (días)" class="min-w-0 sm:w-48">
                                <input id="{{ $idCampo }}" name="intervalo_refuerzo_dias" type="number" min="1" max="{{ $intervaloMaximo }}" step="1" inputmode="numeric" value="{{ $conError ? old('intervalo_refuerzo_dias') : $vacuna->intervalo_refuerzo_dias }}" placeholder="Sin refuerzo" class="campo min-h-12 w-full px-4 py-3" @if ($conError) aria-invalid="true" aria-describedby="{{ $idCampo }}-error" @endif>
                            </x-campo>
                            <x-boton type="submit" variante="secundario" class="min-h-12 justify-center border border-outline-variant" aria-label="Guardar el intervalo de {{ $vacuna->nombre }}">Guardar</x-boton>
                        </form>
                    </li>
                @endforeach
            </ul>
            {{ $vacunas->links() }}
        @endif
    </section>
@endsection
