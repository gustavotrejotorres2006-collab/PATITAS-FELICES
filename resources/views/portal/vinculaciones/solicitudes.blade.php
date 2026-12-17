{{--
    Solicitudes de vinculación enviadas por los clientes desde su portal (solo Administrador).

    Variables (SolicitudVinculacionController@index):
    - $solicitudes (LengthAwarePaginator<VinculacionPropietario>): pendientes, de la
      más antigua a la más reciente, con `propietario?` (incluidas las eliminadas, con
      su `origen`) y `cuenta?`.

    Cada solicitud muestra la ficha y la cuenta, avisos en texto cuando algo
    impediría confirmarla (el servidor vuelve a validarlo todo) y las acciones
    Confirmar y Rechazar (con motivo opcional de hasta 255 caracteres).
--}}
@extends('layouts.portal')

@use('App\Models\Propietario')
@use('App\Models\VinculacionPropietario')

@php
    $metodos = [
        VinculacionPropietario::METODO_CORREO_COINCIDENTE => 'Correo coincidente',
        VinculacionPropietario::METODO_PRESENCIAL => 'Verificación presencial',
        VinculacionPropietario::METODO_FUSION => 'Fusión de fichas',
        VinculacionPropietario::METODO_ALTA_PORTAL => 'Alta desde el portal',
    ];
    $claseBotonPrimario = 'inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-2 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary disabled:cursor-wait disabled:opacity-70 sm:w-auto';
    $claseBotonPeligro = 'inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full border border-error/40 px-4 text-sm font-semibold text-error transition-colors hover:bg-error/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-error disabled:cursor-wait disabled:opacity-70 sm:w-auto';
    $claseEtiqueta = 'text-xs font-bold uppercase tracking-wide text-on-surface-variant';
@endphp

@section('title', 'Solicitudes de vinculación')
@section('page-heading', 'Solicitudes de vinculación')
@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route(auth()->user()?->portalHomeRouteName() ?? 'portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.propietarios.index') }}" class="font-semibold text-primary">Propietarios</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Solicitudes de vinculación</span>
    </nav>
@endsection

