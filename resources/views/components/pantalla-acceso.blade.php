{{--
    Pantalla de acceso (login, registro, recuperación y verificación de cuenta).

    Una tarjeta Bento ancha en dos columnas desde `lg`: a la izquierda el panel de
    marca sobre el banner oscuro (solo en escritorio; en móvil la cabecera ya
    muestra la marca), a la derecha el formulario.

    Movimiento (estilos en resources/css/app.css, sección «Pantallas de acceso»):
    - Primera llegada: la tarjeta sube, el panel de marca se descubre de izquierda a
      derecha, los beneficios entran escalonados y el formulario aparece por bloques
      (`html[data-acceso="entrada"]`).
    - Entre pantallas de acceso (login ⇄ registro, o al volver con errores): View
      Transition entre documentos; la tarjeta cambia de tamaño, el panel se queda
      quieto y el formulario se cruza con un fundido. Sin repetir la entrada.
    - Con prefers-reduced-motion no hay ni entrada ni transición.

    Props:
    - titulo: el <h1> de la pantalla.
    - descripcion: texto breve bajo el título (opcional).
    - lema: frase grande del panel de marca.
    Slots: el contenido (opciones y formulario) y `pie` (enlace a la pantalla
    hermana, por ejemplo «¿No tienes cuenta? Crea una»).
--}}
@props([
    'titulo',
    'descripcion' => null,
    'lema' => 'Las citas, las vacunas y la tienda de tu mascota, en un solo lugar.',
])

@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
    $beneficios = [
        ['icon' => 'calendar_month', 'texto' => 'Agenda citas y consulta sus horarios.'],
        ['icon' => 'vaccines', 'texto' => 'Revisa las vacunas y desparasitaciones de tus mascotas.'],
        ['icon' => 'storefront', 'texto' => 'Compra en la tienda y recoge en recepción.'],
    ];
@endphp

@once
    @push('head')
        <style nonce="{{ Vite::cspNonce() }}">
            @media (prefers-reduced-motion: no-preference) {
                @view-transition { navigation: auto; }
            }
        </style>
        <script nonce="{{ Vite::cspNonce() }}">
            (function () {
                var raiz = document.documentElement;

                if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    return;
                }

                // Si se viene de otra pantalla de acceso hace un momento, la View Transition
                // ya da continuidad: no se repite la entrada.
                try {
                    var previo = Number(sessionStorage.getItem('acceso-previo'));

                    sessionStorage.removeItem('acceso-previo');
                    raiz.dataset.acceso = previo && Date.now() - previo < 5000 ? 'continuo' : 'entrada';

                    window.addEventListener('pagehide', function () {
                        sessionStorage.setItem('acceso-previo', String(Date.now()));
                    });

                    // Solo hay transición hacia otra pantalla de acceso (la URL final, ya con
                    // redirecciones): hacia el portal o /mi-cuenta se omite, porque esas
                    // páginas no la activan y el navegador la abortaría con un error.
                    window.addEventListener('pageswap', function (evento) {
                        var destino = evento.activation && evento.activation.entry && evento.activation.entry.url;

                        if (evento.viewTransition && (!destino || !/^\/(login|registro|recuperar|restablecer|verificar|forgot-password|reset-password|verify-email)(\/|$)/.test(new URL(destino).pathname))) {
                            evento.viewTransition.skipTransition();
                        }
                    });
                } catch (error) {
                    raiz.dataset.acceso = 'entrada';
                }
            })();
        </script>
    @endpush
@endonce

<section class="px-4 pt-6 pb-10 sm:px-6 sm:py-10 lg:px-8 lg:py-14">
    <div data-acceso-tarjeta class="tarjeta-bento mx-auto grid w-full max-w-md overflow-hidden lg:max-w-5xl lg:grid-cols-[minmax(0,0.95fr)_minmax(0,1.05fr)]">
        <div data-acceso-panel class="relative isolate hidden flex-col justify-between gap-8 overflow-hidden bg-banner px-10 py-10 text-white lg:flex">
            <div class="pointer-events-none absolute -right-20 -top-24 -z-10 size-72 rounded-full bg-esmeralda/20 blur-3xl" aria-hidden="true"></div>
            <div class="pointer-events-none absolute -bottom-28 -left-16 -z-10 size-80 rounded-full bg-primary/25 blur-3xl" aria-hidden="true"></div>

            <a href="{{ route('home') }}" class="flex w-fit items-center gap-3 rounded-2xl focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-white">
                <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-white/10 ring-1 ring-white/15">
                    <span class="material-symbols-outlined text-2xl" aria-hidden="true">pets</span>
                </span>
                <span class="leading-tight">
                    <span class="block text-base font-bold tracking-tight">{{ $nombreClinica }}</span>
                    <span class="block text-xs font-medium text-white/65">Cuidado veterinario</span>
                </span>
            </a>

            <div class="flex flex-col gap-8">
                <p class="max-w-sm text-balance text-3xl leading-tight font-bold tracking-tight">{{ $lema }}</p>
                <ul class="flex flex-col gap-3">
                    @foreach ($beneficios as $beneficio)
                        <li data-acceso-beneficio class="flex items-center gap-3 rounded-2xl bg-white/[0.06] px-4 py-3 ring-1 ring-white/10">
                            <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-esmeralda/15 text-esmeralda">
                                <span class="material-symbols-outlined text-xl" aria-hidden="true">{{ $beneficio['icon'] }}</span>
                            </span>
                            <span class="text-sm leading-6 text-white/85">{{ $beneficio['texto'] }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>

            <p class="text-xs text-white/55">El personal de la clínica entra con la cuenta que le asignó la administración.</p>
        </div>

        <div data-acceso-formulario class="flex flex-col gap-6 px-6 py-7 sm:px-8 sm:py-9 lg:px-12 lg:py-12">
            <header class="flex flex-col gap-2">
                <h1 class="text-balance text-3xl font-bold tracking-tight text-primary">{{ $titulo }}</h1>
                @if (filled($descripcion))
                    <p class="leading-7 text-on-surface-variant">{{ $descripcion }}</p>
                @endif
            </header>

            {{ $slot }}

            @isset($pie)
                <p class="border-t border-outline-variant/40 pt-6 text-center text-sm text-on-surface-variant">{{ $pie }}</p>
            @endisset
        </div>
    </div>
</section>
