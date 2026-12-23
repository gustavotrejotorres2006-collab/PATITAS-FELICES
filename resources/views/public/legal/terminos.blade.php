@extends('layouts.public')

@php
    $nombreClinica = config('clinica.nombre') ?: 'Patitas Felices';
    $contacto = app(\App\Services\ConfiguracionClinicaService::class)->contacto();
    $correo = trim((string) ($contacto['correo'] ?? ''));
    $telefono = trim((string) ($contacto['telefono'] ?? ''));
    $direccion = trim((string) ($contacto['direccion'] ?? ''));
    $formasDeAcceso = collect([
        'tu cuenta de Google' => \App\Services\AccesoGoogleService::habilitado(),
        'tu correo y contraseña' => \App\Services\CorreoTransaccionalService::disponible(),
    ])->filter()->keys()->whenEmpty(fn ($formas) => $formas->push('tu correo y contraseña'))->implode(' o con ');
    $maximoCitas = app(\App\Services\AnticipoCitaService::class)->maximoCitasAbiertas();
    $plazoDevolucion = app(\App\Services\DevolucionService::class)->plazoDias();
    $minutosRetencion = (int) config('mercadopago.minutos_retencion', 30);
@endphp

@section('title', 'Términos y condiciones')
@section('meta-description', 'Términos y condiciones de uso del sitio, las citas en línea y la tienda de '.$nombreClinica.'.')

@section('content')
    <x-pagina-legal titulo="Términos y condiciones" actualizado="23 de diciembre de 2026">
        <p>
            Estos términos regulan el uso del sitio de <strong>{{ $nombreClinica }}</strong>, de tu cuenta en línea,
            del agendado de citas y de la tienda. Al usar el sitio aceptas estos términos y nuestro
            <a href="{{ route('legal.privacidad') }}">aviso de privacidad</a>.
        </p>

        <h2>Quiénes somos</h2>
        <p>
            El sitio lo opera la clínica veterinaria <strong>{{ $nombreClinica }}</strong>@if (filled($direccion)), con domicilio en {{ $direccion }}@endif.
            @if (filled($telefono) && filled($correo))
                Puedes comunicarte con nosotros al teléfono {{ $telefono }} o en el correo <a href="mailto:{{ $correo }}">{{ $correo }}</a>.
            @elseif (filled($telefono))
                Puedes comunicarte con nosotros al teléfono {{ $telefono }}.
            @elseif (filled($correo))
                Puedes comunicarte con nosotros en el correo <a href="mailto:{{ $correo }}">{{ $correo }}</a>.
            @endif
        </p>

        <h2>Tu cuenta</h2>
        <ul>
            <li>Inicias sesión con {{ $formasDeAcceso }}, y eres responsable de mantener seguros tus datos de acceso.</li>
            <li>La información de tus mascotas que registres debe ser verdadera; el personal la confirma en tu visita.</li>
            <li>Podemos suspender cuentas usadas de forma indebida o fraudulenta.</li>
        </ul>

        <h2>Citas en línea</h2>
        <ul>
            <li>Agendar una cita en línea no tiene costo ni requiere anticipo. Los servicios se pagan en la clínica.</li>
            <li>Para agendar en línea puedes tener hasta {{ $maximoCitas }} {{ $maximoCitas === 1 ? 'cita futura pendiente o confirmada' : 'citas futuras pendientes o confirmadas' }}, incluidas las que agende la clínica. Si necesitas más, comunícate con nosotros.</li>
            <li>La cita queda pendiente hasta que la clínica la confirma.</li>
            <li>Puedes cancelar tu cita desde tu cuenta antes de la hora de inicio.</li>
        </ul>

        <h2>Tienda en línea</h2>
        <ul>
            <li>Los precios están en pesos mexicanos y no incluyen impuestos. El precio publicado es el total que pagas.</li>
            <li>No emitimos facturas fiscales. De cada compra entregamos solo un comprobante de venta.</li>
            <li>Los precios pueden cambiar sin aviso, pero respetamos el precio de los pedidos ya pagados.</li>
            <li>Las existencias se apartan durante {{ $minutosRetencion }} minutos mientras se completa el pago.</li>
            <li>Los pedidos se recogen en la clínica. Te avisamos en tu cuenta cuando estén listos.</li>
            <li>Si un producto no está disponible después de pagarlo, cancelamos esa compra y te reembolsamos el importe.</li>
        </ul>

        <h2>Pagos en línea</h2>
        <p>
            Los pagos en línea se procesan con Mercado Pago, de acuerdo con sus propios términos. Los reembolsos
            siguen nuestra <a href="#devoluciones">política de devoluciones</a>.
        </p>

        <h2 id="devoluciones">Política de devoluciones</h2>
        <p>Aplica a lo que compras en la clínica y en la tienda en línea.</p>
        <ul>
            <li><strong>Plazo:</strong> tienes {{ $plazoDevolucion }} {{ $plazoDevolucion === 1 ? 'día natural' : 'días naturales' }} desde la fecha de compra.</li>
            <li><strong>Cómo pedirla:</strong> acude a la clínica con el producto y el folio de tu venta o pedido. Un administrador revisa el caso y autoriza la devolución.</li>
            <li><strong>Estado del producto:</strong> debe estar sin abrir y en buen estado.</li>
            <li><strong>Sin cambio ni devolución:</strong> medicamentos, alimentos abiertos y productos de higiene usados.</li>
            <li><strong>Producto defectuoso o caducado:</strong> lo reponemos o te devolvemos el importe, aunque esté abierto y sea de los productos anteriores.</li>
            <li><strong>Pedidos en línea sin recoger:</strong> si ya pagaste, puedes pedir en la clínica la cancelación y el reembolso del pedido completo.</li>
            <li><strong>Reembolso:</strong> se hace por el mismo medio con el que pagaste. En pagos en línea lo tramitamos con Mercado Pago, y la fecha en que lo ves reflejado depende de Mercado Pago y de tu banco.</li>
            <li><strong>Servicios:</strong> los servicios ya prestados no se reembolsan.</li>
        </ul>
        <p>
            Esta política no limita los derechos que te otorga la Ley Federal de Protección al Consumidor, incluidos
            los plazos mayores que esta establezca.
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
