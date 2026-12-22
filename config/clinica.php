<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Operación las 24 horas
    |--------------------------------------------------------------------------
    |
    | Indica si la clínica atiende de forma continua. Cuando está activo, la
    | validación de jornada de `DisponibilidadAgendaService` permite
    | intervalos que cruzan la medianoche: el intervalo se divide por día
    | natural y cada tramo debe caber en una franja activa de su propio día
    | de la semana. Una franja que termina a las 23:59 se considera abierta
    | hasta las 24:00 para poder enlazarla con la franja del día siguiente.
    |
    | Cuando está inactivo, cada intervalo debe iniciar y terminar el mismo
    | día dentro de una única franja del profesional.
    |
    */

    'opera_24_horas' => (bool) env('CLINICA_24_HORAS', false),

    /*
    |--------------------------------------------------------------------------
    | Identidad y contacto públicos
    |--------------------------------------------------------------------------
    |
    | Datos que las vistas públicas muestran al visitante. Una variable vacía
    | o ausente se normaliza a `null` para que la vista omita ese dato en
    | lugar de mostrar un valor en blanco. El WhatsApp se guarda solo con
    | dígitos (código de país incluido), el formato que exige `wa.me`.
    |
    */

    'nombre' => env('CLINICA_NOMBRE', 'Patitas Felices') ?: 'Patitas Felices',

    'contacto' => [
        'telefono' => env('CLINICA_TELEFONO') ?: null,
        'whatsapp' => preg_replace('/\D+/', '', (string) env('CLINICA_WHATSAPP')) ?: null,
        'correo' => env('CLINICA_CORREO') ?: null,
        'direccion' => env('CLINICA_DIRECCION') ?: null,
        'horario' => env('CLINICA_HORARIO') ?: null,
    ],

    'redes' => [
        'facebook' => env('CLINICA_FACEBOOK_URL') ?: null,
        'instagram' => env('CLINICA_INSTAGRAM_URL') ?: null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Devoluciones
    |--------------------------------------------------------------------------
    |
    | Días naturales, contados desde la fecha de la venta, durante los que se
    | admite una devolución. Pasado el plazo, la venta ya no se puede
    | devolver. Un valor menor que 1 se normaliza a 1.
    |
    */

    'devoluciones' => [
        'plazo_dias' => max(1, (int) env('CLINICA_PLAZO_DEVOLUCION_DIAS', 30)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Citas en línea
    |--------------------------------------------------------------------------
    |
    | Citas futuras abiertas (pendientes o confirmadas) que un cliente puede
    | tener para agendar otra desde su portal. No limita al personal. Un valor
    | menor que 1 se normaliza a 1.
    |
    */

    'citas_en_linea' => [
        'maximo_abiertas' => max(1, (int) env('CLINICA_MAX_CITAS_ABIERTAS', 3)),
    ],

    /*
    | Las citas nuevas no llevan anticipo. Esta ventana solo aplica a los
    | anticipos pagados antes: reembolso si se cancela con esta anticipación.
    */
    'anticipo' => [
        'horas_reembolso' => (int) env('CLINICA_ANTICIPO_HORAS_REEMBOLSO', 24),
    ],

];
