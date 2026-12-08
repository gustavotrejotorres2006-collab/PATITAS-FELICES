{{--
    Pestaña «Espacios clínicos»: rejilla compacta de quirófanos y camas agrupada por tipo.

    Espera: `$espacios` (activos, ordenados por tipo y nombre) y `$esAdministrador`.
    Bolsa de errores del alta de espacios: `espacio`.
--}}
@php
    $erroresEspacio = $errors->getBag('espacio');
    $gruposDeEspacios = [
        'quirofano' => ['Quirófanos', 'quirófano', 'quirófanos'],
        'hospitalizacion' => ['Hospitalización', 'espacio', 'espacios'],
    ];
    $estadosDeEspacio = [
        'disponible' => ['Disponible', 'disponible', 'disponibles', 'bg-secondary-container/60 text-on-secondary-container'],
        'ocupado' => ['Ocupado', 'ocupado', 'ocupados', 'bg-surface-container-highest text-primary'],
        'limpieza' => ['En limpieza', 'en limpieza', 'en limpieza', 'bg-error-container text-on-error-container'],
    ];
    $espaciosPorTipo = $espacios->groupBy('tipo');
@endphp

<section aria-labelledby="clinical-spaces-heading" class="rounded-2xl border border-outline-variant/50 bg-surface-container-lowest shadow-sm">
    <div class="border-b border-outline-variant/40 px-5 py-4 sm:px-6">
        <h2 id="clinical-spaces-heading" class="text-lg font-bold text-primary">Espacios clínicos</h2>
        <p class="mt-1 text-sm text-on-surface-variant">Los quirófanos y camas solo vuelven a estar disponibles después de registrar su desinfección.</p>
    </div>
    @if ($esAdministrador)
        <details class="group border-b border-outline-variant/40" @if ($erroresEspacio->hasAny(['nombre', 'tipo'])) open @endif>
            <summary class="flex min-h-12 cursor-pointer list-none items-center gap-2 px-5 py-3 text-sm font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-secondary sm:px-6 [&::-webkit-details-marker]:hidden">
                <span class="material-symbols-outlined transition-transform group-open:rotate-45" aria-hidden="true">add</span>
                Agregar espacio
            </summary>
            <x-alerta-errores bag="espacio" :excepto="['nombre', 'tipo']" class="mx-5 mt-2 sm:mx-6" />
            <form method="POST" action="{{ route('portal.espacios.store') }}" class="grid gap-4 px-5 pb-5 pt-2 sm:grid-cols-[minmax(0,1fr)_minmax(12rem,0.6fr)_auto] sm:items-start sm:px-6">
                @csrf
                <x-campo name="nombre" id="space-name" label="Nombre del espacio" bag="espacio">
                    <input id="space-name" name="nombre" value="{{ $erroresEspacio->any() ? old('nombre') : '' }}" maxlength="150" required @error('nombre', 'espacio') aria-invalid="true" aria-describedby="space-name-error" @enderror class="min-h-11 rounded-lg border border-outline-variant bg-surface px-3 text-on-surface">
                </x-campo>
                <x-campo name="tipo" id="space-type" label="Tipo" bag="espacio">
                    <select id="space-type" name="tipo" required @error('tipo', 'espacio') aria-invalid="true" aria-describedby="space-type-error" @enderror class="min-h-11 rounded-lg border border-outline-variant bg-surface px-3 text-on-surface">
                        <option value="quirofano" @selected(old('tipo') === 'quirofano')>Quirófano</option>
                        <option value="hospitalizacion" @selected(old('tipo') === 'hospitalizacion')>Hospitalización</option>
                    </select>
                </x-campo>
                <button type="submit" class="min-h-11 rounded-lg bg-primary px-4 py-2 text-sm font-bold text-on-primary sm:mt-7">Agregar espacio</button>
            </form>
        </details>
    @endif
    @if ($espacios->isEmpty())
        <p class="px-5 py-8 text-center text-sm text-on-surface-variant">Todavía no hay espacios clínicos registrados.</p>
    @else
        <div class="flex flex-col gap-6 px-5 py-5 sm:px-6">
            @foreach ($gruposDeEspacios as $tipo => [$tituloGrupo, $singularGrupo, $pluralGrupo])
                @php($espaciosDelGrupo = $espaciosPorTipo->get($tipo, collect()))
                @continue($espaciosDelGrupo->isEmpty())
                <section aria-labelledby="spaces-{{ $tipo }}-heading">
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                        <h3 id="spaces-{{ $tipo }}-heading" class="font-bold text-on-surface">
                            {{ $tituloGrupo }}
                            <span class="font-normal text-on-surface-variant">({{ $espaciosDelGrupo->count() }} {{ $espaciosDelGrupo->count() === 1 ? $singularGrupo : $pluralGrupo }})</span>
                        </h3>
                        <ul class="flex flex-wrap gap-2" aria-label="Resumen por estado de {{ mb_strtolower($tituloGrupo) }}">
                            @foreach ($estadosDeEspacio as $estado => [$etiquetaEstado, $singularEstado, $pluralEstado, $clasesEstado])
                                @php($totalEstado = $espaciosDelGrupo->where('estado', $estado)->count())
                                <li class="rounded-full px-3 py-1 text-xs font-semibold {{ $clasesEstado }}">
                                    {{ $totalEstado }} {{ $totalEstado === 1 ? $singularEstado : $pluralEstado }}
                                </li>
                            @endforeach
                        </ul>
                    </div>
                    <ul class="mt-3 grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                        @foreach ($espaciosDelGrupo as $space)
                            @php([$etiquetaEstado, , , $clasesEstado] = $estadosDeEspacio[$space->estado] ?? [ucfirst($space->estado), '', '', 'bg-surface-container text-on-surface-variant'])
                            <li class="flex min-w-0 flex-col gap-2 rounded-lg border border-outline-variant/50 bg-surface p-3">
                                <p class="min-w-0 break-words text-sm font-semibold text-on-surface">{{ $space->nombre }}</p>
                                <span class="w-fit rounded-full px-2 py-0.5 text-xs font-semibold {{ $clasesEstado }}">
                                    <span class="sr-only">Estado: </span>{{ $etiquetaEstado }}
                                </span>
                                @if ($space->desinfectado_at)
                                    <p class="text-xs text-on-surface-variant">Desinfectado {{ $space->desinfectado_at->format('d/m/Y H:i') }}</p>
                                @endif
                                @if ($space->estado === 'limpieza')
                                    <form method="POST" action="{{ route('portal.espacios.desinfectar', $space) }}" class="mt-auto">
                                        @csrf
                                        <button type="submit" class="min-h-10 w-full rounded-lg bg-primary px-3 py-2 text-xs font-bold text-on-primary hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">Registrar desinfección</button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    @endif
</section>
