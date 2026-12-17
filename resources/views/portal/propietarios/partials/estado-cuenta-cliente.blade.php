{{--
    Estado de una cuenta de cliente (rol Propietario) y botón para
    desactivarla o reactivarla, con confirmación previa (`data-confirmacion`,
    véase `portal/partials/confirmacion`). Solo para Administrador: quien
    incluye el parcial debe comprobarlo.

    Variables:
    - $cuenta (User): con `id`, `name` y `estado` cargados.
--}}
@php
    $cuentaActiva = $cuenta->estado === 'activo';
    $mensajeConfirmacion = $cuentaActiva
        ? "¿Desactivar la cuenta de cliente de {$cuenta->name}? Se cerrarán sus sesiones y no podrá entrar a su portal."
        : "¿Reactivar la cuenta de cliente de {$cuenta->name}? Podrá volver a entrar a su portal.";
@endphp
<div class="flex flex-wrap items-center gap-3">
    <span class="rounded-full px-3 py-1 text-xs font-semibold {{ $cuentaActiva ? 'bg-surface-container text-on-surface-variant' : 'border border-error/40 bg-error/10 text-error' }}">
        Cuenta {{ $cuentaActiva ? 'activa' : 'inactiva' }}
    </span>
    <form method="POST" action="{{ route('portal.cuentas-cliente.estado', $cuenta) }}" data-confirmacion="{{ $mensajeConfirmacion }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="estado" value="{{ $cuentaActiva ? 'inactivo' : 'activo' }}">
        <button type="submit" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-full border px-3 text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 disabled:cursor-wait disabled:opacity-70 {{ $cuentaActiva ? 'border-error/40 text-error hover:bg-error/10 focus-visible:outline-error' : 'border-outline-variant text-primary hover:bg-surface-container-low focus-visible:outline-secondary' }}">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">{{ $cuentaActiva ? 'lock' : 'login' }}</span>
            {{ $cuentaActiva ? 'Desactivar cuenta de cliente' : 'Reactivar cuenta de cliente' }}
        </button>
    </form>
</div>
