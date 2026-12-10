{{--
    Tarjeta enlazada de una mascota del cliente (inicio y «Mis mascotas»).

    - `$mascota` (Mascota): id, nombre, especie, raza, sexo, fecha_nacimiento,
      validado_at, origen. Si la registró el cliente (origen `portal`) y aún no
      tiene `validado_at`, se avisa que el personal confirmará sus datos en la
      próxima visita.
--}}
@php
    $etiquetasSexo = ['macho' => 'Macho', 'hembra' => 'Hembra'];
    $detalleMascota = collect([
        ucfirst((string) $mascota->especie),
        $mascota->raza,
        $etiquetasSexo[$mascota->sexo] ?? null,
    ])->filter()->join(' · ');
@endphp
<a href="{{ route('cliente.mascotas.show', $mascota->id) }}" class="group flex min-w-0 items-center gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm transition-colors hover:border-secondary/60 hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-secondary-container/60 text-on-secondary-container">
        <span class="material-symbols-outlined text-2xl" aria-hidden="true">pets</span>
    </span>
    <span class="min-w-0 flex-1">
        <span class="block break-words text-base font-bold text-primary">{{ $mascota->nombre }}</span>
        <span class="mt-0.5 block break-words text-sm text-on-surface-variant">{{ $detalleMascota }}</span>
        @if ($mascota->estaPendienteDeValidar())
            <span class="mt-2 inline-flex rounded-full border border-tertiary/40 bg-surface-container-high px-2.5 py-0.5 text-xs font-semibold text-on-surface">Pendiente de validar en tu próxima visita</span>
        @endif
    </span>
    <span class="material-symbols-outlined shrink-0 text-xl text-on-surface-variant transition-transform group-hover:translate-x-0.5" aria-hidden="true">arrow_forward</span>
</a>
