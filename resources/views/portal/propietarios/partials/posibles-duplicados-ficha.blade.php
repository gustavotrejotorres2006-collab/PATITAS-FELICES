{{--
    Sección informativa de la ficha del propietario con sus posibles duplicados
    (mismo teléfono normalizado o mismo correo). No es una alerta: no interrumpe
    a los lectores de pantalla; solo ofrece revisar cada coincidencia.

    Variables:
    - $propietario (Propietario): propietario de la ficha (el que se conservaría).
    - $posiblesDuplicados (Collection<Propietario>): coincidencias (id, codigo, nombre,
      apellido, telefono, email, estado).
--}}
<section aria-labelledby="posibles-duplicados-ficha-titulo" class="flex flex-col gap-4 rounded-2xl border border-secondary/40 bg-surface-container-low p-5 sm:p-6">
    <div class="flex items-start gap-3">
        <span class="material-symbols-outlined mt-0.5 text-2xl text-secondary" aria-hidden="true">group</span>
        <div>
            <h2 id="posibles-duplicados-ficha-titulo" class="text-xl font-bold text-primary">Posibles registros duplicados</h2>
            <p class="mt-1 text-sm text-on-surface-variant">
                {{ $posiblesDuplicados->count() === 1 ? 'Otro propietario tiene' : $posiblesDuplicados->count().' propietarios tienen' }}
                el mismo teléfono o correo electrónico. Si es la misma persona, revisa la fusión para unir los registros.
            </p>
        </div>
    </div>
    <ul class="flex flex-col gap-3">
        @foreach ($posiblesDuplicados as $duplicado)
            @php
                $nombreDuplicado = trim($duplicado->nombre.' '.$duplicado->apellido);
            @endphp
            <li class="flex min-w-0 flex-col gap-3 rounded-xl border border-outline-variant/50 bg-surface-container-lowest px-4 py-3 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="flex flex-wrap items-center gap-2 font-bold text-primary">
                        <span class="break-words">{{ $nombreDuplicado }}</span>
                        <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">{{ $duplicado->codigo }}</span>
                        @if ($duplicado->estado !== 'activo')
                            <span class="rounded-full bg-surface-container-high px-3 py-1 text-xs font-semibold text-on-surface-variant">Inactivo</span>
                        @endif
                    </p>
                    <p class="text-sm text-on-surface-variant">{{ $duplicado->telefono ?: 'Sin teléfono' }} · <span class="break-all">{{ $duplicado->email ?: 'Sin correo' }}</span></p>
                </div>
                <div class="flex shrink-0 flex-col gap-2 sm:flex-row">
                    <a href="{{ route('portal.propietarios.show', $duplicado) }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Ver ficha<span class="sr-only"> de {{ $nombreDuplicado }}</span>
                    </a>
                    <a href="{{ route('portal.propietarios.fusion.preview', [$propietario, $duplicado]) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-lg bg-primary-container px-3 text-sm font-semibold text-on-primary hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Revisar fusión<span class="sr-only"> con {{ $nombreDuplicado }}</span>
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
                    </a>
                </div>
            </li>
        @endforeach
    </ul>
</section>
