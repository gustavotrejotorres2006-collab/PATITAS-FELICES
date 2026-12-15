{{--
    Botón de acción de formulario con las variantes visuales del portal.

    - `variante`: `primario` (acción principal), `secundario` (acción
      neutra) o `peligro` (acciones destructivas).
    - `type`: tipo del botón (`submit` por omisión).
    Cualquier otro atributo (clases extra, `name`, `value`, `aria-*`…) se
    combina con `$attributes->merge`.
--}}
@props([
    'variante' => 'primario',
    'type' => 'submit',
])
@php
    $claseFoco = 'focus-visible:outline-2 focus-visible:outline-offset-2';
    $clasesPorVariante = [
        'primario' => 'inline-flex min-h-11 items-center rounded-full bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary '.$claseFoco.' focus-visible:outline-secondary',
        'secundario' => 'inline-flex min-h-11 items-center rounded-full px-4 font-semibold text-primary hover:bg-surface-container-low '.$claseFoco.' focus-visible:outline-secondary',
        'peligro' => 'inline-flex min-h-11 items-center gap-2 rounded-full border border-error/40 px-4 font-semibold text-error hover:bg-error/10 '.$claseFoco.' focus-visible:outline-error',
    ];
@endphp
<button {{ $attributes->merge(['type' => $type, 'class' => $clasesPorVariante[$variante] ?? $clasesPorVariante['primario']]) }}>{{ $slot }}</button>
