@extends('layouts.cliente')

@section('title', 'Detalle de cita')

@section('content')
    @if (session('pago_retorno') && $anticipo?->pagoEnLinea?->estaAprobado())
        <x-recibo-pago :pago="$anticipo->pagoEnLinea" concepto="Anticipo de la cita" />
    @endif

    <div class="flex flex-col gap-2">
        <p class="text-sm font-bold uppercase tracking-widest text-secondary">Mi cuenta</p>
        <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Detalle de cita</h1>
        <p class="max-w-2xl leading-7 text-on-surface-variant">Consulta el estado y los datos de tu cita.</p>
    </div>

    @include('cliente.partials.cita', ['cita' => $cita, 'mostrarAnio' => true])

    @if ($anticipo !== null)
        <section aria-labelledby="anticipo-titulo" class="flex flex-col gap-3 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-4 shadow-sm sm:p-6">
            <h2 id="anticipo-titulo" class="text-lg font-bold text-primary">Anticipo de la cita</h2>
            <dl class="grid gap-2 text-sm sm:grid-cols-2">
                <div class="flex flex-col gap-1">
                    <dt class="font-semibold text-on-surface-variant">Monto</dt>
                    <dd class="font-bold text-on-surface">${{ number_format((float) $anticipo->monto, 2) }} MXN</dd>
                </div>
                <div class="flex flex-col gap-1">
                    <dt class="font-semibold text-on-surface-variant">Estado</dt>
                    <dd class="font-bold text-on-surface">{{ str($anticipo->estado)->replace('_', ' ')->ucfirst() }}</dd>
                </div>
            </dl>

            @if ($cita->estado === 'pendiente_pago' && $cita->retenida_hasta !== null)
                <p class="text-sm leading-6 text-on-surface-variant">
                    Horario retenido hasta {{ $cita->retenida_hasta->format('d/m/Y H:i') }} h.
                </p>
                @if ($anticipo->estado === 'pendiente' && $cita->retenida_hasta->isFuture())
                    @if ($pagosDisponibles)
                        <form method="POST" action="{{ route('cliente.citas.pago', $cita->id) }}">
                            @csrf
                            <button type="submit" class="inline-flex min-h-12 items-center gap-2 rounded-lg bg-primary px-5 py-3 text-sm font-bold text-on-primary transition-colors hover:bg-primary/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                                <span class="material-symbols-outlined text-xl" aria-hidden="true">payments</span>
                                Pagar anticipo
                            </button>
                        </form>
                    @else
                        <p role="status" class="text-sm font-semibold text-error">Pagos en línea no disponibles.</p>
                    @endif
                @endif
            @endif
        </section>
    @endif

    @if (
        (in_array($cita->estado, ['pendiente', 'confirmada', 'pendiente_pago'], true) && $cita->inicio?->isFuture())
        || ($cita->estado === 'cancelada' && $anticipo?->estado === 'pagado' && $anticipo->reembolso_idempotency_key !== null)
    )
        <form method="POST" action="{{ route('cliente.citas.cancelar', $cita->id) }}" class="w-fit">
            @csrf
            @method('PATCH')
            <button type="submit" class="inline-flex min-h-12 items-center gap-2 rounded-lg border border-error/40 px-4 py-3 text-sm font-bold text-error transition-colors hover:bg-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                <span class="material-symbols-outlined text-xl" aria-hidden="true">event_busy</span>
                {{ $cita->estado === 'cancelada' ? 'Consultar reembolso' : 'Cancelar cita' }}
            </button>
        </form>
    @endif

    <a href="{{ route('cliente.citas.index') }}" class="inline-flex min-h-11 w-fit items-center gap-2 rounded-lg px-3 text-sm font-semibold text-primary hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
        Volver a mis citas
    </a>
@endsection
