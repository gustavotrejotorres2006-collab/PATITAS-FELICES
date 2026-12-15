{{--
    Botón para activar o desactivar un producto o un proveedor, con
    confirmación previa (`data-confirmacion`, véase `portal/partials/confirmacion`).

    - `accion`: URL de la ruta PATCH de cambio de estado.
    - `activo`: si el registro está activo (el botón lo desactiva).
    - `mensajeDesactivar` / `mensajeActivar`: preguntas de confirmación.
--}}
<form method="POST" action="{{ $accion }}" data-confirmacion="{{ $activo ? $mensajeDesactivar : $mensajeActivar }}">
    @csrf
    @method('PATCH')
    <input type="hidden" name="estado" value="{{ $activo ? 'inactivo' : 'activo' }}">
    <button type="submit" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-full border px-3 text-sm font-semibold {{ $activo ? 'border-error/40 text-error hover:bg-error/10' : 'border-outline-variant text-primary hover:bg-surface-container-low' }}">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">{{ $activo ? 'lock' : 'event_available' }}</span>
        {{ $activo ? 'Desactivar' : 'Activar' }}
    </button>
</form>
