@extends('errors.plantilla')

{{--
    Muestra el mensaje de la excepción solo si pertenece a la lista blanca de
    mensajes de acceso denegado que la aplicación emite a propósito; cualquier
    otro texto (el genérico en inglés de Laravel o uno que pudiera contener
    datos internos) se sustituye por el mensaje por defecto en español.

    Al agregar un nuevo `abort(403, ...)` o `AuthorizationException` con texto
    para el usuario, inclúyelo aquí (preferentemente como constante).

    Los mensajes de CajaService no tienen constante pública, por eso se
    repiten literalmente; si cambian allí, deben actualizarse aquí.
--}}
@php
    $mensajesPermitidos = [
        'No tienes permisos para acceder a esta sección.',
        \App\Models\Profesional::MENSAJE_SIN_FICHA_ACTIVA,
        \App\Services\UserService::MENSAJE_ACTOR_NO_AUTORIZADO,
        \App\Services\UserService::MENSAJE_CUENTA_NO_GESTIONABLE,
        \App\Services\UserService::MENSAJE_ROL_NO_ASIGNABLE,
        'Solo el Administrador puede registrar retiros de caja.',
        'No puedes operar la caja de otro usuario.',
        'Solo el Administrador y la Recepcionista operan la caja.',
    ];

    $mensajeExcepcion = isset($exception) ? trim((string) $exception->getMessage()) : '';
    $mensajeAcceso = in_array($mensajeExcepcion, $mensajesPermitidos, true)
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
