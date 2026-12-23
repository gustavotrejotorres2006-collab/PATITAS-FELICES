@extends('layouts.cliente')

@use('App\Services\FormatoNumero')

@section('title', 'Detalle de cita')
@section('page-heading', 'Detalle de cita')

@section('content')
    @if (session('pago_retorno') && $anticipo?->pagoEnLinea?->estaAprobado())
        <x-recibo-pago :pago="$anticipo->pagoEnLinea" concepto="Anticipo de la cita" />
    @endif

    <div class="flex flex-col gap-2">
        <p class="max-w-2xl leading-7 text-on-surface-variant">Consulta el estado y los datos de tu cita.</p>
    </div>

    @include('cliente.partials.cita', ['cita' => $cita, 'mostrarAnio' => true])

    @if ($anticipo !== null)
        <section aria-labelledby="anticipo-titulo" class="tarjeta-bento flex flex-col gap-3 p-4 sm:p-6">
            <h2 id="anticipo-titulo" class="text-lg font-bold text-primary">Anticipo registrado</h2>
            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                <div class="flex flex-col gap-1">
                    <dt class="font-semibold text-on-surface-variant">Monto</dt>
                    <dd class="font-bold text-on-surface">{{ FormatoNumero::moneda((float) $anticipo->monto) }} MXN</dd>
                </div>
                <div class="flex flex-col gap-1">
                    <dt class="font-semibold text-on-surface-variant">Estado</dt>
                    <dd class="font-bold text-on-surface">{{ str($anticipo->estado)->replace('_', ' ')->ucfirst() }}</dd>
                </div>
            </dl>

            @if ($cita->estado === 'pendiente_pago')
                <p class="text-sm leading-6 text-on-surface-variant">
                    Agendar ya no requiere anticipo. Si este horario se libera, puedes agendar de nuevo sin pago.
                </p>
            @endif
        </section>
    @endif

    @if (
        (in_array($cita->estado, ['pendiente', 'confirmada', 'pendiente_pago'], true) && $cita->inicio?->isFuture())
        || ($cita->estado === 'cancelada' && $anticipo?->estado === 'pagado' && $anticipo->reembolso_idempotency_key !== null)
    )
        <form method="POST" action="{{ route('cliente.citas.cancelar', $cita->id) }}" data-confirmacion="{{ $cita->estado === 'cancelada' ? '' : '¿Cancelar tu cita del '.$cita->inicio->format('d/m/Y H:i').'? Esta acción no se puede deshacer.' }}" class="w-fit">
            @csrf
            @method('PATCH')
            <button type="submit" class="inline-flex min-h-12 items-center gap-2 rounded-full border border-error/40 px-4 py-3 text-sm font-bold text-error transition-colors hover:bg-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                <x-marca.icono nombre="event_busy" class="text-xl" />
                {{ $cita->estado === 'cancelada' ? 'Consultar reembolso' : 'Cancelar cita' }}
            </button>
        </form>
    @endif

    <a href="{{ route('cliente.citas.index') }}" class="inline-flex min-h-11 w-fit items-center gap-2 rounded-full px-3 text-sm font-semibold text-primary hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Volver a mis citas
    </a>
@endsection
