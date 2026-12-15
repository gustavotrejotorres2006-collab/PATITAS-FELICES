{{--
    Código o folio largo (p. ej. «VTA-01M9XC121YXN5YS1752WBPGQP0»).

    Los ULID comparten el inicio (es la fecha) y se distinguen por el final, así
    que cuando no cabe se recorta por el centro: «VTA-01M9XC1…WBPGQP0». El texto
    del DOM es el código completo (dos tramos), por lo que al copiarlo o con un
    lector de pantalla se obtiene entero; `title` lo muestra al pasar el puntero.
    Nunca supera el ancho de su contenedor.

    Props:
    - valor: el código.
    - chip: con fondo de chip (fichas y tarjetas); sin él, texto en línea (tablas, datos).
--}}
@props(['valor', 'chip' => false])

@php
    $valor = (string) $valor;
    $final = mb_strlen($valor) > 14 ? mb_substr($valor, -7) : '';
    $inicio = $final === '' ? $valor : mb_substr($valor, 0, -7);
@endphp

<span title="{{ $valor }}" {{ $attributes->class([
    'inline-flex min-w-0 max-w-full align-bottom tabular-nums',
    'rounded-full bg-surface-container px-3 py-1 text-xs font-semibold text-on-surface-variant' => $chip,
]) }}><span class="min-w-0 truncate">{{ $inicio }}</span>@if ($final !== '')<span class="shrink-0">{{ $final }}</span>@endif</span>
