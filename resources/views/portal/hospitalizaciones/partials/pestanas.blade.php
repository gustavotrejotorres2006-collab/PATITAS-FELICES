{{--
    Pestañas del tablero hospitalario como enlaces GET (`?pestana=`), sin
    JavaScript. Recibe `$pestanas` (clave => [etiqueta completa, etiqueta corta])
    y `$pestanaActiva`. En móvil las tres pestañas se reparten el ancho según su contenido y usan
    la etiqueta corta, para que quepan completas sin desplazamiento.
--}}
@php
    $totalesPorPestana = [
        'cirugias' => $cirugias->count(),
        'hospitalizacion' => $hospitalizaciones->count(),
    ];
@endphp
<nav aria-label="Secciones del tablero hospitalario" class="mb-6">
    <ul class="flex gap-1 rounded-lg border border-outline-variant bg-surface p-1 sm:inline-flex sm:items-center">
        @foreach ($pestanas as $clavePestana => [$etiquetaPestana, $etiquetaCortaPestana])
            @php($esActiva = $pestanaActiva === $clavePestana)
            <li class="min-w-0 flex-auto sm:flex-none">
                <a href="{{ route('portal.hospitalizaciones.index', ['pestana' => $clavePestana]) }}"
                    @if ($esActiva) aria-current="page" @endif
                    @class([
                        'flex min-h-11 w-full items-center justify-center gap-1.5 rounded-full px-2 text-center text-sm font-semibold transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:gap-2 sm:px-4',
                        'bg-primary-container text-on-primary' => $esActiva,
                        'text-primary hover:bg-surface-container-low' => ! $esActiva,
                    ])>
                    <span class="truncate sm:hidden">{{ $etiquetaCortaPestana }}</span>
                    <span class="hidden sm:inline">{{ $etiquetaPestana }}</span>
                    @isset($totalesPorPestana[$clavePestana])
                        <span @class([
                            'shrink-0 rounded-full px-1.5 py-0.5 text-xs font-bold sm:px-2',
                            'bg-on-primary/20 text-on-primary' => $esActiva,
                            'bg-surface-container text-on-surface-variant' => ! $esActiva,
                        ])>{{ $totalesPorPestana[$clavePestana] }}</span>
                    @endisset
                </a>
            </li>
        @endforeach
    </ul>
</nav>