@section('content')
    <section class="mx-auto flex max-w-5xl flex-col gap-6">
        <x-alerta-exito variante="suave" />
        <x-alerta-errores />

        <p class="leading-7 text-on-surface-variant">
            Clientes que encontraron una ficha con su correo y pidieron vincularla a su cuenta. Confirma solo si la ficha pertenece a la persona de la cuenta; al rechazar, la ficha no cambia.
        </p>

        <x-buscador :accion="route('portal.vinculaciones.solicitudes')" id="buscador-vinculaciones" etiqueta="Buscar solicitudes" placeholder="Nombre o correo" :valor="$termino" />

        @forelse ($solicitudes as $solicitud)
            @php
                $propietario = $solicitud->propietario;
                $cuenta = $solicitud->cuenta;
                $nombreFicha = $propietario ? trim($propietario->nombre.' '.$propietario->apellido) : null;
                $fichaDelPortal = $propietario?->origen === Propietario::ORIGEN_PORTAL;
                $avisos = array_values(array_filter([
                    $propietario === null ? 'La ficha ya no existe.' : null,
                    $propietario?->deleted_at !== null ? 'La ficha fue eliminada.' : null,
                    $propietario?->fusionado_en_id !== null ? 'La ficha se fusionó con otra.' : null,
                    $propietario && $propietario->estado !== 'activo' ? 'La ficha no está activa.' : null,
                    $propietario?->user_id !== null ? 'La ficha ya está vinculada a una cuenta.' : null,
                    $fichaDelPortal && $solicitud->metodo_verificacion === VinculacionPropietario::METODO_CORREO_COINCIDENTE
                        ? 'La ficha la registró el cliente en el portal: solo puede vincularse con verificación presencial.'
                        : null,
                    $cuenta === null ? 'La cuenta ya no existe.' : null,
                    $cuenta && $cuenta->estado !== 'activo' ? 'La cuenta no está activa.' : null,
                    $cuenta && $cuenta->email_verified_at === null ? 'La cuenta no tiene el correo verificado.' : null,
                    $propietario && $cuenta && filled($propietario->email) && mb_strtolower(trim($propietario->email)) !== mb_strtolower(trim($cuenta->email))
                        ? 'El correo de la ficha no coincide con el de la cuenta.'
                        : null,
                ]));
                $idMotivo = 'motivo-'.$solicitud->id;
            @endphp
            <article aria-labelledby="solicitud-{{ $solicitud->id }}" class="tarjeta-bento flex min-w-0 flex-col gap-5 p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 id="solicitud-{{ $solicitud->id }}" class="break-words text-lg font-bold text-primary">
                            {{ $nombreFicha ?: 'Ficha no disponible' }}
                        </h2>
                        <p class="mt-1 text-sm text-on-surface-variant">
                            Solicitada el {{ $solicitud->created_at?->format('d/m/Y H:i') }}
                            · {{ $metodos[$solicitud->metodo_verificacion] ?? 'Método no especificado' }}
                        </p>
                    </div>
                    <span class="rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant">Pendiente</span>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <section aria-label="Ficha del propietario" class="flex min-w-0 flex-col gap-3 rounded-xl bg-surface-container-low p-4">
                        <h3 class="flex items-center gap-2 text-sm font-bold text-primary">
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">group</span>
                            Ficha del propietario
                        </h3>
                        @if ($propietario)
                            <dl class="grid gap-2 text-sm">
                                <div>
                                    <dt class="{{ $claseEtiqueta }}">Origen</dt>
                                    <dd class="mt-0.5 text-on-surface">{{ $fichaDelPortal ? 'Registrada por el cliente en el portal' : 'Registrada en la clínica' }}</dd>
                                </div>
                                <div>
                                    <dt class="{{ $claseEtiqueta }}">Código</dt>
                                    <dd class="mt-0.5 text-on-surface">
                                        @if ($propietario->deleted_at === null)
                                            <a href="{{ route('portal.propietarios.show', $propietario) }}" class="font-semibold text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">{{ $propietario->codigo }}</a>
                                        @else
                                            {{ $propietario->codigo }}
                                        @endif
                                    </dd>
                                </div>
                                <div>
                                    <dt class="{{ $claseEtiqueta }}">Correo de la ficha</dt>
                                    <dd class="mt-0.5 break-all text-on-surface">{{ $propietario->email ?: 'Sin correo' }}</dd>
                                </div>
                            </dl>
                        @else
                            <p class="text-sm text-on-surface-variant">La ficha ya no está disponible.</p>
                        @endif
                    </section>

                    <section aria-label="Cuenta del cliente" class="flex min-w-0 flex-col gap-3 rounded-xl bg-surface-container-low p-4">
                        <h3 class="flex items-center gap-2 text-sm font-bold text-primary">
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">lock</span>
                            Cuenta que solicita
                        </h3>
                        @if ($cuenta)
                            <dl class="grid gap-2 text-sm">
                                <div>
                                    <dt class="{{ $claseEtiqueta }}">Nombre</dt>
                                    <dd class="mt-0.5 break-words text-on-surface">{{ $cuenta->name }}</dd>
                                </div>
                                <div>
                                    <dt class="{{ $claseEtiqueta }}">Correo</dt>
                                    <dd class="mt-0.5 break-all text-on-surface">
                                        {{ $cuenta->email }}
                                        <span class="ml-1 whitespace-nowrap text-xs text-on-surface-variant">({{ $cuenta->email_verified_at ? 'verificado' : 'sin verificar' }})</span>
                                    </dd>
                                </div>
                            </dl>
                            @include('portal.propietarios.partials.estado-cuenta-cliente', ['cuenta' => $cuenta])
                        @else
                            <p class="text-sm text-on-surface-variant">La cuenta ya no está disponible.</p>
                        @endif
                    </section>
                </div>

                @if ($avisos !== [])
                    <div role="note" class="rounded-xl border border-error/30 bg-error-container/40 px-4 py-3 text-sm text-on-error-container">
                        <p class="font-semibold">Revisa antes de confirmar:</p>
                        <ul class="mt-1 list-disc pl-5">
                            @foreach ($avisos as $aviso)
                                <li>{{ $aviso }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="grid gap-4 border-t border-outline-variant/40 pt-5 lg:grid-cols-[auto_minmax(0,1fr)] lg:items-end">
                    <form method="POST" action="{{ route('portal.vinculaciones.confirmar', $solicitud) }}" data-confirmacion="¿Confirmar la vinculación de la ficha {{ $propietario?->codigo }} con la cuenta {{ $cuenta?->email }}?">
                        @csrf
                        <button type="submit" class="{{ $claseBotonPrimario }}">
                            Confirmar vinculación
                        </button>
                    </form>

                    <form method="POST" action="{{ route('portal.vinculaciones.rechazar', $solicitud) }}" data-confirmacion="¿Rechazar esta solicitud? La ficha no cambiará." class="flex flex-col gap-3 sm:flex-row sm:items-end">
                        @csrf
                        <div class="flex min-w-0 flex-1 flex-col gap-2">
                            <label for="{{ $idMotivo }}" class="text-sm font-semibold text-primary">Motivo del rechazo (opcional)</label>
                            <input id="{{ $idMotivo }}" name="motivo" maxlength="255" class="campo min-h-11 px-4 py-2" placeholder="Ej.: la ficha es de otra persona">
                        </div>
                        <button type="submit" class="{{ $claseBotonPeligro }}">
                            Rechazar
                        </button>
                    </form>
                </div>
            </article>
        @empty
            <div class="tarjeta-bento flex flex-col items-center gap-3 border-dashed px-5 py-10 text-center">
                <span class="grid size-12 place-items-center rounded-full bg-surface-container text-primary">
                    <span class="material-symbols-outlined" aria-hidden="true">group</span>
                </span>
                <h2 class="text-lg font-bold text-primary">{{ $termino === '' ? 'No hay solicitudes pendientes' : 'Ninguna solicitud coincide con la búsqueda' }}</h2>
                <p class="max-w-md text-sm leading-6 text-on-surface-variant">Cuando un cliente pida vincular su cuenta con su ficha, aparecerá aquí para que la revises.</p>
            </div>
        @endforelse

        @if ($solicitudes->hasPages())
            {{ $solicitudes->links() }}
        @endif
    </section>
@endsection
