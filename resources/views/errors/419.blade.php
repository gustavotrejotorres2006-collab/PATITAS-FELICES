@extends('errors.plantilla')

@section('title', 'La sesión expiró')
@section('codigo', '419')
@section('icono')
    <span class="material-symbols-outlined text-3xl" aria-hidden="true">schedule</span>
@endsection
@section('titulo-error', 'La sesión expiró')
@section('mensaje-error', 'La sesión expiró, vuelve a cargar la página e inténtalo de nuevo. Por seguridad, los formularios caducan tras un tiempo de inactividad.')
