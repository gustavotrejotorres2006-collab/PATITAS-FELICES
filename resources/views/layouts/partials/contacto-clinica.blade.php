{{--
    Datos de contacto de la clínica para el pie del sitio público.

    Lee los datos de `ConfiguracionClinicaService` (editables en el portal, con
    `config('clinica.*')` como respaldo); cada dato
    vacío se omite y, si no hay ninguno, se muestra un texto neutro. Las redes
    solo se enlazan si son URL http(s), para no aceptar esquemas como `javascript:`.
--}}
@php
    $contactoClinica = app(\App\Services\ConfiguracionClinicaService::class)->contacto();
    $telefonoClinica = trim((string) ($contactoClinica['telefono'] ?? ''));
    $whatsappClinica = preg_replace('/\D+/', '', (string) ($contactoClinica['whatsapp'] ?? ''));
    $correoClinica = trim((string) ($contactoClinica['correo'] ?? ''));
    $direccionClinica = trim((string) ($contactoClinica['direccion'] ?? ''));
    $horarioClinica = trim((string) ($contactoClinica['horario'] ?? ''));
    $redesClinica = collect([
        'Facebook' => $contactoClinica['facebook_url'],
        'Instagram' => $contactoClinica['instagram_url'],
    ])->filter(fn ($url): bool => is_string($url) && preg_match('#^https?://#i', $url) === 1);
    $hayContacto = filled($telefonoClinica) || filled($whatsappClinica) || filled($correoClinica)
        || filled($direccionClinica) || filled($horarioClinica) || $redesClinica->isNotEmpty();
    $claseEnlaceContacto = 'rounded-md font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary';
@endphp
<div class="flex flex-col gap-4">
    <h2 class="text-base font-bold text-primary">Contacto</h2>
    @if ($hayContacto)
        <dl class="grid gap-x-8 gap-y-3 sm:grid-cols-2 lg:grid-cols-3">
            @if (filled($telefonoClinica))
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider">Teléfono</dt>
                    <dd><a href="tel:{{ preg_replace('/[^\d+]/', '', $telefonoClinica) }}" class="{{ $claseEnlaceContacto }}">{{ $telefonoClinica }}</a></dd>
                </div>
            @endif
            @if (filled($whatsappClinica))
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider">WhatsApp</dt>
                    <dd><a href="https://wa.me/{{ $whatsappClinica }}" target="_blank" rel="noopener noreferrer" class="{{ $claseEnlaceContacto }}">Escríbenos por WhatsApp<span class="sr-only"> (se abre en una pestaña nueva)</span></a></dd>
                </div>
            @endif
            @if (filled($correoClinica))
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider">Correo</dt>
                    <dd><a href="mailto:{{ $correoClinica }}" class="{{ $claseEnlaceContacto }} break-all">{{ $correoClinica }}</a></dd>
                </div>
            @endif
            @if (filled($direccionClinica))
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider">Dirección</dt>
                    <dd class="text-on-surface">{{ $direccionClinica }}</dd>
                </div>
            @endif
            @if (filled($horarioClinica))
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider">Horario</dt>
                    <dd class="text-on-surface">{{ $horarioClinica }}</dd>
                </div>
            @endif
            @if ($redesClinica->isNotEmpty())
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider">Redes sociales</dt>
                    <dd class="flex flex-wrap gap-x-4 gap-y-1">
                        @foreach ($redesClinica as $nombreRed => $urlRed)
                            <a href="{{ $urlRed }}" target="_blank" rel="noopener noreferrer" class="{{ $claseEnlaceContacto }}">{{ $nombreRed }}<span class="sr-only"> (se abre en una pestaña nueva)</span></a>
                        @endforeach
                    </dd>
                </div>
            @endif
        </dl>
    @else
        <p>Visítanos en la clínica: con gusto te atendemos y agendamos la consulta de tu mascota.</p>
    @endif
</div>
