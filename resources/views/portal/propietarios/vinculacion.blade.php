{{--
    Vinculación auditada de una ficha de propietario con una cuenta de cliente (solo Administrador).

    Variables esperadas:
    - $propietario (Propietario): ficha que se vincula.
    - $candidatos (Collection<User>): cuentas cliente con el mismo correo verificado que la ficha.
    - $correoBuscado (string): correo recibido en ?correo_cuenta= para la verificación presencial.
    - $cuentaEncontrada (?User): cuenta cliente activa encontrada con $correoBuscado.
    - $vinculacionActiva (?VinculacionPropietario): vinculación vigente, con la relación cuenta.
    - $historial (Collection<VinculacionPropietario>): vinculaciones previas con cuenta, verificador y revertidor.
--}}
@extends('layouts.portal')

@use('App\Models\VinculacionPropietario')

@php
    $candidatos = $candidatos ?? collect();
    $historial = $historial ?? collect();
    $correoBuscado = trim((string) ($correoBuscado ?? ''));
    $cuentaEncontrada = $cuentaEncontrada ?? null;
    $vinculacionActiva = $vinculacionActiva ?? null;
    $nombreCompleto = trim($propietario->nombre.' '.$propietario->apellido);
    $claseCampo = 'min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
    $claseBotonPrimario = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-wait disabled:opacity-70';
    $metodos = [
        VinculacionPropietario::METODO_CORREO_COINCIDENTE => 'Correo coincidente',
        VinculacionPropietario::METODO_PRESENCIAL => 'Verificación presencial',
    ];
    $estados = [
        VinculacionPropietario::ESTADO_ACTIVA => ['Activa', 'bg-secondary-container text-on-secondary-container'],
        VinculacionPropietario::ESTADO_REVERTIDA => ['Revertida', 'bg-surface-container text-on-surface-variant'],
        VinculacionPropietario::ESTADO_PENDIENTE => ['Pendiente', 'bg-surface-container text-on-surface-variant'],
        VinculacionPropietario::ESTADO_RECHAZADA => ['Rechazada', 'bg-error-container text-on-error-container'],
        VinculacionPropietario::ESTADO_EXPIRADA => ['Expirada', 'bg-surface-container text-on-surface-variant'],
    ];
    /**
     * Indica si los errores de validación pertenecen al formulario indicado, para no
     * repetirlos en cada formulario de la página cuando hay varios candidatos.
     */
    $esFormularioEnviado = fn (string $metodo, int|string $userId): bool => old('metodo_verificacion') === $metodo
        && (string) old('user_id') === (string) $userId;
@endphp

