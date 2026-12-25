# Manual técnico — Patitas Felices

## Requisitos

- PHP 8.4 con las extensiones mbstring, intl, pdo y bcmath.
- Composer 2, Node.js 24 y npm, Git.
- SQLite para desarrollo o MariaDB 11 para un entorno como el de producción.

## Instalación local

```powershell
git clone <direccion-del-repositorio> patitas-felices
cd patitas-felices
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate
php artisan storage:link
npm install
npm run build
php artisan serve
```

En Linux o macOS se usa `cp` en lugar de `copy`.

## Datos iniciales

```powershell
php artisan app:create-administrator
php artisan catalogo-inicial:cargar
```

Solo para demostraciones: `php artisan datos-ejemplo:cargar --salida=ruta/privada/credenciales.txt` y `php artisan datos-demostracion:cargar`. El archivo de credenciales se guarda fuera del repositorio y se borra cuando deja de usarse.

## Pruebas y formato

```powershell
php artisan test --compact
vendor/bin/pint --dirty
```

## Estructura

| Carpeta | Contenido |
|---|---|
| `app/Http/Controllers` | Reciben las peticiones |
| `app/Http/Requests` | Validan las entradas |
| `app/Services` | Reglas de negocio y transacciones |
| `app/Models` | Modelos Eloquent |
| `resources/views` | Vistas Blade |
| `database/migrations` | Esquema de la base de datos |
| `tests` | Pruebas con Pest |

## Variables de entorno principales

Ningún valor secreto se guarda en Git.

| Variable | Uso |
|---|---|
| `APP_URL`, `APP_ENV`, `APP_DEBUG` | Dirección y modo; en producción la depuración va apagada |
| `APP_KEY` | Clave de cifrado de cada instalación |
| `DB_*` | Base de datos |
| `MAIL_*` | Buzón SMTP de la clínica; si está configurado, se exige verificar el correo y se envían los enlaces de recuperación |
| `GOOGLE_CLIENT_*` | Inicio de sesión con Google |
| `MERCADOPAGO_*` | Cobro en línea y firma de webhooks |
| `CLINICA_NOMBRE` y contacto | Datos visibles en el sitio |
| `CLINICA_24_HORAS` | La clínica opera todo el día |
| `CLINICA_MAX_CITAS_ABIERTAS` | Citas abiertas por cliente en línea (3) |
| `CLINICA_PLAZO_DEVOLUCION_DIAS` | Plazo de devoluciones (30) |
| `SESSION_*` | Duración y seguridad de la sesión |

## Publicación

1. Subir los cambios a `main`.
2. GitHub Actions compila y ejecuta las pruebas.
3. Si pasan, genera la rama `deploy` sin dependencias de desarrollo.
4. El alojamiento toma esa rama y en el servidor se ejecutan las migraciones y la optimización.

Las migraciones se aplican solas al publicar: respalda la base antes de subir un cambio de esquema.

## Respaldo y mantenimiento

- Respaldar la base de datos y, aparte, los archivos subidos (fotografías).
- Revisar los registros diarios, que se conservan 14 días.
- Liberar, cuando haga falta, las reservas vencidas de la tienda con su comando de consola.

## Problemas frecuentes

| Problema | Qué revisar |
|---|---|
| No cargan los estilos | Compilar los recursos o el servidor de Vite |
| Error 419 | La sesión venció; recargar la página |
| No llegan correos | Buzón SMTP y sus variables |
| Pedido pendiente después de pagar | Webhook de órdenes en Mercado Pago |
| No aparecen horarios | Horario del profesional, bloqueos y duración del servicio |
| No se puede cobrar | Abrir la caja del usuario |
| El sitio no se actualizó | Resultado de las pruebas en GitHub Actions |
