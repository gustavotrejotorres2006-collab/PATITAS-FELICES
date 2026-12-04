{{--
    Aviso de operación correcta (`role="status"`).

    - `mensaje`: texto a mostrar; por defecto el flash `session('success')`.
      No se renderiza nada si está vacío.
    - `variante`: reproduce los estilos que ya usaban las vistas:
        · `compacta` (catálogos y administración),
        · `destacada` (tableros clínicos),
        · `suave` (fichas de propietario y mascota).
    Las clases adicionales (por ejemplo, un margen) se añaden con `class`.
--}}
@props([
    'mensaje' => session('success'),
    'variante' => 'compacta',
])
@php
    $clasesPorVariante = [
        'compacta' => 'rounded-lg border border-secondary/30 bg-secondary-container/30 px-4 py-3 text-sm font-semibold text-primary',
        'destacada' => 'rounded-xl border border-secondary/30 bg-secondary-container/40 px-4 py-3 text-sm font-semibold text-on-secondary-container',
        'suave' => 'rounded-xl border border-secondary/30 bg-secondary-container/40 px-4 py-3 font-medium text-on-secondary-container',
    ];
@endphp
@if (filled($mensaje))
    <p role="status" {{ $attributes->class($clasesPorVariante[$variante] ?? $clasesPorVariante['compacta']) }}>{{ $mensaje }}</p>
@endif
