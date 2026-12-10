<?php

namespace App\Services\Pagos;

use App\Models\PagoEnLinea;

/**
 * Adaptador de dominio para procesar pagos de cada tipo de entidad pagable.
 *
 * Cada procesador declara la clase de entidad que atiende y traduce las
 * transiciones confirmadas de Mercado Pago al estado de ese dominio.
 */
interface ProcesadorPagoEnLinea
{
    public function tipoPagable(): string;

    public function aprobado(PagoEnLinea $pago): void;

    public function rechazado(PagoEnLinea $pago): void;

    public function reembolsado(PagoEnLinea $pago): void;
}
