<?php

namespace App\Services;

use App\Models\User;

/**
 * Preguntas y respuestas del asistente virtual del sitio público y del portal de clientes.
 *
 * Todo dato sale de la configuración y de los servicios de la clínica: lo que no está
 * capturado no se inventa, se remite al contacto.
 */
class PreguntasFrecuentesService
{
    public function __construct(
        private ConfiguracionClinicaService $configuracion,
        private AnticipoCitaService $citas,
        private DevolucionService $devoluciones,
    ) {}

    /**
     * `claves` son raíces sin acentos que busca resources/js/asistente.js; `peso` desempata
     * a favor de los temas que no deben confundirse (salud antes que horarios o tienda).
     *
     * @return list<array{id: string, pregunta: string, sugerida: bool, peso: int, claves: list<string>, lineas: list<string>, enlaces: list<array{texto: string, url: string}>}>
     */
    public function entradas(?User $usuario): array
    {
        $contacto = $this->configuracion->contacto();
        $dato = fn (string $campo): string => trim((string) ($contacto[$campo] ?? ''));
        $contactar = $this->enlacesContacto($dato('telefono'), $dato('whatsapp'), $dato('correo'));
        $esCliente = $usuario?->esPropietario() === true;
        $paraCliente = fn (string $texto, string $ruta): array => $usuario === null
            ? ['texto' => 'Iniciar sesión', 'url' => route('login')]
            : ['texto' => $texto, 'url' => route($esCliente ? $ruta : $usuario->portalHomeRouteName())];
        $agendar = ['texto' => 'Agendar una cita', 'url' => $this->configuracion->destinoParaAgendar($usuario)['url']];
        $politica = ['texto' => 'Política de devoluciones', 'url' => route('legal.terminos').'#devoluciones'];

        $plazo = $this->devoluciones->plazoDias();
        $dias = $plazo === 1 ? '1 día natural' : "{$plazo} días naturales";
        $maximo = $this->citas->maximoCitasAbiertas();
        $citasAbiertas = $maximo === 1 ? '1 cita futura pendiente o confirmada' : "{$maximo} citas futuras pendientes o confirmadas";

        return [
            $this->entrada('salud', 'Mi mascota se siente mal', true, 4,
                ['urgen', 'emergen', 'sintoma', 'enferm', 'vomit', 'diarrea', 'sangr', 'convuls', 'envenen', 'intoxic', 'atropell', 'herid', 'golpe', 'fiebre', 'dolor', 'cojea', 'no come', 'no respira', 'mal', 'medicina', 'medicamento', 'dosis', 'pastilla', 'paracetamol', 'ibuprofeno', 'receta', 'diagnos'],
                [
                    'No puedo dar diagnósticos ni recomendar medicamentos.',
                    'Si es una urgencia, llama a la clínica o acude de inmediato. No le des medicamentos sin que la revise un médico veterinario.',
                    'Si no es urgente, agenda una cita para que la revisen.',
                ],
                [...$contactar, $agendar]),
            $this->entrada('agendar', '¿Cómo agendo una cita?', true, 1,
                ['agend', 'cita', 'consulta', 'reserv', 'apartar', 'anticipo', 'vacun'],
                [
                    'Agendar en línea no tiene costo ni requiere anticipo: los servicios se pagan en la clínica.',
                    'La cita queda pendiente hasta que la clínica la confirma.',
                ],
                [$agendar]),
            $this->entrada('limite', '¿Cuántas citas puedo tener?', false, 2,
                ['cuantas cita', 'limite', 'maximo', 'varias cita', 'otra cita'],
                ["En línea puedes tener hasta {$citasAbiertas}, incluidas las que agende la clínica. Si necesitas más, comunícate con nosotros."],
                $contactar),
            $this->entrada('cancelar', '¿Cómo cancelo una cita?', false, 3,
                ['cancel', 'anular', 'reprogram', 'cambiar cita', 'cambiar mi cita', 'no puedo ir', 'no podre'],
                ['Puedes cancelar tu cita desde tu cuenta antes de la hora de inicio.'],
                [$paraCliente('Ver mis citas', 'cliente.citas.index')]),
            $this->entrada('horario', '¿Cuál es el horario?', true, 2,
                ['horario', 'hora', 'abren', 'abre', 'abierto', 'cierran', 'cierra', 'domingo', 'sabado', 'festivo'],
                [$dato('horario') !== '' ? 'Nuestro horario: '.$dato('horario') : 'Todavía no tengo el horario publicado. Confírmalo directamente con la clínica.'],
                $contactar),
            $this->entrada('ubicacion', '¿Dónde están?', false, 2,
                ['donde', 'direccion', 'ubica', 'llegar', 'mapa', 'domicilio de la clinica'],
                [$dato('direccion') !== '' ? 'Estamos en '.$dato('direccion').'.' : 'Todavía no tengo la dirección publicada. Pregúntala directamente a la clínica.'],
                $contactar),
            $this->entrada('contacto', '¿Cómo los contacto?', true, 1,
                ['contact', 'telefono', 'llamar', 'numero', 'whatsapp', 'correo', 'email', 'hablar', 'persona', 'facebook', 'instagram'],
                $this->lineasContacto($dato('telefono'), $dato('whatsapp'), $dato('correo')),
                $contactar),
            $this->entrada('devoluciones', '¿Puedo devolver un producto?', true, 3,
                ['devol', 'devuelv', 'regresar', 'cambiar producto', 'garantia', 'defectu', 'caducad', 'reembols', 'me regresan', 'medicina', 'medicamento'],
                [
                    "Tienes {$dias} desde la compra. Lleva a la clínica el producto y el folio; un administrador autoriza la devolución.",
                    'El producto debe estar sin abrir y en buen estado. Los medicamentos, alimentos abiertos y productos de higiene usados no tienen cambio ni devolución, salvo que estén defectuosos o caducados.',
                    'El reembolso se hace por el mismo medio con el que pagaste. Los servicios ya prestados no se reembolsan.',
                ],
                [$politica]),
            $this->entrada('precios', '¿Los precios incluyen impuestos? ¿Facturan?', false, 2,
                ['precio', 'impuesto', 'iva', 'factur', 'cuanto cuesta', 'cuanto vale', 'costo'],
                [
                    'Los precios están en pesos mexicanos y no incluyen impuestos; el precio publicado es el total que pagas.',
                    'No emitimos facturas fiscales: entregamos un comprobante de venta.',
                    'Para el costo de una consulta o un servicio, pregunta en la clínica.',
                ],
                [$paraCliente('Ver la tienda', 'cliente.tienda.index')]),
            $this->entrada('pago', '¿Cómo pago?', true, 2,
                ['pago', 'pagar', 'pagos', 'mercado pago', 'tarjeta', 'efectivo', 'transferencia'],
                [
                    'Las compras de la tienda en línea se pagan con Mercado Pago.',
                    'Los servicios y las consultas se pagan en la clínica.',
                ],
                [$paraCliente('Ver la tienda', 'cliente.tienda.index')]),
            $this->entrada('recoger', '¿Cómo recibo mi pedido?', false, 3,
                ['recog', 'recib', 'envio', 'envian', 'entrega', 'domicilio', 'pedido', 'paquete'],
                ['Los pedidos se recogen en la clínica. Te avisamos en tu cuenta cuando estén listos.'],
                [$paraCliente('Ver mis pedidos', 'cliente.pedidos.index')]),
            $this->entrada('tienda', '¿Qué venden?', false, 1,
                ['tienda', 'producto', 'venden', 'comprar', 'alimento', 'croqueta', 'juguete', 'accesorio'],
                ['En la tienda en línea ves los productos, sus precios y si están disponibles.'],
                [$paraCliente('Ver la tienda', 'cliente.tienda.index')]),
            $this->entrada('cuenta', '¿Cómo creo mi cuenta?', false, 2,
                ['cuenta', 'registr', 'iniciar sesion', 'entrar', 'contrasena', 'mascota nueva', 'historial'],
                ['Con tu cuenta agendas citas, compras en la tienda y consultas los datos de tus mascotas.'],
                $usuario === null
                    ? [['texto' => 'Crear cuenta', 'url' => route('registro')], ['texto' => 'Iniciar sesión', 'url' => route('login')]]
                    : [$paraCliente('Ir a mi cuenta', $usuario->portalHomeRouteName())]),
        ];
    }

