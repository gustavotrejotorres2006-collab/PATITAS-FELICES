@extends('errors.plantilla')

{{-- Si la excepción indica `Retry-After` (en segundos), se informa cuánto esperar. --}}
@php
    $segundosDeEspera = isset($exception) && method_exists($exception, 'getHeaders')
        ? (int) ($exception->getHeaders()['Retry-After'] ?? 0)
        : 0;
    $mensajeEspera = $segundosDeEspera > 0
        ? 'Has realizado demasiadas solicitudes en poco tiempo. Espera '.$segundosDeEspera.' '.($segundosDeEspera === 1 ? 'segundo' : 'segundos').' e inténtalo de nuevo.'
        : 'Has realizado demasiadas solicitudes en poco tiempo. Espera un momento e inténtalo de nuevo.';
@endphp

@section('title', 'Demasiadas solicitudes')
@section('codigo', '429')
@section('icono')
    <span class="material-symbols-outlined text-3xl" aria-hidden="true">schedule</span>
@endsection
@section('titulo-error', 'Demasiadas solicitudes')
@section('mensaje-error', $mensajeEspera)
