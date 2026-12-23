@extends('errors.plantilla')

@section('title', 'Página no encontrada')
@section('codigo', '404')
@section('icono')
    <x-marca.icono nombre="search" class="text-3xl" />
@endsection
@section('titulo-error', 'Página no encontrada')
@section('mensaje-error', 'La página que buscas no existe o cambió de dirección. Revisa el enlace o vuelve al inicio.')
