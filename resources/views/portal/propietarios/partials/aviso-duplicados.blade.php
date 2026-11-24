{{--
    Aviso de posibles propietarios duplicados (mismo teléfono o correo electrónico).

    Variables:
    - $posiblesDuplicados (array<int, array{id: int, codigo: string, nombre_completo: string, telefono: ?string, email: ?string, estado: ?string, coincide_por: array<int, string>}>):
      coincidencias que el backend deja en session('posiblesDuplicados').
    - $usarEnCita (bool, opcional): si es true, «Usar este propietario» vuelve a la nueva cita
      con el propietario preseleccionado; si no, abre su ficha.
--}}
@php
    $usarEnCita = $usarEnCita ?? false;
    $etiquetasCoincidencia = ['telefono' => 'teléfono', 'correo' => 'correo'];
@endphp
<div role="alert" aria-labelledby="posibles-duplicados-titulo" class="flex flex-col gap-4 rounded-2xl border border-error/30 bg-error-container px-5 py-4 text-on-error-container">
    <div class="flex flex-col gap-1">
        <h3 id="posibles-duplicados-titulo" class="font-bold">Posible propietario duplicado</h3>
        <p class="text-sm leading-6">{{ $errors->first('posible_duplicado') ?: 'Ya existe un propietario con el mismo teléfono o correo electrónico.' }}</p>
    </div>
    <ul class="flex flex-col gap-3" aria-label="Propietarios que coinciden">
        @foreach ($posiblesDuplicados as $duplicado)
            @php
                $coincidencias = collect($duplicado['coincide_por'] ?? [])
                    ->map(fn (string $criterio): string => $etiquetasCoincidencia[$criterio] ?? $criterio)
                    ->implode(' y ');
            @endphp
            <li class="flex flex-col gap-3 rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-4 py-3 text-on-surface sm:flex-row sm:items-center sm:justify-between">
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="flex flex-wrap items-center gap-2 font-bold text-primary">
                        {{ $duplicado['nombre_completo'] }}
                        <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $duplicado['codigo'] }}</span>
                        @if (($duplicado['estado'] ?? 'activo') !== 'activo')
                            <span class="rounded-full bg-surface-container-high px-3 py-1 text-xs font-semibold text-on-surface-variant">Inactivo</span>
                        @endif
                    </p>
                    <p class="text-sm text-on-surface-variant">{{ $duplicado['telefono'] ?: 'Sin teléfono' }} · <span class="break-all">{{ $duplicado['email'] ?: 'Sin correo' }}</span></p>
                    @if ($coincidencias !== '')
                        <p class="text-xs font-semibold text-on-surface-variant">Coincide por: {{ $coincidencias }}</p>
                    @endif
                </div>
                <a href="{{ $usarEnCita ? route('portal.citas.create', ['propietario_id' => $duplicado['id']]) : route('portal.propietarios.show', $duplicado['id']) }}" class="inline-flex min-h-10 shrink-0 items-center justify-center gap-2 rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    Usar este propietario<span class="sr-only"> {{ $duplicado['nombre_completo'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</div>
