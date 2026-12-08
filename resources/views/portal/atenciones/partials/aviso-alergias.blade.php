{{--
    Aviso destacado de las alergias activas de la mascota (`role="alert"`).

    - `$alergias`: colección de alergias activas (`Mascota::alergiasActivas`).
    No se renderiza nada si la mascota no tiene alergias activas.
--}}
@if ($alergias->isNotEmpty())
    <div role="alert" class="mt-4 flex min-w-0 items-start gap-3 rounded-xl border border-error/40 bg-error-container px-4 py-3 text-sm text-on-error-container">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">medical_information</span>
        <div class="min-w-0">
            <p class="font-bold">Alergias activas</p>
            <ul class="mt-1 list-inside list-disc">
                @foreach ($alergias as $alergia)
                    <li class="break-words">{{ $alergia->sustancia }}@if ($alergia->severidad) ({{ $alergia->severidad }})@endif</li>
                @endforeach
            </ul>
        </div>
    </div>
@endif
