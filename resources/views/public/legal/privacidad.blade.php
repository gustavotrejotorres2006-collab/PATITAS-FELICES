@extends('layouts.public')

@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
    $contacto = app(\App\Services\ConfiguracionClinicaService::class)->contacto();
    $correo = trim((string) ($contacto['correo'] ?? ''));
    $telefono = trim((string) ($contacto['telefono'] ?? ''));
    $direccion = trim((string) ($contacto['direccion'] ?? ''));
@endphp

@section('title', 'Aviso de privacidad')
@section('meta-description', 'Aviso de privacidad de '.$nombreClinica.': qué datos personales tratamos, para qué y cómo ejercer tus derechos.')

@section('content')
    <x-pagina-legal titulo="Aviso de privacidad" actualizado="23 de diciembre de 2026">
        <p>
            <strong>{{ $nombreClinica }}</strong>@if (filled($direccion)), con domicilio en {{ $direccion }},@endif
            es responsable del tratamiento de los datos personales que nos proporcionas, conforme a la
            Ley Federal de Protección de Datos Personales en Posesión de los Particulares.
        </p>

        <h2>Datos que recabamos</h2>
        <ul>
            <li><strong>Identificación y contacto:</strong> nombre, teléfono, correo electrónico y domicilio.</li>
            <li><strong>Datos de tus mascotas:</strong> nombre, especie, raza, edad, historial de vacunas, consultas y tratamientos.</li>
            <li><strong>Cuenta en línea:</strong> si creas tu cuenta con correo, guardamos tu nombre, tu correo electrónico, tu teléfono y tu contraseña cifrada, de modo que nadie puede leerla. Si entras con Google, recibimos tu nombre, correo electrónico y foto de perfil; no recibimos tu contraseña de Google.</li>
            <li><strong>Compras y pagos:</strong> productos, citas, montos y la referencia del pago. Los datos de tu tarjeta los procesa directamente Mercado Pago; nosotros no los recibimos ni los guardamos.</li>
        </ul>
        <p>No solicitamos datos personales sensibles.</p>

        <h2>Para qué usamos tus datos</h2>
        <p>Finalidades necesarias para darte el servicio:</p>
        <ul>
            <li>Agendar, confirmar y dar seguimiento a las citas de tus mascotas.</li>
            <li>Llevar el expediente clínico de tus mascotas y avisarte de vacunas o revisiones.</li>
            <li>Procesar compras de la tienda en línea, entregas, devoluciones y reembolsos.</li>
            <li>Emitir comprobantes de venta y cumplir obligaciones legales.</li>
            <li>Mantener la seguridad de tu cuenta y del sitio.</li>
        </ul>
        <p>
            Finalidad adicional: enviarte avisos de promociones o campañas de salud. Si no quieres recibirlos,
            pídelo por los medios de contacto de este aviso; negarte no afecta el servicio.
        </p>

        <h2>Con quién compartimos tus datos</h2>
        <p>Solo con proveedores que nos ayudan a operar y que están obligados a protegerlos:</p>
        <ul>
            <li><strong>Mercado Pago</strong>, para procesar los pagos en línea. Al pagar en línea le enviamos tu correo electrónico, porque Mercado Pago es el encargado de realizar el cobro.</li>
            <li><strong>Google</strong>, únicamente para que puedas iniciar sesión con tu cuenta.</li>
            <li><strong>Nuestro proveedor de hospedaje</strong>, donde se almacena el sitio y su base de datos.</li>
        </ul>
        <p>También podemos entregarlos a autoridades cuando una ley o una orden judicial lo exija. No vendemos tus datos.</p>

        <h2>Tus derechos (ARCO)</h2>
        <p>
            Puedes <strong>acceder</strong> a tus datos, pedir que se <strong>rectifiquen</strong>, que se <strong>cancelen</strong>
            u <strong>oponerte</strong> a su uso, así como revocar tu consentimiento o limitar su uso. Envía tu solicitud
            @if (filled($correo))
                a <a href="mailto:{{ $correo }}">{{ $correo }}</a>
            @else
                por los medios de contacto que aparecen al pie de esta página
            @endif
            con tu nombre, un medio para responderte, una identificación y la descripción de lo que solicitas.
            Te responderemos en un plazo máximo de 20 días hábiles.
        </p>

        <h2>Cookies y almacenamiento del navegador</h2>
        <p>
            Usamos solo las cookies necesarias para mantener tu sesión iniciada, recordar tu carrito y proteger los
            formularios. No usamos cookies de publicidad ni de rastreo.
        </p>
        <p>
            También guardamos en el almacenamiento de tu navegador tus preferencias de pantalla, como el tema claro u
            oscuro y el estado del menú. Se quedan en tu dispositivo, no se envían a la clínica y puedes borrarlas
            desde la configuración del navegador.
        </p>

        <h2>Cambios a este aviso</h2>
        <p>
            Cualquier cambio se publicará en esta misma página, con su fecha de actualización.
            @if (filled($telefono))
                Si tienes dudas, llámanos al {{ $telefono }}.
            @endif
        </p>
    </x-pagina-legal>
@endsection
