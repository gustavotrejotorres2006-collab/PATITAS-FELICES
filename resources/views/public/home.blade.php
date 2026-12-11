@extends('layouts.public')

@section('title', 'Cuidado veterinario con cariño')
@section('meta-description', 'Conoce '.(config('clinica.nombre') ?: 'Patitas Felices').': atención veterinaria cercana para el bienestar de tus mascotas.')

@php
    $destinoAgendar = app(\App\Services\ConfiguracionClinicaService::class)->destinoParaAgendar();
@endphp

@push('head')
    {{--
        Marca `html.animaciones` antes de pintar, salvo con movimiento reducido, para
        que los estados iniciales no parpadeen. Si el módulo no se ejecuta en 2.5 s
        se retira la clase y el contenido queda visible.
    --}}
    <script nonce="{{ Vite::cspNonce() }}">
        (function () {
            if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                return;
            }
            var raiz = document.documentElement;
            raiz.classList.add('animaciones');
            window.setTimeout(function () {
                if (!window.__animacionesListas) {
                    raiz.classList.remove('animaciones');
                }
            }, 2500);
        })();
    </script>
    @vite('resources/js/sitio-publico.js')
@endpush

@section('public-navigation')
    <a href="#servicios" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Servicios</a>
    <a href="#equipo" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Nuestro cuidado</a>
    <a href="#contacto" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Contacto</a>
    <a href="{{ route('login') }}" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Portal del personal</a>
@endsection

@section('mobile-navigation')
    <a href="#servicios" class="inline-flex min-h-11 items-center justify-center rounded-full bg-surface-container px-2 py-2 text-center text-[0.8125rem] font-semibold text-primary sm:px-4 sm:text-sm">Servicios</a>
    <a href="#equipo" class="inline-flex min-h-11 items-center justify-center rounded-full bg-surface-container px-2 py-2 text-center text-[0.8125rem] font-semibold text-primary sm:px-4 sm:text-sm">Nuestro cuidado</a>
    <a href="#contacto" class="inline-flex min-h-11 items-center justify-center rounded-full bg-surface-container px-2 py-2 text-center text-[0.8125rem] font-semibold text-primary sm:px-4 sm:text-sm">Contacto</a>
    <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-full bg-surface-container px-2 py-2 text-center text-[0.8125rem] font-semibold text-primary sm:px-4 sm:text-sm">Portal del personal</a>
@endsection

@section('header-actions')
    {{-- En móvil se acorta la etiqueta para que la cabecera no desborde. --}}
    <a href="{{ $destinoAgendar['url'] }}" @if ($destinoAgendar['externo']) target="_blank" rel="noopener noreferrer" @endif class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-lg bg-primary-container px-3 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:px-4">
        <span class="sm:hidden">Agendar</span>
        <span class="hidden sm:inline">Agenda una consulta</span>
        <span class="material-symbols-outlined hidden text-lg sm:inline" aria-hidden="true">arrow_forward</span>
        @if ($destinoAgendar['externo'])<span class="sr-only"> (se abre en una pestaña nueva)</span>@endif
    </a>
@endsection

