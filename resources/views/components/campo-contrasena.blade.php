{{--
    Campo de contraseña con el botón «Mostrar contraseña» (`contrasenaVisible` en
    resources/js/formularios.js). Sin JavaScript queda como un campo normal.

    Props: id, name y autocomplete (`current-password` o `new-password`). El resto de
    atributos (required, minlength, aria-describedby, aria-invalid…) pasan al <input>.
--}}
@props([
    'id',
    'name',
    'autocomplete' => 'current-password',
])

<div x-data="contrasenaVisible" class="relative">
    <input
        id="{{ $id }}"
        name="{{ $name }}"
        type="password"
        autocomplete="{{ $autocomplete }}"
        x-ref="campo"
        {{ $attributes->class('campo min-h-12 w-full py-3 pr-14 pl-4') }}
    >
    <button
        type="button"
        x-on:click="alternar"
        x-bind:aria-pressed="visible"
        x-bind:aria-label="etiqueta"
        aria-pressed="false"
        aria-label="Mostrar contraseña"
        aria-controls="{{ $id }}"
        class="absolute inset-y-0 right-1 my-auto grid size-10 place-items-center rounded-full text-on-surface-variant transition-colors hover:bg-surface-container-low hover:text-primary focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary"
    >
        <span class="material-symbols-outlined text-xl" x-show="oculta" aria-hidden="true">visibility</span>
        <span class="material-symbols-outlined text-xl" x-show="visible" x-cloak aria-hidden="true">visibility_off</span>
    </button>
</div>
