<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InicioController extends Controller
{
    /**
     * Muestra la página de inicio del portal de propietarios (provisional
     * hasta que la fase 3 incorpore su propio layout).
     */
    public function __invoke(Request $request): View
    {
        return view('cliente.inicio', [
            'usuario' => $request->user(),
        ]);
    }
}
