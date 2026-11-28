@extends('errors.plantilla')

@section('title', 'Página no encontrada')
@section('codigo', '404')
@section('icono')
    <span class="material-symbols-outlined text-3xl" aria-hidden="true">search</span>
@endsection
@section('titulo-error', 'Página no encontrada')
@section('mensaje-error', 'La página que buscas no existe o cambió de dirección. Revisa el enlace o vuelve al inicio.')