@section('content')
    <section class="overflow-hidden px-4 py-12 sm:px-6 sm:py-16 lg:px-8 lg:py-24">
        <div class="mx-auto grid max-w-7xl items-center gap-10 lg:grid-cols-[minmax(0,1.2fr)_minmax(20rem,0.8fr)] lg:gap-16">
            <div class="flex flex-col items-start gap-6">
                <span data-animar="apoyo" class="inline-flex items-center gap-2 rounded-full bg-secondary-container/60 px-4 py-2 text-sm font-semibold text-on-secondary-container">
                    <span class="material-symbols-outlined text-lg" aria-hidden="true">favorite</span>
                    Cuidado cercano en cada etapa
                </span>
                <h1 data-animar="titular" class="max-w-3xl text-balance text-4xl font-bold leading-tight tracking-tight text-primary sm:text-5xl lg:text-6xl">
                    Su bienestar también es parte de tu familia.
                </h1>
                <p data-animar="apoyo" class="max-w-2xl text-lg leading-8 text-on-surface-variant">
                    Un espacio pensado para cuidar la salud de tus mascotas con atención profesional, amable y clara.
                </p>
                <div data-animar="apoyo" class="flex flex-wrap gap-3">
                    <a data-magnetico href="{{ $destinoAgendar['url'] }}" @if ($destinoAgendar['externo']) target="_blank" rel="noopener noreferrer" @endif class="inline-flex min-h-12 items-center justify-center gap-2 rounded-lg bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <span data-magnetico-contenido class="inline-flex items-center gap-2">
                            Solicitar una cita
                            <span class="material-symbols-outlined" aria-hidden="true">calendar_month</span>
                        </span>
                        @if ($destinoAgendar['externo'])<span class="sr-only"> (se abre en una pestaña nueva)</span>@endif
                    </a>
                    <a href="#servicios" class="inline-flex min-h-12 items-center justify-center rounded-lg border border-outline-variant bg-surface-container-lowest px-5 py-3 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Conocer los servicios
                    </a>
                </div>
            </div>

            <div class="relative" data-inclinar>
                <div class="absolute -right-8 -top-8 size-40 rounded-full bg-secondary-container/60 blur-2xl" aria-hidden="true"></div>
                {{--
                    Foto: «una persona que sostiene a un perro», de Anya Prygunova en Unsplash
                    (https://unsplash.com/es/fotos/una-persona-que-sostiene-a-un-perro-u2H8mUzoF2Q),
                    Licencia Unsplash. Versiones WebP 4:5 de 800 y 1400 px en public/images/hero.
                --}}
                <div data-animar="tarjeta-hero" data-inclinar-superficie class="relative aspect-[4/5] overflow-hidden rounded-[2rem] bg-surface-container shadow-[0_20px_32px_-8px_rgba(44,58,140,0.18)] sm:aspect-[4/3] lg:aspect-[4/5]">
                    <img
                        data-animar="foto"
                        src="{{ asset('images/hero/perro-consulta-800.webp') }}"
                        srcset="{{ asset('images/hero/perro-consulta-800.webp') }} 800w, {{ asset('images/hero/perro-consulta-1400.webp') }} 1400w"
                        sizes="(min-width: 1024px) 40vw, 100vw"
                        width="800"
                        height="1000"
                        alt="Chihuahua de pie sobre la mesa de consulta mientras una veterinaria lo sostiene con suavidad"
                        fetchpriority="high"
                        decoding="async"
                        class="absolute inset-0 size-full object-cover object-[50%_35%]"
                    >
                    {{-- Rastro de huellas sobre la pared clara de la foto (decorativo). --}}
                    <div class="pointer-events-none absolute inset-0" aria-hidden="true">
                        @foreach ([
                            ['left' => '5%', 'top' => '30%', 'giro' => '58deg'],
                            ['left' => '12%', 'top' => '20%', 'giro' => '48deg'],
                            ['left' => '19%', 'top' => '27%', 'giro' => '58deg'],
                            ['left' => '26%', 'top' => '16%', 'giro' => '48deg'],
                            ['left' => '33%', 'top' => '22%', 'giro' => '58deg'],
                            ['left' => '40%', 'top' => '11%', 'giro' => '48deg'],
                        ] as $huella)
                            <span class="absolute" style="left: {{ $huella['left'] }}; top: {{ $huella['top'] }}; rotate: {{ $huella['giro'] }};">
                                <span data-animar="huella" class="huella material-symbols-outlined block text-2xl text-primary sm:text-3xl">pets</span>
                            </span>
                        @endforeach
                    </div>
                    <div data-animar="insignia" class="absolute inset-x-4 bottom-4 flex items-center gap-4 rounded-2xl bg-surface-container-lowest p-4 shadow-[0_12px_24px_-8px_rgba(17,24,64,0.25)] sm:inset-x-auto sm:left-5 sm:max-w-xs">
                        <span class="grid size-12 shrink-0 place-items-center rounded-full bg-primary-container text-on-primary">
                            <span class="material-symbols-outlined text-2xl" aria-hidden="true">pets</span>
                        </span>
                        <div class="flex flex-col gap-0.5">
                            <p class="font-bold leading-snug text-primary">Un cuidado que se siente en casa</p>
                            <p class="text-sm leading-6 text-on-surface-variant">Acompañamos a cada mascota y a quienes la quieren.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="servicios" class="bg-surface-container-low px-4 py-14 sm:px-6 sm:py-16 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div data-animar="seccion" class="mb-8 flex flex-col gap-3">
                <p class="text-sm font-bold uppercase tracking-widest text-secondary">Nuestros servicios</p>
                <h2 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Atención para una vida más saludable</h2>
                <p class="max-w-2xl leading-7 text-on-surface-variant">Acompañamos la salud de tu mascota en cada etapa, desde la prevención hasta la atención de sus necesidades.</p>
            </div>

            <div data-animar="lista" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['icon' => 'stethoscope', 'title' => 'Consulta veterinaria', 'description' => 'Valoración y orientación para acompañar la salud de tu mascota.'],
                    ['icon' => 'vaccines', 'title' => 'Prevención y vacunas', 'description' => 'Seguimiento preventivo adaptado a cada etapa de vida.'],
                    ['icon' => 'health_metrics', 'title' => 'Bienestar integral', 'description' => 'Atención cercana y recomendaciones para su cuidado diario.'],
                ] as $service)
                    <article class="group flex flex-col gap-space-md rounded-card border border-outline-variant/50 bg-surface-container-lowest p-space-lg shadow-sm">
                        <span class="grid size-12 place-items-center rounded-xl bg-surface-container text-primary transition-transform duration-300 ease-[cubic-bezier(0.16,1,0.3,1)] group-hover:-translate-y-0.5 group-hover:-rotate-6 motion-reduce:transition-none">
                            <span class="material-symbols-outlined text-2xl" aria-hidden="true">{{ $service['icon'] }}</span>
                        </span>
                        <h3 class="text-lg font-bold text-primary">{{ $service['title'] }}</h3>
                        <p class="leading-7 text-on-surface-variant">{{ $service['description'] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section id="equipo" class="px-4 py-14 sm:px-6 sm:py-16 lg:px-8">
        <div data-animar="banda" class="mx-auto flex max-w-7xl flex-col gap-5 rounded-3xl bg-primary-container px-6 py-10 text-on-primary sm:px-10 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex max-w-2xl flex-col gap-3">
                <p class="text-sm font-bold uppercase tracking-widest text-on-primary-container">Nuestro compromiso</p>
                <h2 class="text-3xl font-bold tracking-tight">Atención profesional, trato amable.</h2>
                <p class="leading-7 text-on-primary/80">Nuestro equipo veterinario atiende a cada paciente con dedicación y explica con claridad cada paso de su cuidado.</p>
            </div>
            <a href="#contacto" class="inline-flex min-h-12 shrink-0 items-center justify-center gap-2 self-start rounded-lg bg-surface-container-lowest px-5 py-3 font-semibold text-primary transition-colors hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-on-primary lg:self-auto">
                Contáctanos
                <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
            </a>
        </div>
    </section>
@endsection