    /**
     * Respuesta cuando ninguna clave coincide: lo dice y ofrece el contacto.
     *
     * @param  list<array{id: string, enlaces: list<array{texto: string, url: string}>}>  $preguntas
     * @return array{id: string, pregunta: string, sugerida: bool, peso: int, claves: list<string>, lineas: list<string>, enlaces: list<array{texto: string, url: string}>}
     */
    public function respuestaDesconocida(array $preguntas): array
    {
        return $this->entrada('desconocida', '', false, 0, [],
            ['No tengo una respuesta para eso. Prueba con otras palabras o pregúntale directamente a la clínica.'],
            collect($preguntas)->firstWhere('id', 'contacto')['enlaces']);
    }

    /**
     * @param  list<string>  $claves
     * @param  list<string>  $lineas
     * @param  list<array{texto: string, url: string}>  $enlaces
     * @return array{id: string, pregunta: string, sugerida: bool, peso: int, claves: list<string>, lineas: list<string>, enlaces: list<array{texto: string, url: string}>}
     */
    private function entrada(string $id, string $pregunta, bool $sugerida, int $peso, array $claves, array $lineas, array $enlaces): array
    {
        return compact('id', 'pregunta', 'sugerida', 'peso', 'claves', 'lineas', 'enlaces');
    }

    /**
     * Enlaces a los medios de contacto capturados; sin ninguno, al pie de la portada.
     *
     * @return list<array{texto: string, url: string}>
     */
    private function enlacesContacto(string $telefono, string $whatsapp, string $correo): array
    {
        $enlaces = array_values(array_filter([
            $telefono !== '' ? ['texto' => 'Llamar a la clínica', 'url' => 'tel:'.preg_replace('/[^\d+]/', '', $telefono)] : null,
            $whatsapp !== '' ? ['texto' => 'Escribir por WhatsApp', 'url' => 'https://wa.me/'.preg_replace('/\D+/', '', $whatsapp)] : null,
            $correo !== '' ? ['texto' => 'Enviar un correo', 'url' => 'mailto:'.$correo] : null,
        ]));

        return $enlaces !== [] ? $enlaces : [['texto' => 'Datos de contacto', 'url' => route('home').'#contacto']];
    }

    /** @return list<string> */
    private function lineasContacto(string $telefono, string $whatsapp, string $correo): array
    {
        $lineas = array_values(array_filter([
            $telefono !== '' ? 'Teléfono: '.$telefono : null,
            $correo !== '' ? 'Correo: '.$correo : null,
            $whatsapp !== '' ? 'También atendemos por WhatsApp.' : null,
        ]));

        return $lineas !== [] ? $lineas : ['Todavía no tengo un teléfono o correo publicado. Visítanos en la clínica.'];
    }
}
