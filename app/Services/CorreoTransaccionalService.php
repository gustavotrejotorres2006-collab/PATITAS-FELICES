<?php

namespace App\Services;

/**
 * Disponibilidad del envío de correos transaccionales (verificación de correo
 * y recuperación de contraseña de las cuentas de cliente).
 *
 * En producción los correos salen del buzón SMTP de Hostinger configurado con
 * las variables `MAIL_*` del `.env`. Mientras falten, el registro con correo,
 * el reenvío de la verificación y la recuperación de contraseña se desactivan
 * con `MENSAJE_NO_DISPONIBLE` en lugar de fallar o perder los correos.
 */
class CorreoTransaccionalService
{
    /**
     * Aviso que se muestra cuando el envío de correos no está configurado.
     */
    public const MENSAJE_NO_DISPONIBLE = 'El envío de correos de la clínica aún no está configurado, por lo que por ahora no podemos crear cuentas con correo ni enviar enlaces. Usa «Continuar con Google» o comunícate con la clínica.';

    /**
     * Indica si hay un transporte de correo real configurado:
     * - `smtp`: requiere `MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD` y un
     *   `MAIL_FROM_ADDRESS` válido.
     * - `log` y `array`: solo en `local` y en las pruebas, donde los correos se
     *   leen en el log o se inspeccionan en memoria.
     * - Cualquier otro transporte definido en `config/mail.php` (por ejemplo,
     *   `failover`) se considera configurado si tiene un remitente válido.
     */
    public static function disponible(): bool
    {
        $mailer = (string) config('mail.default');

        if (filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) === false) {
            return false;
        }

        return match ($mailer) {
            'smtp' => filled(config('mail.mailers.smtp.host'))
                && filled(config('mail.mailers.smtp.username'))
                && filled(config('mail.mailers.smtp.password')),
            'log', 'array' => app()->environment('local', 'testing'),
            '' => false,
            default => is_array(config('mail.mailers.'.$mailer)),
        };
    }
}
