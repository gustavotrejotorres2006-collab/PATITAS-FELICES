{{--
    Datos públicos de contacto de la clínica (Administrador y Superadministrador).
    Recibe `$contacto` con los valores vigentes (`ConfiguracionClinicaService::contacto()`).
    Un campo vacío deja de mostrarse en el pie del sitio público.
--}}
@extends('layouts.portal')

@section('title', 'Datos de la clínica')
@section('portal-section', 'Administración')
@section('page-heading', 'Datos de la clínica')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.dashboard') }}" class="font-semibold text-primary">Inicio</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page">Datos de la clínica</span>
    </nav>
@endsection

@section('content')
    @php
        $claseCampo = 'min-h-12 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
        $campos = [
            ['name' => 'telefono', 'label' => 'Teléfono', 'type' => 'tel', 'maxlength' => 30, 'autocomplete' => 'tel', 'ayuda' => 'Se muestra tal como lo escribas, por ejemplo 55 1634 9919.'],
            ['name' => 'whatsapp', 'label' => 'WhatsApp', 'type' => 'tel', 'maxlength' => 25, 'autocomplete' => 'off', 'ayuda' => 'Con código de país, por ejemplo 52 1 55 1634 9919. Se guarda solo con dígitos.'],
            ['name' => 'correo', 'label' => 'Correo electrónico', 'type' => 'email', 'maxlength' => 255, 'autocomplete' => 'email', 'ayuda' => null],
            ['name' => 'direccion', 'label' => 'Dirección', 'type' => 'text', 'maxlength' => 255, 'autocomplete' => 'street-address', 'ayuda' => null],
            ['name' => 'horario', 'label' => 'Horario', 'type' => 'text', 'maxlength' => 120, 'autocomplete' => 'off', 'ayuda' => 'Por ejemplo: Abierto las 24 horas, todos los días.'],
            ['name' => 'facebook_url', 'label' => 'Facebook', 'type' => 'url', 'maxlength' => 255, 'autocomplete' => 'url', 'ayuda' => 'Dirección completa, por ejemplo https://facebook.com/tu-clinica.'],
            ['name' => 'instagram_url', 'label' => 'Instagram', 'type' => 'url', 'maxlength' => 255, 'autocomplete' => 'url', 'ayuda' => 'Dirección completa, por ejemplo https://instagram.com/tu-clinica.'],
        ];
    @endphp
    <section class="mx-auto flex max-w-2xl flex-col gap-6">
        <div>
            <h2 class="text-2xl font-bold text-primary">Datos de contacto</h2>
            <p class="mt-1 text-on-surface-variant">Aparecen en el pie del sitio público. Deja vacío un campo para no mostrarlo.</p>
        </div>
        <x-alerta-exito variante="compacta" />
        <form method="POST" action="{{ route('portal.configuracion.update') }}" class="flex flex-col gap-6 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
            @csrf
            @method('PUT')
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach ($campos as $campo)
                    @php
                        $nombre = $campo['name'];
                        $describe = trim(($campo['ayuda'] ? $nombre.'-ayuda ' : '').($errors->has($nombre) ? $nombre.'-error' : ''));
                    @endphp
                    <x-campo :name="$nombre" :label="$campo['label']" :ayuda="$campo['ayuda']" :class="in_array($nombre, ['direccion', 'horario'], true) ? 'sm:col-span-2' : ''">
                        <input
                            id="{{ $nombre }}"
                            name="{{ $nombre }}"
                            type="{{ $campo['type'] }}"
                            value="{{ old($nombre, $contacto[$nombre] ?? '') }}"
                            maxlength="{{ $campo['maxlength'] }}"
                            autocomplete="{{ $campo['autocomplete'] }}"
                            class="{{ $claseCampo }}"
                            @if ($describe !== '') aria-describedby="{{ $describe }}" @endif
                            @error($nombre) aria-invalid="true" @enderror
                        >
                    </x-campo>
                @endforeach
            </div>
            <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.dashboard') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <button type="submit" class="inline-flex min-h-11 items-center rounded-lg bg-primary-container px-5 font-semibold text-on-primary hover:bg-primary">Guardar cambios</button>
            </div>
        </form>
    </section>
@endsection
