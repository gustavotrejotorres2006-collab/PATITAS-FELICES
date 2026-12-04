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

# Hostinger ejecuta `composer install` justo después del pull: se espera a que
# termine para no regenerar las cachés con el autoloader a medio escribir.
while pgrep -u "$(id -u)" -f "composer" > /dev/null; do
    if [ "$esperado" -ge "$ESPERA_MAXIMA_SEGUNDOS" ]; then
        echo "composer install sigue en ejecución tras $ESPERA_MAXIMA_SEGUNDOS s." >&2
        exit 1
    fi
    sleep "$INTERVALO_SEGUNDOS"
    esperado=$((esperado + INTERVALO_SEGUNDOS))
done

echo "Desplegado $SHA_ESPERADO; ejecutando migraciones y cachés."
"$PHP" artisan migrate --force --no-interaction --no-ansi
"$PHP" artisan optimize --no-interaction --no-ansi
echo "Post-despliegue completado."
