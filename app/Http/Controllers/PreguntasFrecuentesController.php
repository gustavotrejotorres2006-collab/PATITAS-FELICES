<?php

namespace App\Http\Controllers;

use App\Services\PreguntasFrecuentesService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Respuestas del asistente de preguntas frecuentes, como fragmento HTML. */
class PreguntasFrecuentesController extends Controller
{
    public function __invoke(Request $request, PreguntasFrecuentesService $servicio): View
    {
        $preguntas = $servicio->entradas($request->user());

        return view('asistente.respuestas', [
            'preguntas' => $preguntas,
            'respuestas' => [...$preguntas, $servicio->respuestaDesconocida($preguntas)],
        ]);
    }
}
