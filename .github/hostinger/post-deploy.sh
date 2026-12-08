#!/bin/bash
#
# Post-despliegue de clinicaveterinaria.uptex.com.mx (Hostinger).
#
# Se instala en el servidor como ~/patitas-felices/post-deploy.sh y es el
# comando forzado (`command="..."` en ~/.ssh/authorized_keys) de la llave que
# usa GitHub Actions: esa llave no puede abrir una terminal ni ejecutar otra
# cosa. Solo trabaja dentro de public_html de este sitio.
#
# Recibe por SSH el SHA del commit publicado en la rama `deploy`, espera a que
# Hostinger lo despliegue (pull + composer install) y después ejecuta las
# migraciones pendientes y regenera las cachés de producción.

set -euo pipefail

SITIO="$HOME/domains/clinicaveterinaria.uptex.com.mx/public_html"
PHP="/opt/alt/php84/usr/bin/php"
ESPERA_MAXIMA_SEGUNDOS=600
INTERVALO_SEGUNDOS=10

SHA_ESPERADO="${SSH_ORIGINAL_COMMAND:-}"

if [[ ! "$SHA_ESPERADO" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Uso: enviar como comando el SHA completo (40 caracteres hexadecimales) del commit de deploy." >&2
    exit 2
fi

cd "$SITIO"

# Un solo post-despliegue a la vez.
mkdir -p "$HOME/patitas-felices"
exec 9> "$HOME/patitas-felices/post-deploy.lock"
flock --timeout "$ESPERA_MAXIMA_SEGUNDOS" 9

esperado=0
until [ "$(git rev-parse HEAD)" = "$SHA_ESPERADO" ]; do
    if [ "$esperado" -ge "$ESPERA_MAXIMA_SEGUNDOS" ]; then
        echo "Hostinger no desplegó $SHA_ESPERADO en $ESPERA_MAXIMA_SEGUNDOS s (HEAD actual: $(git rev-parse HEAD))." >&2
        exit 1
    fi
    sleep "$INTERVALO_SEGUNDOS"
    esperado=$((esperado + INTERVALO_SEGUNDOS))
done

# Hostinger ejecuta `composer install` después del pull, pero puede tardar en
# arrancarlo: se exige no ver ningún proceso de Composer durante
# CHEQUEOS_SIN_COMPOSER intervalos seguidos, para no ejecutar artisan con el
# autoloader a medio escribir.
CHEQUEOS_SIN_COMPOSER=3
sin_composer=0
while [ "$sin_composer" -lt "$CHEQUEOS_SIN_COMPOSER" ]; do
    if [ "$esperado" -ge "$ESPERA_MAXIMA_SEGUNDOS" ]; then
        echo "composer install sigue en ejecución tras $ESPERA_MAXIMA_SEGUNDOS s." >&2
        exit 1
    fi

    if pgrep -u "$(id -u)" -f "composer" > /dev/null; then
        sin_composer=0
    else
        sin_composer=$((sin_composer + 1))
    fi

    sleep "$INTERVALO_SEGUNDOS"
    esperado=$((esperado + INTERVALO_SEGUNDOS))
done

# PHP del servidor oculta los errores: se envían a stderr para verlos en Actions.
artisan() {
    "$PHP" -d display_errors=stderr artisan "$@" --no-interaction --no-ansi
}

# Ejecuta migraciones y cachés; devuelve el código de error del primer paso que falle.
migrar_y_cachear() {
    artisan migrate --force && artisan optimize
}

echo "Desplegado $SHA_ESPERADO; ejecutando migraciones y cachés."

if ! migrar_y_cachear; then
    echo "Primer intento fallido; se reintenta en 30 s." >&2
    sleep 30
    migrar_y_cachear
fi

echo "Post-despliegue completado."
