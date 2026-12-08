{{--
    Envoltura de un campo de formulario: etiqueta, control (slot), ayuda y error.

    - `name`: nombre del campo cuyo error se muestra.
    - `label`: texto de la etiqueta (se escapa).
    - `id`: id del control al que apunta la etiqueta; por defecto `name`.
    - `requerido`: añade el asterisco visual (oculto a lectores de pantalla).
    - `ayuda`: texto de ayuda opcional, con id `{id}-ayuda` (o `idAyuda`).
    - `bag`: bolsa de errores a consultar (`default` por omisión).
    - `idError`: id del mensaje de error; por defecto `{id}-error`.
    - `idContenedor`: id opcional del contenedor (p. ej. para scripts que lo ocultan).

    El componente no impone clases ni atributos al control: el slot debe
    declarar su propio `aria-describedby` / `aria-invalid` usando los ids
    anteriores, para conservar exactamente el marcado de cada formulario.
    Las clases adicionales del contenedor (p. ej. `sm:col-span-2`) se pasan con `class`.
--}}
@props([
    'name',
    'label',
    'id' => null,
    'requerido' => false,
    'ayuda' => null,
    'bag' => 'default',
    'idError' => null,
    'idAyuda' => null,
    'idContenedor' => null,
])
@php
    $idControl = $id ?? $name;
    $idMensajeError = $idError ?? $idControl.'-error';
    $idMensajeAyuda = $idAyuda ?? $idControl.'-ayuda';
    $mensajeError = ($errors ?? new \Illuminate\Support\ViewErrorBag)->getBag($bag)->first($name);
@endphp
<div @if (filled($idContenedor)) id="{{ $idContenedor }}" @endif {{ $attributes->class('flex flex-col gap-2') }}>
    <label for="{{ $idControl }}" class="text-sm font-semibold text-primary">{{ $label }}@if ($requerido) <span aria-hidden="true">*</span>@endif</label>
    {{ $slot }}
    @if (filled($ayuda))
        <p id="{{ $idMensajeAyuda }}" class="text-sm text-on-surface-variant">{{ $ayuda }}</p>
    @endif
    @if (filled($mensajeError))
        <p id="{{ $idMensajeError }}" class="text-sm text-error">{{ $mensajeError }}</p>
    @endif
</div>
