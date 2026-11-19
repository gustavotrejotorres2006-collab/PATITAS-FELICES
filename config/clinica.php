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

];
