{{--
    Inicio provisional del portal de propietarios. La fase 3 lo sustituirá
    por un layout propio del área de clientes.
--}}
@extends('layouts.public')

@section('title', 'Mi cuenta')
@section('meta-description', 'Área de clientes de la clínica veterinaria.')

@section('header-actions')
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-outline-variant px-4 py-2.5 text-sm font-semibold text-primary transition-colors hover:bg-surface-container-low focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-secondary">
            <span>Cerrar sesión</span>
            <span class="material-symbols-outlined text-lg" aria-hidden="true">logout</span>
        </button>
    </form>
@endsection

@section('content')
    <section class="grid min-h-[60vh] place-items-center px-4 py-12 sm:px-6 lg:px-8">
        <div class="flex w-full max-w-xl flex-col items-center gap-4 rounded-3xl border border-outline-variant/50 bg-surface-container-lowest p-6 text-center shadow-sm sm:p-10">
            <p class="text-sm font-bold uppercase tracking-widest text-secondary">Mi cuenta</p>
            <h1 class="text-3xl font-bold tracking-tight text-primary sm:text-4xl">Hola, {{ $usuario->name }}</h1>
        </div>
    </section>
@endsection
