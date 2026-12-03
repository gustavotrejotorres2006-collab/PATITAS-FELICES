@extends('errors.plantilla')

{{--
    Muestra el mensaje de la excepción cuando existe y no es el texto genérico
    en inglés de Laravel; si no, un texto por defecto en español.
--}}
@php
    $mensajeExcepcion = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $mensajeAcceso = $mensajeExcepcion !== '' && $mensajeExcepcion !== 'This action is unauthorized.'
        ? $mensajeExcepcion
        : 'No tienes permiso para acceder a esta página. Si crees que es un error, consulta con la administración de la clínica.';
@endphp

@section('title', 'Acceso denegado')
@section('codigo', '403')
@section('icono')
    <span class="material-symbols-outlined text-3xl" aria-hidden="true">lock</span>
@endsection
@section('titulo-error', 'Acceso denegado')
@section('mensaje-error', $mensajeAcceso)
