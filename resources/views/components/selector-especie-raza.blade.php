{{--
    Especie y raza dependientes de una mascota (`selectorDependiente`): la raza se
    limita a la especie elegida; «Otra raza» abre un campo para escribirla.

    Los dos controles de raza se llaman igual: el campo de texto solo se habilita con
    «Otra raza» y, por ir después, su valor es el que llega al servidor.

    Props:
    - especies: especies activas (clave, nombre) con `razas` (nombre, tipo).
    - especie / raza: valores actuales.
    - nombreEspecie / nombreRaza, idEspecie / idRaza: atributos de los controles.
    - errorEspecie / errorRaza: claves de validación.
--}}
@props([
    'especies',
    'especie' => '',
    'raza' => '',
    'nombreEspecie' => 'especie',
    'nombreRaza' => 'raza',
    'idEspecie' => 'especie',
    'idRaza' => 'raza',
    'errorEspecie' => 'especie',
    'errorRaza' => 'raza',
    'clase' => 'campo min-h-12 w-full min-w-0 px-4 py-3',
])
@php
    // La raza guardada se compara sin mayúsculas ni acentos, como lo hace el modelo.
    $normalizar = fn (?string $texto): string => str($texto ?? '')->ascii()->lower()->squish()->toString();
    $delCatalogo = collect($especies)->firstWhere('clave', $especie)?->razas
        ->first(fn ($item): bool => $normalizar($item->nombre) === $normalizar($raza));
    $esLibre = filled($raza) && ($delCatalogo === null || $delCatalogo->tipo === 'otra');
@endphp

<div x-data="selectorDependiente" class="contents">
    <div class="flex min-w-0 flex-col gap-2">
        <label for="{{ $idEspecie }}" class="text-sm font-semibold text-primary">Especie <span aria-hidden="true">*</span></label>
        <select id="{{ $idEspecie }}" data-buscable name="{{ $nombreEspecie }}" x-ref="padre" x-on:change="cambiarPadre" required class="{{ $clase }}" @error($errorEspecie) aria-invalid="true" aria-describedby="{{ $idEspecie }}-error" @enderror>
            <option value="">Selecciona una especie</option>
            @foreach ($especies as $opcion)
                <option value="{{ $opcion->clave }}" @selected($especie === $opcion->clave)>{{ $opcion->nombre }}</option>
            @endforeach
        </select>
        @error($errorEspecie) <p id="{{ $idEspecie }}-error" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
    <div class="flex min-w-0 flex-col gap-2">
        <label for="{{ $idRaza }}" class="text-sm font-semibold text-primary">Raza</label>
        <select id="{{ $idRaza }}" data-buscable name="{{ $nombreRaza }}" x-ref="hijo" x-on:change="revisarLibre" class="{{ $clase }}" @error($errorRaza) aria-invalid="true" aria-describedby="{{ $idRaza }}-error" @enderror>
            <option value="">Sin especificar</option>
            @foreach ($especies as $opcion)
                <optgroup label="{{ $opcion->nombre }}">
                    @foreach ($opcion->razas as $item)
                        <option value="{{ $item->nombre }}" data-padre="{{ $opcion->clave }}" @if ($item->tipo === 'otra') data-libre @endif @selected($especie === $opcion->clave && ($esLibre ? $item->tipo === 'otra' : filled($raza) && $delCatalogo?->nombre === $item->nombre))>{{ $item->nombre }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>
        <div x-bind:hidden="sinLibre" @unless ($esLibre) hidden @endunless>
            <label for="{{ $idRaza }}-otra" class="sr-only">Escribe la raza</label>
            <input id="{{ $idRaza }}-otra" name="{{ $nombreRaza }}" type="text" value="{{ $esLibre ? $raza : '' }}" maxlength="255" placeholder="Escribe la raza" x-bind:disabled="sinLibre" @unless ($esLibre) disabled @endunless class="{{ $clase }}">
        </div>
        @error($errorRaza) <p id="{{ $idRaza }}-error" class="text-sm text-error">{{ $message }}</p> @enderror
    </div>
</div>
