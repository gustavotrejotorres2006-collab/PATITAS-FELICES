@extends('layouts.public')

@section('title', 'Cuidado veterinario con cariño')
@section('meta-description', 'Patitas Felices: clínica veterinaria con atención prioritaria por nivel clínico, cirugía, revisión general, limpieza dental, corte y baño.')

@section('public-navigation')
    <a href="#servicios" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Servicios</a>
    <a href="#contactos" class="rounded-md text-sm font-semibold text-on-surface-variant transition-colors hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-secondary">Contactos</a>
@endsection

@section('mobile-navigation')
    <a href="#servicios" class="shrink-0 rounded-full bg-surface-container px-4 py-2 text-sm font-semibold text-primary">Servicios</a>
    <a href="#contactos" class="shrink-0 rounded-full bg-surface-container px-4 py-2 text-sm font-semibold text-primary">Contactos</a>
    @auth
        <a href="{{ route(auth()->user()->portalHomeRouteName()) }}" class="shrink-0 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary sm:hidden">Mi portal</a>
    @else
        <a href="{{ route('login') }}" class="shrink-0 rounded-full border border-outline-variant bg-surface-container-lowest px-4 py-2 text-sm font-semibold text-primary sm:hidden">Iniciar sesión</a>
        <a href="{{ route('register') }}" class="shrink-0 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary sm:hidden">Registrarse</a>
    @endauth
@endsection

@section('header-actions')
    @auth
        <a href="{{ route(auth()->user()->portalHomeRouteName()) }}" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-primary-container px-4 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span>Mi portal</span>
            <span class="material-symbols-outlined text-lg" aria-hidden="true">arrow_forward</span>
        </a>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-outline-variant bg-surface-container-lowest px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-error-container hover:text-on-error-container focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
                Cerrar sesión
            </button>
        </form>
    @else
        <a href="{{ route('login') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg border border-outline-variant bg-surface-container-lowest px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            Iniciar sesión
        </a>
        <a href="{{ route('register') }}" class="inline-flex min-h-11 items-center justify-center rounded-lg bg-primary-container px-4 py-2.5 text-sm font-semibold text-on-primary transition-colors hover:bg-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            Registrarse
        </a>
    @endauth
@endsection

