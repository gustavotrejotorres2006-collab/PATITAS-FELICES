@extends('layouts.portal')

@section('title', 'Editar proveedor')
@section('portal-section', 'Administración')
@section('page-heading', 'Editar proveedor')

@section('breadcrumbs')
    <nav aria-label="Ruta de navegación" class="mb-6 text-sm text-on-surface-variant">
        <a href="{{ route('portal.inventario.index') }}" class="font-semibold text-primary">Inventario</a>
        <span aria-hidden="true"> / </span>
        <a href="{{ route('portal.inventario.proveedores.index') }}" class="font-semibold text-primary">Proveedores</a>
        <span aria-hidden="true"> / </span>
        <span aria-current="page" class="break-words">{{ $proveedor->nombre }}</span>
    </nav>
@endsection

@section('content')
    @php
        $claseCampo = 'min-h-12 w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30';
        $activo = $proveedor->estado === 'activo';
    @endphp
    <section class="mx-auto flex max-w-2xl min-w-0 flex-col gap-6">
        <x-alerta-exito />
        <x-alerta-errores :excepto="['nombre', 'telefono', 'email', 'direccion']" />
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h2 class="text-2xl font-bold break-words text-primary">{{ $proveedor->nombre }}</h2>
                <p class="mt-1 text-on-surface-variant">Proveedor {{ $activo ? 'activo' : 'inactivo' }}. Un proveedor inactivo no aparece al recibir compras.</p>
            </div>
            @include('portal.inventario.partials.estado', [
                'accion' => route('portal.inventario.proveedores.estado', $proveedor),
                'activo' => $activo,
                'mensajeDesactivar' => "¿Desactivar al proveedor {$proveedor->nombre}? No se le podrán recibir compras hasta que lo actives de nuevo.",
                'mensajeActivar' => "¿Activar al proveedor {$proveedor->nombre}? Volverá a aparecer al recibir compras.",
            ])
        </div>
        <form method="POST" action="{{ route('portal.inventario.proveedores.update', $proveedor) }}" class="flex min-w-0 flex-col gap-5 rounded-2xl border border-outline-variant/50 bg-surface-container-lowest p-5 shadow-sm sm:p-7">
            @csrf
            @method('PUT')
            <x-campo name="nombre" label="Nombre" requerido>
                <input id="nombre" name="nombre" value="{{ old('nombre', $proveedor->nombre) }}" maxlength="255" required class="{{ $claseCampo }}" @error('nombre') aria-invalid="true" aria-describedby="nombre-error" @enderror>
            </x-campo>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-campo name="telefono" label="Teléfono" class="min-w-0">
                    <input id="telefono" name="telefono" type="tel" value="{{ old('telefono', $proveedor->telefono) }}" maxlength="50" class="{{ $claseCampo }}" @error('telefono') aria-invalid="true" aria-describedby="telefono-error" @enderror>
                </x-campo>
                <x-campo name="email" label="Correo" class="min-w-0">
                    <input id="email" name="email" type="email" value="{{ old('email', $proveedor->email) }}" maxlength="255" class="{{ $claseCampo }}" @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                </x-campo>
            </div>
            <x-campo name="direccion" label="Dirección">
                <textarea id="direccion" name="direccion" rows="3" maxlength="2000" class="w-full min-w-0 rounded-lg border border-outline-variant bg-surface px-4 py-3 text-on-surface outline-none focus:border-secondary focus:ring-2 focus:ring-secondary/30" @error('direccion') aria-invalid="true" aria-describedby="direccion-error" @enderror>{{ old('direccion', $proveedor->direccion) }}</textarea>
            </x-campo>
            <div class="flex flex-wrap justify-end gap-3 border-t border-outline-variant/40 pt-5">
                <a href="{{ route('portal.inventario.proveedores.index') }}" class="inline-flex min-h-11 items-center rounded-lg px-4 font-semibold text-primary hover:bg-surface-container-low">Cancelar</a>
                <x-boton>Guardar cambios</x-boton>
            </div>
        </form>
    </section>
@endsection
