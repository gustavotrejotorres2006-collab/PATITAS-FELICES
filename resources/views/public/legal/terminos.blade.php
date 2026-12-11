@extends('layouts.public')

@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
    $porcentajeAnticipo = (int) config('clinica.anticipo.porcentaje', 30);
    $minimoAnticipo = \App\Services\Dinero::formatear(\App\Services\Dinero::aCentavos((string) config('clinica.anticipo.minimo', '100.00')));
    $horasReembolso = (int) config('clinica.anticipo.horas_reembolso', 24);
    $minutosRetencion = (int) config('mercadopago.minutos_retencion', 30);
@endphp

@section('title', 'Términos y condiciones')
@section('meta-description', 'Términos y condiciones de uso del sitio, las citas en línea y la tienda de '.$nombreClinica.'.')

@section('content')
    <x-pagina-legal titulo="Términos y condiciones" actualizado="10 de diciembre de 2026">
        <p>
            Estos términos regulan el uso del sitio de <strong>{{ $nombreClinica }}</strong>, de tu cuenta en línea,
            del agendado de citas y de la tienda. Al usar el sitio aceptas estos términos y nuestro
            <a href="{{ route('legal.privacidad') }}">aviso de privacidad</a>.
        </p>

        <h2>Tu cuenta</h2>
        <ul>
            <li>Inicias sesión con tu cuenta de Google y eres responsable de mantenerla segura.</li>
            <li>La información de tus mascotas que registres debe ser verdadera; el personal la confirma en tu visita.</li>
            <li>Podemos suspender cuentas usadas de forma indebida o fraudulenta.</li>
        </ul>

        <h2>Citas en línea y anticipo</h2>
        <ul>
            <li>Para apartar un horario se paga un anticipo del {{ $porcentajeAnticipo }} % del precio de los servicios, con un mínimo de {{ $minimoAnticipo }}.</li>
            <li>El horario se aparta durante {{ $minutosRetencion }} minutos mientras se completa el pago; si no se paga, se libera.</li>
            <li>El anticipo se descuenta del total cuando se cobra la consulta en la clínica.</li>
            <li>Si cancelas con al menos {{ $horasReembolso }} horas de anticipación, te reembolsamos el anticipo completo. Si cancelas con menos tiempo o no te presentas, el anticipo no es reembolsable.</li>
            <li>Si la clínica cancela tu cita, te reembolsamos el anticipo completo.</li>
        </ul>

        <h2>Tienda en línea</h2>
        <ul>
            <li>Los precios están en pesos mexicanos e incluyen impuestos. Pueden cambiar sin aviso, pero respetamos el precio de los pedidos ya pagados.</li>
            <li>Las existencias se apartan durante {{ $minutosRetencion }} minutos mientras se completa el pago.</li>
            <li>Los pedidos se recogen en la clínica. Te avisamos en tu cuenta cuando estén listos.</li>
            <li>Si un producto no está disponible después de pagarlo, cancelamos esa compra y te reembolsamos el importe.</li>
        </ul>

        <h2>Pagos y reembolsos</h2>
        <p>
            Los pagos en línea se procesan con Mercado Pago, de acuerdo con sus propios términos. Los reembolsos se
            hacen por el mismo medio de pago y su acreditación depende de Mercado Pago y de tu banco.
        </p>

        <h2>Responsabilidad</h2>
        <p>
            La información del sitio es de carácter general y no sustituye la valoración de un médico veterinario.
            Ante una urgencia, comunícate directamente con la clínica.
        </p>

        <h2>Legislación aplicable</h2>
        <p>
            Estos términos se rigen por las leyes de los Estados Unidos Mexicanos. Como consumidor, conservas los
            derechos que te otorga la Ley Federal de Protección al Consumidor.
        </p>
    </x-pagina-legal>
@endsection
