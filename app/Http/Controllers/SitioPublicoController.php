<?php

namespace App\Http\Controllers;

use App\Services\SitioPublicoService;
use Illuminate\Http\Response;

/** Archivos con los que buscadores y herramientas de IA descubren el sitio público. */
class SitioPublicoController extends Controller
{
    public function __construct(private SitioPublicoService $sitio) {}

    public function sitemap(): Response
    {
        return response()
            ->view('public.sitemap', ['paginas' => $this->sitio->paginas()])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** Resumen en Markdown según https://llmstxt.org. */
    public function llms(): Response
    {
        $lineas = [
            '# '.$this->sitio->nombre(),
            '',
            '> '.$this->sitio->descripcion(),
            '',
            'Los pedidos de la tienda se recogen en la clínica. Las citas y la tienda requieren una cuenta de cliente.',
            '',
            '## Servicios',
            '',
            '- Consulta veterinaria: revisión y explicación de los siguientes pasos.',
            '- Vacunas y desparasitación, según la especie y la edad de la mascota.',
            '- Cuidados diarios: alimentación, higiene y señales que conviene vigilar.',
            '',
            '## Contacto',
            '',
            ...$this->lista($this->sitio->contacto() ?: ['Datos de contacto' => route('home').'#contacto']),
            '',
            '## Preguntas frecuentes',
            '',
        ];

        foreach ($this->sitio->preguntas() as $pregunta) {
            array_push($lineas, '### '.$pregunta['pregunta'], '', $pregunta['respuesta'], '');
        }

        array_push($lineas, '## Páginas', '');

        foreach ($this->sitio->paginas() as $ruta => $pagina) {
            $lineas[] = "- [{$pagina['titulo']}](".route($ruta)."): {$pagina['descripcion']}";
        }

        return response(implode("\n", $lineas)."\n")->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    /**
     * @param  array<string, string>  $datos
     * @return list<string>
     */
    private function lista(array $datos): array
    {
        // En una sola línea: la dirección y el horario admiten saltos de línea.
        return array_map(
            fn (string $etiqueta, string $valor): string => "- {$etiqueta}: ".str($valor)->squish(),
            array_keys($datos),
            $datos,
        );
    }
}
