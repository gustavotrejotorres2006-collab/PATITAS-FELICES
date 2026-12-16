@extends('layouts.portal')

@section('title', 'Categorías de servicio')
@section('page-heading', 'Categorías de servicio')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Categorías</span>
    </nav>
@endsection

@section('portal-header-actions')
    <a href="{{ route('portal.categorias-servicio.create') }}" class="inline-flex min-h-10 items-center gap-2 rounded-full bg-primary-container px-4 py-2 text-sm font-semibold text-on-primary hover:bg-primary">
        <span class="material-symbols-outlined text-lg" aria-hidden="true">add</span>
        Nueva categoría
    </a>
@endsection

@section('content')
    <section class="flex flex-col gap-5">
        <x-alerta-exito />
        <div>
            <h2 class="text-2xl font-bold text-primary">Categorías de servicio</h2>
            <p class="mt-1 text-on-surface-variant">Las categorías cuyo nombre contiene «cirugía» son quirúrgicas: sus servicios se programan en quirófano, no en la agenda.</p>
        </div>
        <form method="GET" action="{{ route('portal.categorias-servicio.index') }}" role="search" class="flex flex-col gap-3 sm:flex-row">
            <label for="buscar-categoria" class="sr-only">Buscar categorías</label>
            <input id="buscar-categoria" name="buscar" type="search" value="{{ $search }}" maxlength="100" placeholder="Nombre de categoría" class="campo min-h-12 flex-1 bg-surface-container-lowest px-4 py-3">
            <button type="submit" class="inline-flex min-h-12 items-center justify-center gap-2 rounded-full bg-primary-container px-5 py-3 font-semibold text-on-primary hover:bg-primary">
                <span class="material-symbols-outlined" aria-hidden="true">search</span>
                Buscar
            </button>
            @if ($search !== '')
                <a href="{{ route('portal.categorias-servicio.index') }}" class="inline-flex min-h-12 items-center justify-center rounded-full border border-outline-variant px-4 py-3 font-semibold text-primary">Limpiar</a>
            @endif
        </form>

        @isset($chips)
            <x-buscador :accion="route('portal.categorias-servicio.index')" id="categorias-servicio" etiqueta="Buscar" placeholder="Nombre de la categoría" :chips="$chips" :url-limpiar="$urlLimpiar ?? null" :ordenes="$ordenes ?? []" :orden="$orden ?? null" />
        @endisset

        <div class="tarjeta-bento overflow-hidden">
            @forelse ($categorias as $categoria)
                <article class="flex flex-col gap-3 border-b border-outline-variant/40 px-5 py-4 last:border-b-0 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex flex-col gap-1">
                        <h3 class="font-bold text-primary">{{ $categoria->nombre }}</h3>
                        <span class="text-xs text-on-surface-variant">{{ $categoria->servicios_count }} servicios · {{ $categoria->activo ? 'Activa' : 'Inactiva' }}{{ $categoria->esQuirurgica() ? ' · Quirúrgica' : '' }}</span>
                    </div>
                    <a href="{{ route('portal.categorias-servicio.edit', $categoria) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                        <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
                        Editar
                    </a>
                </article>
            @empty
                <div class="grid min-h-44 place-items-center px-6 py-10 text-center">
                    <div class="flex flex-col items-center gap-3">
                        <h3 class="font-bold text-primary">{{ $search !== '' ? 'No encontramos categorías' : 'Aún no hay categorías' }}</h3>
                        <p class="text-sm text-on-surface-variant">{{ $search !== '' ? 'Prueba con otro término.' : 'Registra categorías para agrupar los servicios.' }}</p>
                    </div>
                </div>
            @endforelse
        </div>
        {{ $categorias->links() }}
    </section>
@endsection