@section('content')
    {{-- Imagen principal de la clínica veterinaria (sin personas ni animales) --}}
    <section aria-label="Instalaciones de la clínica" class="px-4 pt-6 sm:px-6 sm:pt-8 lg:px-8">
        <div class="mx-auto max-w-7xl overflow-hidden rounded-3xl border border-outline-variant/60 bg-surface-container-lowest shadow-[0_20px_32px_-8px_rgba(44,58,140,0.12)]">
            <img
                src="{{ asset('images/clinica-hero.jpg') }}"
                alt="Interior limpio y moderno de la clínica veterinaria Patitas Felices, área de recepción y consultorio médico sin personas ni animales"
                class="h-56 w-full object-cover object-center sm:h-80 lg:h-[27rem]"
            >
            <div class="flex flex-col gap-2 border-t border-outline-variant/40 bg-surface-container-lowest px-5 py-3.5 text-xs text-on-surface-variant sm:flex-row sm:items-center sm:justify-between sm:px-8 sm:text-sm">
                <p class="inline-flex items-center gap-2 font-semibold text-primary">
                    <span class="material-symbols-outlined text-lg text-secondary" aria-hidden="true">schedule</span>
                    Horario de atención: Lunes a Domingo de 8:00 am a 8:00 pm
                </p>
                <p>Atención organizada según las necesidades y urgencia de tu mascota</p>
            </div>
        </div>
    </section>

    {{-- Nuestra Meta --}}
    <section id="meta" aria-labelledby="titulo-meta" class="px-4 py-10 sm:px-6 sm:py-12 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <h1 id="titulo-meta" class="text-center text-2xl font-bold tracking-tight text-primary sm:text-3xl">
                Nuestra Meta
            </h1>

            <div class="mt-6 rounded-3xl border border-outline-variant/60 bg-surface-container-lowest px-6 py-8 shadow-[0_4px_16px_-2px_rgba(44,58,140,0.05)] sm:px-12 sm:py-10">
                <p class="mx-auto max-w-4xl text-center text-base leading-8 text-on-surface sm:text-lg">
                    Nuestra meta es brindar atención veterinaria de calidad con amor, compromiso y empatía, cuidando la salud y el bienestar de las mascotas mientras acompañamos a sus familias en cada etapa de sus vidas. Porque cada mascota merece vivir sana, feliz y rodeada de cuidado.
                </p>
            </div>
        </div>
    </section>

    {{-- Nuestros Servicios --}}
    <section id="servicios" aria-labelledby="titulo-servicios" class="px-4 py-8 sm:px-6 sm:py-10 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <h2 id="titulo-servicios" class="text-center text-2xl font-bold tracking-tight text-primary sm:text-3xl">
                Nuestros Servicios
            </h2>

            <div class="mt-6 rounded-3xl border border-outline-variant/60 bg-surface-container-low/80 p-5 shadow-[0_4px_16px_-2px_rgba(44,58,140,0.04)] sm:p-8 lg:p-10">
                <div class="mb-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 sm:p-6">
                    <p class="text-xs font-bold uppercase tracking-widest text-secondary">Prioridad en nuestra atención y citas</p>
                    <p class="mt-2 text-sm leading-7 text-on-surface-variant sm:text-base">
                        Para garantizar el bienestar de todas las mascotas, las citas se asignan según el nivel de urgencia de cada caso. Los pacientes con emergencias, cirugías prioritarias o condiciones que ponen en riesgo su vida reciben atención inmediata. Posteriormente, se atienden las consultas médicas, revisiones de seguimiento, vacunaciones, limpiezas dentales y servicios preventivos o de corte y baño en orden de programación.
                    </p>
                </div>

                @php
                    $servicios = [
                        [
                            'icon' => 'emergency',
                            'title' => 'Urgencias Veterinarias',
                            'description' => '¿Tu mascota tuvo un imprevisto? Le damos atención inmediata con el cuidado y la rapidez que necesita ante cualquier emergencia.',
                        ],
                        [
                            'icon' => 'medical_services',
                            'title' => 'Cirugía Segura',
                            'description' => 'Intervenciones realizadas por especialistas dedicados en un espacio preparado para su seguridad, tranquilidad y pronta recuperación.',
                        ],
                        [
                            'icon' => 'stethoscope',
                            'title' => 'Consultas y Revisiones',
                            'description' => 'Chequeos completos para cuidar su salud en cada etapa de vida, con beneficios y descuentos especiales por tus visitas frecuentes.',
                        ],
                        [
                            'icon' => 'dentistry',
                            'title' => 'Limpieza Dental',
                            'description' => 'Cuidado bucal suave y profesional para mantener sus dientes limpios, su aliento fresco y evitar molestias futuras.',
                        ],
                        [
                            'icon' => 'content_cut',
                            'title' => 'Corte y Baño',
                            'description' => 'Baño, cepillado y estética pensados para que tu compañero salga limpio, cómodo y feliz, en un ambiente libre de estrés.',
                        ],
                        [
                            'icon' => 'vaccines',
                            'title' => 'Vacunas y Hospitalización',
                            'description' => 'Mantenemos su protección al día con vacunas seguras y ofrecemos acompañamiento cercano si necesita quedarse bajo observación.',
                        ],
                    ];
                @endphp

                <div class="grid gap-4 sm:grid-cols-2 sm:gap-5 lg:grid-cols-3">
                    @foreach ($servicios as $servicio)
                        <article class="flex flex-col justify-between gap-4 rounded-2xl border border-outline-variant/60 bg-surface-container-lowest p-5 shadow-[0_4px_16px_-2px_rgba(44,58,140,0.04)] transition-shadow hover:shadow-[0_10px_24px_-4px_rgba(44,58,140,0.08)] sm:p-6">
                            <div class="flex flex-col gap-3">
                                <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-surface-container text-primary">
                                    <span class="material-symbols-outlined text-2xl" aria-hidden="true">{{ $servicio['icon'] }}</span>
                                </span>
                                <h3 class="text-lg font-bold text-primary">{{ $servicio['title'] }}</h3>
                                <p class="text-sm leading-6 text-on-surface-variant">{{ $servicio['description'] }}</p>
                            </div>
                        </article>
                    @endforeach
                </div>

                <p class="mt-6 text-center text-xs leading-6 text-on-surface-variant sm:text-sm">
                    ¿Listo para cuidar a tu mejor amigo? Regístrate o contáctanos para dar de alta a tu mascota y agendar su próxima visita.
                </p>
            </div>
        </div>
    </section>

    {{-- Nuestros Clientes (carrusel con flecha para escritorio y móvil) --}}
    <section id="clientes" aria-labelledby="titulo-clientes" class="px-4 py-10 sm:px-6 sm:py-12 lg:px-8">
        <div class="mx-auto max-w-7xl">
            <h2 id="titulo-clientes" class="text-center text-2xl font-bold tracking-tight text-primary sm:text-3xl">
                Nuestros Clientes
            </h2>

            @php
                $resenas = [
                    [
                        'cliente' => 'Ana Pérez',
                        'mascota' => 'Tutora de Luna · Labrador',
                        'texto' => 'Cuando Luna llegó con una urgencia la atendieron de inmediato gracias a su sistema de prioridad. Nos explicaron cada paso con mucha empatía.',
                    ],
                    [
                        'cliente' => 'Carlos Mendoza',
                        'mascota' => 'Tutor de Milo · Gato doméstico',
                        'texto' => 'La cirugía de Milo fue muy ordenada: firmamos la autorización con claridad y estuvieron monitoreando su recuperación en todo momento.',
                    ],
                    [
                        'cliente' => 'Lucía Torres',
                        'mascota' => 'Tutora de Nube · Mestiza',
                        'texto' => 'Ya llevamos cinco revisiones y nos aplicaron el 15% de descuento del programa de lealtad. Siempre puntuales, limpios y muy cariñosos.',
                    ],
                    [
                        'cliente' => 'Diego López',
                        'mascota' => 'Tutor de Rocky · Schnauzer',
                        'texto' => 'La limpieza dental y el corte y baño de Rocky quedaron excelentes. Las instalaciones se sienten tranquilas y el personal es muy amable.',
                    ],
                    [
                        'cliente' => 'Sofía Ramírez',
                        'mascota' => 'Tutora de Toby · Beagle',
                        'texto' => 'Consultar las vacunas aplicadas desde nuestra cuenta nos da mucha tranquilidad. Nunca hemos tenido retrasos en nuestras citas.',
                    ],
                    [
                        'cliente' => 'Héctor Navarro',
                        'mascota' => 'Tutor de Kiara · Golden Retriever',
                        'texto' => 'Excelente atención incluso en domingo por la tarde. Se nota el compromiso médico y el respeto que tienen por cada mascota.',
                    ],
                ];
            @endphp

            <div class="mt-6 rounded-3xl border border-outline-variant/60 bg-surface-container-lowest p-5 shadow-[0_4px_16px_-2px_rgba(44,58,140,0.05)] sm:p-8">
                <div class="flex items-center gap-3 sm:gap-4">
                    <button
                        type="button"
                        id="reviews-prev"
                        aria-label="Ver reseñas anteriores"
                        class="hidden size-11 shrink-0 place-items-center rounded-full border border-outline-variant bg-surface text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary sm:grid"
                    >
                        <span class="material-symbols-outlined" aria-hidden="true">arrow_back</span>
                    </button>

                    <div
                        id="reviews-track"
                        tabindex="0"
                        aria-label="Reseñas de clientes"
                        class="flex flex-1 snap-x snap-mandatory gap-4 overflow-x-auto scroll-smooth pb-2 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                    >
                        @foreach ($resenas as $resena)
                            <article class="flex w-full shrink-0 snap-start flex-col justify-between gap-4 rounded-2xl border border-outline-variant/50 bg-surface-container-low/65 p-5 sm:w-[calc(50%-0.5rem)] lg:w-[calc(33.333%-0.7rem)]">
                                <div class="flex flex-col gap-3">
                                    <div class="flex items-center gap-0.5 text-primary" aria-label="Calificación de 5 de 5 estrellas">
                                        @for ($i = 0; $i < 5; $i++)
                                            <span class="material-symbols-outlined text-lg" aria-hidden="true">star</span>
                                        @endfor
                                    </div>
                                    <p class="text-sm leading-6 text-on-surface">
                                        “{{ $resena['texto'] }}”
                                    </p>
                                </div>

                                <div class="border-t border-outline-variant/40 pt-3">
                                    <p class="text-sm font-bold text-primary">{{ $resena['cliente'] }}</p>
                                    <p class="text-xs text-on-surface-variant">{{ $resena['mascota'] }}</p>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    <button
                        type="button"
                        id="reviews-next"
                        aria-label="Ver más reseñas"
                        class="grid size-11 shrink-0 place-items-center rounded-full border border-outline-variant bg-surface text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
                    >
                        <span class="material-symbols-outlined" aria-hidden="true">arrow_forward</span>
                    </button>
                </div>

                <div class="mt-4 flex items-center justify-center gap-2 sm:hidden">
                    <button
                        type="button"
                        id="reviews-prev-mobile"
                        aria-label="Reseña anterior"
                        class="inline-flex min-h-10 items-center gap-1 rounded-full border border-outline-variant bg-surface px-4 py-1.5 text-xs font-semibold text-primary"
                    >
                        <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_back</span>
                        Anterior
                    </button>
                    <button
                        type="button"
                        id="reviews-next-mobile"
                        aria-label="Siguiente reseña"
                        class="inline-flex min-h-10 items-center gap-1 rounded-full border border-outline-variant bg-surface px-4 py-1.5 text-xs font-semibold text-primary"
                    >
                        Siguiente
                        <span class="material-symbols-outlined text-base" aria-hidden="true">arrow_forward</span>
                    </button>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const track = document.getElementById('reviews-track');
            if (!track) {
                return;
            }

            const scrollStep = () => {
                const firstCard = track.querySelector('article');
                return firstCard ? firstCard.getBoundingClientRect().width + 16 : 320;
            };

            const move = (direction) => {
                const maxScroll = track.scrollWidth - track.clientWidth;
                if (direction > 0 && track.scrollLeft >= maxScroll - 8) {
                    track.scrollTo({ left: 0, behavior: 'smooth' });
                    return;
                }
                if (direction < 0 && track.scrollLeft <= 8) {
                    track.scrollTo({ left: maxScroll, behavior: 'smooth' });
                    return;
                }
                track.scrollBy({ left: direction * scrollStep(), behavior: 'smooth' });
            };

            document.getElementById('reviews-next')?.addEventListener('click', () => move(1));
            document.getElementById('reviews-prev')?.addEventListener('click', () => move(-1));
            document.getElementById('reviews-next-mobile')?.addEventListener('click', () => move(1));
            document.getElementById('reviews-prev-mobile')?.addEventListener('click', () => move(-1));
        });
    </script>
@endpush
