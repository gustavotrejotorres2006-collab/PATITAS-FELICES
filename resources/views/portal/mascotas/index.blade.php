@extends('layouts.portal')

@section('title', 'Mascotas')
@section('page-heading', 'Mascotas')
@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route(auth()->user()?->portalHomeRouteName() ?? 'portal.citas.index') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Mascotas</span>
    </nav>
@endsection

@section('content')
    <section class="flex flex-col gap-5">
        <div>
            <h2 class="text-2xl font-bold text-primary">Directorio de mascotas</h2>
            <p class="mt-2 text-on-surface-variant">Consulta pacientes y propietarios asociados.</p>
        </div>

        <x-buscador :ordenes="$ordenes ?? []" :orden="$orden ?? null" :accion="route('portal.mascotas.index')" id="mascotas" etiqueta="Buscar mascotas" placeholder="Nombre, código, raza o propietario" :valor="$search" :chips="$chips ?? []" :url-limpiar="$urlLimpiar ?? null" :total="$mascotas->total()">
            @isset($especies)
                <x-slot:categorias>
                    <x-pildoras-filtro campo="especie" :opciones="$especies" :conteos="$conteoEspecies ?? null" etiqueta="Especies" />
                </x-slot:categorias>
                <x-slot:conservar>
                    <input type="hidden" name="especie" value="{{ request()->query('especie') }}">
                </x-slot:conservar>
            @endisset
            @isset($sexos)
                <x-slot:filtros>
                    @if (! empty($razas))
                        <x-filtro-select campo="raza" etiqueta="Raza" :opciones="$razas" todas="Todas las razas" />
                    @else
                        <x-campo-filtro para="filtro-raza" etiqueta="Raza">
                            <input id="filtro-raza" name="raza" type="search" value="{{ request()->query('raza') }}" maxlength="100" placeholder="Cualquier raza" class="campo min-h-12 w-full bg-surface-container-lowest px-4 py-3">
                        </x-campo-filtro>
                    @endif
                    <x-filtro-select campo="sexo" etiqueta="Sexo" :opciones="collect($sexos)->mapWithKeys(fn (string $sexo): array => [$sexo => str($sexo)->replace('_', ' ')->ucfirst()->toString()])" />
                </x-slot:filtros>
            @endisset
        </x-buscador>

        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($mascotas as $mascota)
                <article class="tarjeta-bento flex flex-col gap-4 p-5">
                    <div class="flex flex-wrap items-start justify-between gap-x-3 gap-y-2">
                        <div class="min-w-0">
                            <h3 class="break-words text-lg font-bold text-primary">
                                <a href="{{ route('portal.mascotas.show', $mascota) }}" class="area-tactil hover:underline">{{ $mascota->nombre }}</a>
                            </h3>
                            <p class="text-sm capitalize text-on-surface-variant">{{ $mascota->especie }}{{ $mascota->raza ? ' · '.$mascota->raza : '' }}</p>
                        </div>
                        <x-codigo :valor="$mascota->codigo" chip />
                    </div>
                    <dl class="flex flex-col gap-2 border-t border-outline-variant/40 pt-3 text-sm">
                        <div class="flex flex-col gap-1">
                            <dt class="text-on-surface-variant">Propietarios</dt>
                            <dd class="flex flex-col gap-1 font-medium text-primary">
                                @forelse ($mascota->propietarios as $propietario)
                                    <a href="{{ route('portal.propietarios.show', $propietario) }}" class="area-tactil hover:underline">{{ $propietario->nombre }} {{ $propietario->apellido }}</a>
                                @empty
                                    <span class="text-on-surface-variant">Sin propietario asociado</span>
                                @endforelse
                            </dd>
                        </div>
                    </dl>
                    @if ($puedeEditar ?? false)
                        <a href="{{ route('portal.mascotas.edit', $mascota) }}" class="inline-flex min-h-10 items-center justify-center gap-2 rounded-full border border-outline-variant px-3 text-sm font-semibold text-primary hover:bg-surface-container-low">
                            <span class="material-symbols-outlined text-lg" aria-hidden="true">edit</span>
                            Editar ficha
                        </a>
                    @endif
                </article>
            @empty
                <div class="tarjeta-bento grid min-h-48 place-items-center border-dashed px-6 py-10 text-center sm:col-span-2 xl:col-span-3">
                    <div class="flex max-w-md flex-col items-center gap-3">
                        <span class="material-symbols-outlined text-4xl text-secondary" aria-hidden="true">pets</span>
                        <h3 class="font-bold text-primary">{{ $search !== '' ? 'No encontramos mascotas' : 'Aún no hay mascotas' }}</h3>
                        <p class="text-sm leading-6 text-on-surface-variant">{{ $search !== '' ? 'Prueba con otro nombre, código, especie o propietario.' : 'Registra una mascota desde la ficha de su propietario.' }}</p>
                        <a href="{{ route('portal.propietarios.index') }}" class="font-semibold text-primary hover:underline">Ir a propietarios</a>
                    </div>
                </div>
            @endforelse
        </div>

        <div>{{ $mascotas->links() }}</div>
    </section>
@endsection
