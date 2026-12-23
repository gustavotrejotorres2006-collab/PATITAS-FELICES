<?php

namespace App\Services;

/**
 * Descripción del sitio público para buscadores y herramientas de IA:
 * sitemap.xml, llms.txt, metadatos y datos estructurados.
 *
 * Todo sale de la configuración de la clínica y de las reglas del sistema: el
 * dato que no está capturado se omite, nunca se inventa.
 */
class SitioPublicoService
{
    /** Imagen para compartir (1200 × 630), relativa a `public/`. */
    public const IMAGEN = 'images/compartir.jpg';

    /**
     * Preguntas frecuentes que describen cómo funciona la clínica. Las de salud
     * y contacto quedan fuera: están redactadas como respuestas del asistente.
     */
    private const PREGUNTAS = ['agendar', 'limite', 'cancelar', 'cuenta', 'tienda', 'recoger', 'pago', 'precios', 'devoluciones'];

    public function __construct(
        private ConfiguracionClinicaService $configuracion,
        private PreguntasFrecuentesService $preguntas,
    ) {}

    public function nombre(): string
    {
        return config('clinica.nombre') ?: 'Patitas Felices';
    }

    public function descripcion(): string
    {
        return $this->nombre().' es una clínica veterinaria: consultas, vacunas, desparasitación y cuidados para tu mascota, con citas en línea y tienda.';
    }

    /**
     * Únicas páginas que se ofrecen a los buscadores, por nombre de ruta.
     *
     * @return array<string, array{titulo: string, descripcion: string}>
     */
    public function paginas(): array
    {
        return [
            'home' => ['titulo' => 'Inicio', 'descripcion' => 'Servicios, contacto y acceso para agendar.'],
            'registro' => ['titulo' => 'Crear cuenta', 'descripcion' => 'Cuenta de cliente para agendar citas, ver los datos de tus mascotas y comprar en la tienda.'],
            'legal.terminos' => ['titulo' => 'Términos y condiciones', 'descripcion' => 'Uso del sitio, citas en línea, tienda y política de devoluciones.'],
            'legal.privacidad' => ['titulo' => 'Aviso de privacidad', 'descripcion' => 'Qué datos personales se tratan, para qué y cómo ejercer tus derechos.'],
        ];
    }

    /**
     * Datos estructurados schema.org de la clínica.
     *
     * El horario se captura como texto libre y schema.org exige un formato fijo,
     * por eso no se incluye aquí (sí en llms.txt y en el pie del sitio).
     *
     * @return array<string, mixed>
     */
    public function datosEstructurados(): array
    {
        $contacto = $this->configuracion->contacto();

        return array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'VeterinaryCare',
            '@id' => route('home').'#clinica',
            'name' => $this->nombre(),
            'description' => $this->descripcion(),
            'url' => route('home'),
            'logo' => asset('favicon.svg'),
            'image' => asset(self::IMAGEN),
            'telephone' => $contacto['telefono'],
            'email' => $contacto['correo'],
            'address' => $contacto['direccion'],
            'sameAs' => $this->redes($contacto),
        ], filled(...));
    }

    /**
     * Medios de contacto capturados, listos para mostrar.
     *
     * @return array<string, string>
     */
    public function contacto(): array
    {
        $contacto = $this->configuracion->contacto();
        $whatsapp = preg_replace('/\D+/', '', (string) $contacto['whatsapp']);

        return array_filter([
            'Teléfono' => $contacto['telefono'],
            'WhatsApp' => $whatsapp !== '' ? 'https://wa.me/'.$whatsapp : null,
            'Correo' => $contacto['correo'],
            'Dirección' => $contacto['direccion'],
            'Horario' => $contacto['horario'],
            'Redes sociales' => implode(', ', $this->redes($contacto)),
        ], filled(...));
    }

    /**
     * Preguntas frecuentes con la misma respuesta que da el asistente a un visitante.
     *
     * @return list<array{pregunta: string, respuesta: string}>
     */
    public function preguntas(): array
    {
        return collect($this->preguntas->entradas(null))
            ->whereIn('id', self::PREGUNTAS)
            ->map(fn (array $entrada): array => [
                'pregunta' => $entrada['pregunta'],
                'respuesta' => implode(' ', $entrada['lineas']),
            ])
            ->values()
            ->all();
    }

    /**
     * Redes sociales con URL http(s) válida.
     *
     * @param  array<string, ?string>  $contacto
     * @return list<string>
     */
    private function redes(array $contacto): array
    {
        return array_values(array_filter(
            [$contacto['facebook_url'], $contacto['instagram_url']],
            fn (?string $url): bool => $url !== null && preg_match('#^https?://#i', $url) === 1,
        ));
    }
}
