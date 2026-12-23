@extends('layouts.public')

@section('title', 'Cuidado veterinario con cariño')
@section('meta-description', 'Conoce '.(config('clinica.nombre') ?: 'Patitas Felices').': atención veterinaria cercana para el bienestar de tus mascotas.')

@php
    $destinoAgendar = app(\App\Services\ConfiguracionClinicaService::class)->destinoParaAgendar(auth()->user());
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

@section('header-actions')
    {{-- En móvil se acorta la etiqueta para que la cabecera no desborde. --}}
    <a href="{{ $destinoAgendar['url'] }}" @if ($destinoAgendar['externo']) target="_blank" rel="noopener noreferrer" @endif class="inline-flex min-h-11 shrink-0 items-center justify-center gap-2 rounded-full bg-primary-container px-3 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:px-4">
        <span class="sm:hidden">Agendar</span>
        <span class="hidden sm:inline">Agenda una consulta</span>
        <span class="hidden sm:inline-flex" aria-hidden="true"><span class="material-symbols-outlined text-lg">arrow_forward</span></span>
        @if ($destinoAgendar['externo'])<span class="sr-only"> (se abre en una pestaña nueva)</span>@endif
    </a>
@endsection

@section('content')
    <section class="overflow-hidden px-4 py-12 sm:px-6 sm:py-16 lg:px-8 lg:py-24">
        <div class="mx-auto grid max-w-7xl items-center gap-10 lg:grid-cols-[minmax(0,1.2fr)_minmax(20rem,0.8fr)] lg:gap-16">
            <div class="flex flex-col items-start gap-6">
                <h1 data-animar="titular" class="max-w-3xl text-balance text-4xl font-extrabold leading-tight tracking-tight text-primary sm:text-5xl lg:text-6xl">
                    Aquí tu mascota tiene nombre, no número de turno.
                </h1>
                <p data-animar="apoyo" class="max-w-2xl text-lg leading-8 text-on-surface-variant">
                    Agenda su consulta y ten su historial a la mano. Canela y Frijol te acompañan por todo el sitio.
                </p>
                <div data-animar="apoyo" class="flex flex-wrap gap-3">
                    <a data-magnetico href="{{ $destinoAgendar['url'] }}" @if ($destinoAgendar['externo']) target="_blank" rel="noopener noreferrer" @endif class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary shadow-sm transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        <span data-magnetico-contenido class="inline-flex items-center gap-2">
                            Apartar su cita
                            <x-marca.icono nombre="cita" class="size-6" />
                        </span>
                        @if ($destinoAgendar['externo'])<span class="sr-only"> (se abre en una pestaña nueva)</span>@endif
                    </a>
                    <a href="#servicios" class="inline-flex min-h-12 items-center justify-center rounded-full border border-outline-variant bg-surface-container-lowest px-5 py-3 font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                        Ver en qué ayudamos
                    </a>
                </div>
            </div>

            <div class="relative" data-inclinar>
                <div data-animar="tarjeta-hero" data-inclinar-superficie class="relative aspect-[4/5] overflow-hidden rounded-[2rem] sm:aspect-[4/3] lg:aspect-[4/5]">
                    <x-marca.mascotas class="absolute inset-0 size-full" preserveAspectRatio="xMidYMax meet" />
                    <div data-animar="insignia" class="absolute inset-x-4 bottom-4 rounded-2xl bg-surface-container-lowest px-4 py-3 sm:inset-x-auto sm:left-4 sm:max-w-64">
                        <p class="font-bold leading-snug text-primary">Canela y Frijol</p>
                        <p class="text-sm leading-6 text-on-surface-variant">Ella olfatea todo. Él finge que no le importa.</p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section id="servicios" class="bg-surface-container-low px-4 py-14 sm:px-6 sm:py-16 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <div data-animar="seccion" class="mb-8 flex flex-col gap-3">
                <h2 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">¿Qué necesita hoy tu compañero?</h2>
                <p class="max-w-2xl leading-7 text-on-surface-variant">Desde el primer refuerzo hasta ese día en que no quiso comer y no sabes por qué.</p>
            </div>

            <div data-animar="lista" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ([
                    ['dibujo' => 'consulta', 'title' => 'Algo no anda bien', 'description' => 'Consulta veterinaria: revisamos, escuchamos lo que has notado y te explicamos qué sigue.'],
                    ['dibujo' => 'vacuna', 'title' => 'Le toca vacuna', 'description' => 'Vacunas y desparasitación al día, según su especie y su edad.'],
                    ['dibujo' => 'bienestar', 'title' => 'Quiero que siga bien', 'description' => 'Cuidados diarios: alimentación, higiene y señales que conviene vigilar.'],
                ] as $service)
                    <article class="tarjeta-bento group flex flex-col gap-space-md p-space-lg">
                        <span class="grid size-14 place-items-center rounded-2xl bg-surface-container text-primary transition-transform duration-300 ease-[cubic-bezier(0.16,1,0.3,1)] group-hover:-translate-y-0.5 group-hover:-rotate-6 motion-reduce:transition-none">
                            <x-marca.icono :nombre="$service['dibujo']" class="size-9" />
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
                <h2 class="text-3xl font-bold tracking-tight">Tú lo conoces mejor que nadie.</h2>
                <p class="leading-7 text-on-primary/80">Cuéntanos qué has notado. Te explicamos cada paso de su cuidado con palabras claras, sin tecnicismos.</p>
            </div>
            <a href="#contacto" class="inline-flex min-h-12 shrink-0 items-center justify-center gap-2 self-start rounded-full bg-surface-container-lowest px-5 py-3 font-semibold text-primary transition-colors hover:bg-surface-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-on-primary lg:self-auto">
                Contáctanos
                <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
            </a>
        </div>
    </section>
@endsection
