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

    /**
     * Atiende un contracargo (`charged_back`): el tarjetahabiente desconoció
     * el cargo y Mercado Pago retiró el dinero. El procesador no revierte
     * operaciones por sí mismo; deja constancia para la conciliación.
     */
    public function contracargo(PagoEnLinea $pago): void;
}
