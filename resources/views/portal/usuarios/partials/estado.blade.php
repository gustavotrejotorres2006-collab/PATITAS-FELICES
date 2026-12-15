{{--
    Botón para activar o desactivar una cuenta del personal, con confirmación
    previa (`data-confirmacion`, véase `portal/partials/confirmacion`).
    Recibe `$usuario` con `profesional` cargado. No se muestra en la cuenta propia.

    Desactivar la cuenta de un profesional activo no lo quita de la agenda:
    el mensaje de confirmación lo advierte.
--}}
@unless ($usuario->is(auth()->user()))
    @php
        $desactivar = $usuario->estado === 'activo';
        $avisoProfesional = $desactivar && $usuario->profesional?->estado === 'activo'
            ? ' Su profesional vinculado seguirá activo en la agenda: desactívalo desde su ficha si ya no atiende.'
            : '';
        $mensaje = $desactivar
            ? "¿Desactivar la cuenta de {$usuario->name}? Se cerrarán sus sesiones y no podrá iniciar sesión.{$avisoProfesional}"
            : "¿Activar la cuenta de {$usuario->name}? Podrá volver a iniciar sesión.";
    @endphp
    <form method="POST" action="{{ route('portal.usuarios.estado', $usuario) }}" data-confirmacion="{{ $mensaje }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="estado" value="{{ $desactivar ? 'inactivo' : 'activo' }}">
        <button type="submit" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-full border px-3 text-sm font-semibold {{ $desactivar ? 'border-error/40 text-error hover:bg-error/10' : 'border-outline-variant text-primary hover:bg-surface-container-low' }}">
            <span class="material-symbols-outlined text-lg" aria-hidden="true">{{ $desactivar ? 'lock' : 'login' }}</span>
            {{ $desactivar ? 'Desactivar' : 'Activar' }}
        </button>
    </form>
@endunless