@section('title', 'Vincular con una cuenta de cliente')
@section('portal-section', 'Directorio')
@section('page-heading', 'Vincular con una cuenta de cliente')
@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route(auth()->user()?->portalHomeRouteName() ?? 'portal.citas.index') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.propietarios.index') }}" class="font-semibold text-primary">Propietarios</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.propietarios.show', $propietario) }}" class="font-semibold text-primary">{{ $nombreCompleto }}</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Vincular cuenta</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-4xl flex-col gap-6">
        @if (session('success'))
            <p role="status" class="rounded-xl border border-secondary/30 bg-secondary-container/40 px-4 py-3 font-medium text-on-secondary-container">{{ session('success') }}</p>
        @endif

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-error/30 bg-error-container px-4 py-3 text-sm text-on-error-container">
                <p class="font-semibold">No se pudo completar la operación.</p>
                <ul class="mt-1 list-disc pl-5">
                    @foreach ($errors->all() as $mensaje)
                        <li>{{ $mensaje }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <article aria-labelledby="ficha-titulo" class="grid gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:grid-cols-2 sm:p-6">
            <h2 id="ficha-titulo" class="sr-only">Ficha del propietario</h2>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Propietario</p>
                <p class="mt-1 font-semibold text-on-surface">{{ $nombreCompleto }}</p>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Código de cliente</p>
                <p class="mt-1 font-semibold text-primary">{{ $propietario->codigo }}</p>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Teléfono</p>
                <p class="mt-1 text-on-surface">{{ $propietario->telefono ?: 'No registrado' }}</p>
            </div>
            <div>
                <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Correo electrónico</p>
                <p class="mt-1 break-all text-on-surface">{{ $propietario->email ?: 'No registrado' }}</p>
            </div>
        </article>

        <aside aria-labelledby="info-vinculacion-titulo" class="grid gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-low p-5 sm:grid-cols-2 sm:p-6">
            <h2 id="info-vinculacion-titulo" class="text-lg font-bold text-primary sm:col-span-2">Antes de vincular</h2>
            <div>
                <h3 class="text-sm font-bold text-primary">Qué hace la vinculación</h3>
                <ul class="mt-2 flex list-disc flex-col gap-1 pl-5 text-sm text-on-surface-variant">
                    <li>Asigna la cuenta de cliente a esta ficha de propietario.</li>
                    <li>Conserva mascotas, citas, expedientes, vacunas, cirugías, hospitalizaciones, pagos y autorías tal como están.</li>
                    <li>Se puede deshacer en cualquier momento.</li>
                    <li>Queda registrado quién la realizó y cuándo.</li>
                </ul>
            </div>
            <div>
                <h3 class="text-sm font-bold text-primary">Qué no hace</h3>
                <ul class="mt-2 flex list-disc flex-col gap-1 pl-5 text-sm text-on-surface-variant">
                    <li>No fusiona ni borra fichas de propietario.</li>
                    <li>No vincula por coincidencia de nombre.</li>
                </ul>
            </div>
        </aside>

        @if ($vinculacionActiva)
            <section aria-labelledby="vinculacion-actual-titulo" class="flex flex-col gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
                <div>
                    <h2 id="vinculacion-actual-titulo" class="text-xl font-bold text-primary">Vinculación actual</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Esta ficha ya está vinculada con una cuenta de cliente.</p>
                </div>
                <dl class="grid gap-4 sm:grid-cols-3">
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Cuenta</dt>
                        <dd class="mt-1 font-semibold text-on-surface">{{ $vinculacionActiva->cuenta?->name ?? 'Cuenta no disponible' }}</dd>
                        <dd class="break-all text-sm text-on-surface-variant">{{ $vinculacionActiva->cuenta?->email }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Método</dt>
                        <dd class="mt-1 text-on-surface">{{ $metodos[$vinculacionActiva->metodo_verificacion] ?? $vinculacionActiva->metodo_verificacion }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Vinculada desde</dt>
                        <dd class="mt-1 text-on-surface">{{ $vinculacionActiva->vinculada_at?->format('d/m/Y H:i') ?? 'Sin fecha' }}</dd>
                    </div>
                </dl>

                <form method="POST" action="{{ route('portal.vinculaciones.revertir', $vinculacionActiva) }}" data-confirmacion="¿Deshacer la vinculación de la ficha {{ $propietario->codigo }} con la cuenta {{ $vinculacionActiva->cuenta?->email ?? 'actual' }}? La ficha quedará sin cuenta; no se elimina ningún registro." class="flex flex-col gap-4 border-t border-outline-variant/40 pt-5">
                    @csrf
                    <h3 class="text-lg font-bold text-primary">Deshacer la vinculación</h3>
                    <p class="text-sm text-on-surface-variant">La ficha volverá a quedar sin cuenta. Ningún registro clínico ni administrativo se elimina.</p>
                    <div class="flex flex-col gap-2">
                        <label for="motivo_reversion" class="text-sm font-semibold text-primary">Motivo de la reversión <span aria-hidden="true">*</span></label>
                        <p id="motivo-reversion-ayuda" class="text-xs text-on-surface-variant">Explica por qué se deshace la vinculación (queda en el historial).</p>
                        <textarea id="motivo_reversion" name="motivo_reversion" rows="3" required maxlength="1000" class="rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30" @error('motivo_reversion') aria-invalid="true" aria-describedby="motivo-reversion-ayuda motivo-reversion-error" @else aria-describedby="motivo-reversion-ayuda" @enderror>{{ old('motivo_reversion') }}</textarea>
                        @error('motivo_reversion') <p id="motivo-reversion-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="confirmacion-revertir" class="flex items-start gap-3 text-sm text-on-surface">
                            <input id="confirmacion-revertir" type="checkbox" name="confirmacion" value="1" required @checked(old('confirmacion')) class="mt-0.5 size-4 accent-primary" @error('confirmacion') aria-invalid="true" aria-describedby="confirmacion-revertir-error" @enderror>
                            Confirmo que quiero deshacer la vinculación
                        </label>
                        @error('confirmacion') <p id="confirmacion-revertir-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap justify-end gap-3">
                        <a href="{{ route('portal.propietarios.show', $propietario) }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                        <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-error px-5 py-2 text-sm font-semibold text-on-error transition-colors hover:bg-on-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-wait disabled:opacity-70">
                            Deshacer vinculación
                        </button>
                    </div>
                </form>
            </section>
        @else
            <section aria-labelledby="candidatos-titulo" class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
                <div>
                    <h2 id="candidatos-titulo" class="text-xl font-bold text-primary">Cuentas con el mismo correo verificado</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Cuentas de cliente cuyo correo verificado coincide con el de la ficha.</p>
                </div>

                @if (! $propietario->email)
                    <p role="note" class="rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">La ficha no tiene correo registrado, por lo que no hay cuentas coincidentes. Usa la verificación presencial.</p>
                @elseif ($candidatos->isEmpty())
                    <p role="note" class="rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">No hay cuentas de cliente con el mismo correo verificado. Usa la verificación presencial.</p>
                @else
                    <ul class="flex flex-col gap-4">
                        @foreach ($candidatos as $candidato)
                            @php
                                $enviado = $esFormularioEnviado(VinculacionPropietario::METODO_CORREO_COINCIDENTE, $candidato->id);
                                $idConfirmacion = 'confirmacion-correo-'.$candidato->id;
                            @endphp
                            <li class="rounded-xl border border-outline-variant/50 p-4">
                                <form method="POST" action="{{ route('portal.propietarios.vinculaciones.store', $propietario) }}" data-confirmacion="¿Vincular la ficha {{ $propietario->codigo }} ({{ $nombreCompleto }}) con la cuenta {{ $candidato->email }}? La operación queda registrada en el historial." class="flex flex-col gap-4">
                                    @csrf
                                    <input type="hidden" name="user_id" value="{{ $candidato->id }}">
                                    <input type="hidden" name="metodo_verificacion" value="{{ VinculacionPropietario::METODO_CORREO_COINCIDENTE }}">
                                    <div>
                                        <p class="font-semibold text-on-surface">{{ $candidato->name }}</p>
                                        <p class="break-all text-sm text-on-surface-variant">{{ $candidato->email }}</p>
                                    </div>
                                    <div class="flex flex-col gap-2">
                                        <label for="{{ $idConfirmacion }}" class="flex items-start gap-3 text-sm text-on-surface">
                                            <input id="{{ $idConfirmacion }}" type="checkbox" name="confirmacion" value="1" required @checked($enviado && old('confirmacion')) class="mt-0.5 size-4 accent-primary" @if ($enviado && $errors->has('confirmacion')) aria-invalid="true" aria-describedby="{{ $idConfirmacion }}-error" @endif>
                                            Confirmo que verifiqué que esta cuenta pertenece al titular
                                        </label>
                                        @if ($enviado && $errors->has('confirmacion'))
                                            <p id="{{ $idConfirmacion }}-error" class="text-sm text-error">{{ $errors->first('confirmacion') }}</p>
                                        @endif
                                    </div>
                                    <div class="flex justify-end">
                                        <button type="submit" class="{{ $claseBotonPrimario }}">
                                            <span class="material-symbols-outlined text-lg" aria-hidden="true">person_add</span>
                                            Vincular con esta cuenta
                                        </button>
                                    </div>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            <section aria-labelledby="presencial-titulo" class="flex flex-col gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
                <div>
                    <h2 id="presencial-titulo" class="text-xl font-bold text-primary">Verificación presencial</h2>
                    <p class="mt-1 text-sm text-on-surface-variant">Comprueba la identidad del titular en mostrador y busca su cuenta de cliente por correo electrónico.</p>
                </div>

                <form method="GET" action="{{ route('portal.propietarios.vinculacion.create', $propietario) }}" role="search" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <div class="flex grow flex-col gap-2">
                        <label for="correo_cuenta" class="text-sm font-semibold text-primary">Correo de la cuenta</label>
                        <input id="correo_cuenta" name="correo_cuenta" type="email" value="{{ $correoBuscado }}" maxlength="255" required autocomplete="off" class="{{ $claseCampo }}" @error('correo_cuenta') aria-invalid="true" aria-describedby="correo-cuenta-error" @enderror>
                        @error('correo_cuenta') <p id="correo-cuenta-error" class="text-sm text-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 py-2 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">search</span>
                        Buscar cuenta
                    </button>
                </form>

                @if ($cuentaEncontrada)
                    @php
                        $enviado = $esFormularioEnviado(VinculacionPropietario::METODO_PRESENCIAL, $cuentaEncontrada->id);
                    @endphp
                    <form method="POST" action="{{ route('portal.propietarios.vinculaciones.store', $propietario) }}" data-confirmacion="¿Vincular la ficha {{ $propietario->codigo }} ({{ $nombreCompleto }}) con la cuenta {{ $cuentaEncontrada->email }} tras la verificación presencial? La operación queda registrada en el historial." class="flex flex-col gap-4 rounded-xl border border-outline-variant/50 p-4">
                        @csrf
                        <input type="hidden" name="user_id" value="{{ $cuentaEncontrada->id }}">
                        <input type="hidden" name="metodo_verificacion" value="{{ VinculacionPropietario::METODO_PRESENCIAL }}">
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-on-surface-variant">Cuenta encontrada</p>
                            <p class="mt-1 font-semibold text-on-surface">{{ $cuentaEncontrada->name }}</p>
                            <p class="break-all text-sm text-on-surface-variant">{{ $cuentaEncontrada->email }}</p>
                        </div>
                        <div class="flex flex-col gap-2">
                            <label for="evidencia" class="text-sm font-semibold text-primary">Evidencia de la verificación <span aria-hidden="true">*</span></label>
                            <input id="evidencia" name="evidencia" value="{{ $enviado ? old('evidencia') : '' }}" maxlength="255" required autocomplete="off" placeholder="Ej.: INE terminación 1234" aria-describedby="evidencia-ayuda{{ $enviado && $errors->has('evidencia') ? ' evidencia-error' : '' }}" class="{{ $claseCampo }}" @if ($enviado && $errors->has('evidencia')) aria-invalid="true" @endif>
                            <p id="evidencia-ayuda" class="text-xs text-on-surface-variant">Solo tipo de documento y últimos 4 dígitos, o una nota breve. No escribas el número completo.</p>
                            @if ($enviado && $errors->has('evidencia'))
                                <p id="evidencia-error" class="text-sm text-error">{{ $errors->first('evidencia') }}</p>
                            @endif
                        </div>
                        <div class="flex flex-col gap-2">
                            <label for="confirmacion-presencial" class="flex items-start gap-3 text-sm text-on-surface">
                                <input id="confirmacion-presencial" type="checkbox" name="confirmacion" value="1" required @checked($enviado && old('confirmacion')) class="mt-0.5 size-4 accent-primary" @if ($enviado && $errors->has('confirmacion')) aria-invalid="true" aria-describedby="confirmacion-presencial-error" @endif>
                                Confirmo que verifiqué que esta cuenta pertenece al titular
                            </label>
                            @if ($enviado && $errors->has('confirmacion'))
                                <p id="confirmacion-presencial-error" class="text-sm text-error">{{ $errors->first('confirmacion') }}</p>
                            @endif
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="{{ $claseBotonPrimario }}">
                                <span class="material-symbols-outlined text-lg" aria-hidden="true">person_add</span>
                                Vincular tras verificación presencial
                            </button>
                        </div>
                    </form>
                @elseif ($correoBuscado !== '')
                    <p role="status" class="rounded-lg bg-surface-container-low px-4 py-3 text-sm text-on-surface-variant">No hay una cuenta de cliente activa con ese correo.</p>
                @endif
            </section>
        @endif

        <section aria-labelledby="historial-titulo" class="flex flex-col gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-6">
            <h2 id="historial-titulo" class="text-xl font-bold text-primary">Historial de vinculaciones</h2>

            @if ($historial->isEmpty())
                <p class="text-sm text-on-surface-variant">Esta ficha no tiene vinculaciones registradas.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[48rem] border-collapse text-left text-sm">
                        <caption class="sr-only">Historial de vinculaciones de {{ $nombreCompleto }}</caption>
                        <thead class="bg-surface-container-low text-xs uppercase tracking-wide text-on-surface-variant">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Cuenta</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Método</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Vinculación</th>
                                <th scope="col" class="px-4 py-3 font-semibold">Reversión</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-outline-variant/40">
                            @foreach ($historial as $registro)
                                @php
                                    [$textoEstado, $claseEstado] = $estados[$registro->estado] ?? [ucfirst((string) $registro->estado), 'bg-surface-container text-on-surface-variant'];
                                @endphp
                                <tr class="align-top">
                                    <td class="whitespace-nowrap px-4 py-4">
                                        <span class="inline-flex rounded-full px-2.5 py-1 text-xs font-semibold {{ $claseEstado }}">{{ $textoEstado }}</span>
                                    </td>
                                    <td class="px-4 py-4">
                                        <p class="font-semibold text-on-surface">{{ $registro->cuenta?->name ?? 'Cuenta no disponible' }}</p>
                                        <p class="break-all text-xs text-on-surface-variant">{{ $registro->cuenta?->email }}</p>
                                    </td>
                                    <td class="px-4 py-4">{{ $metodos[$registro->metodo_verificacion] ?? ($registro->metodo_verificacion ?: 'Sin método') }}</td>
                                    <td class="px-4 py-4">
                                        <p class="text-on-surface">{{ $registro->vinculada_at?->format('d/m/Y H:i') ?? 'Sin fecha' }}</p>
                                        <p class="text-xs text-on-surface-variant">Verificó: {{ $registro->verificador?->name ?? 'No registrado' }}</p>
                                    </td>
                                    <td class="px-4 py-4">
                                        @if ($registro->revertida_at)
                                            <p class="text-on-surface">{{ $registro->revertida_at->format('d/m/Y H:i') }}</p>
                                            <p class="text-xs text-on-surface-variant">Revirtió: {{ $registro->revertidor?->name ?? 'No registrado' }}</p>
                                            <p class="mt-1 whitespace-pre-line text-xs text-on-surface-variant">Motivo: {{ $registro->motivo_reversion ?: 'Sin motivo indicado' }}</p>
                                        @else
                                            <span class="text-on-surface-variant">Sin reversión</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </section>
@endsection
