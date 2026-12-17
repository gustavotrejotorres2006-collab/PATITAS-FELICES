{{--
    Plantilla común de las páginas legales del sitio público.

    Recibe `titulo`, `actualizado` (fecha legible) y el contenido en el slot por
    defecto. Los estilos de títulos, párrafos y listas se aplican desde el
    contenedor para que las vistas solo tengan marcado semántico.
--}}
@props(['titulo', 'actualizado'])

<section class="px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
    <article class="mx-auto flex max-w-3xl flex-col gap-6 text-base leading-7 text-on-surface-variant [&_a]:font-semibold [&_a]:text-primary [&_a]:underline [&_a]:underline-offset-4 [&_h2]:mt-4 [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-primary [&_li]:ml-5 [&_li]:list-disc [&_strong]:text-on-surface [&_ul]:flex [&_ul]:flex-col [&_ul]:gap-1.5">
        <header class="flex flex-col gap-2 border-b border-outline-variant/50 pb-6">
            <h1 class="text-balance text-3xl font-bold tracking-tight text-primary sm:text-4xl">{{ $titulo }}</h1>
            <p class="text-sm">Última actualización: {{ $actualizado }}</p>
        </header>

        {{ $slot }}
    </article>
</section>
