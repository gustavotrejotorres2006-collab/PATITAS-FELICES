@extends('errors.plantilla')

@section('title', 'La sesión expiró')
@section('codigo', '419')
@section('icono')
    <x-marca.icono nombre="schedule" class="text-3xl" />
@endsection
@section('titulo-error', 'La sesión expiró')
@section('mensaje-error', 'La sesión expiró, vuelve a cargar la página e inténtalo de nuevo. Por seguridad, los formularios caducan tras un tiempo de inactividad.')
