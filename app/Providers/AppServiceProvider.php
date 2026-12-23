<?php

namespace App\Providers;

use App\Models\User;
use App\Services\BusquedaTexto;
use App\Services\Pagos\AnticipoCitaPagoProcessor;
use App\Services\Pagos\MercadoPagoClient;
use App\Services\Pagos\PagoEnLineaService;
use App\Services\Pagos\PedidoPagoProcessor;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Pdo\Sqlite;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(AnticipoCitaPagoProcessor::class);
        $this->app->singleton(PedidoPagoProcessor::class);
        $this->app->tag([
            AnticipoCitaPagoProcessor::class,
            PedidoPagoProcessor::class,
        ], 'pagos.en_linea.procesadores');

        $this->app->bind(PagoEnLineaService::class, function (Application $app): PagoEnLineaService {
            return new PagoEnLineaService(
                $app->make(MercadoPagoClient::class),
                $app->tagged('pagos.en_linea.procesadores'),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureLazyLoadingDetection();
        $this->configureHttpsInProduction();
        $this->configureDevCommands();
        $this->configurePasswordDefaults();
        $this->configureRouteBindings();
        $this->configureCorreosDeCuenta();
        $this->configureBusquedaSqlite();

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->string('email')->lower()->toString();

            return [
                Limit::perMinute(5)->by(
                    'email-ip:'.Str::transliterate($email.'|'.$request->ip()),
                ),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });

        $this->configurePortalRateLimiters();
        $this->configureCuentaClienteRateLimiters();
    }

    /**
     * Limitadores del registro y la recuperación de cuentas de cliente. Cada
     * petición que envía un correo consume la cuota diaria del buzón SMTP de
     * Hostinger, así que se frena el bombardeo de correos a terceros:
     *
     * - `registro`: crear una cuenta con correo, 3/min, 10/h y 30/día por IP.
     * - `recuperar-contrasena`: solicitar el enlace, por correo 3/min, 5/h y
     *   10/día, y por IP 10/min, 30/h y 100/día (el broker además exige 60 s
     *   entre enlaces de una misma cuenta).
     * - `restablecer-contrasena`: enviar la contraseña nueva con el token,
     *   5/min por IP.
     * - `verificacion-correo`: abrir el enlace firmado, 6/min por cuenta.
     * - `reenvio-verificacion`: reenviar el enlace, 1/min y 5/h por cuenta y
     *   20/h por IP.
     * - `cliente-acceso`: vincular o desvincular Google, que piden la
     *   contraseña, 5/min y 20/h por cuenta.
     * - `google-conflicto`: resolver el conflicto de correo al entrar con
     *   Google (admite una contraseña), 5/min y 20/h por IP.
     */
    private function configureCuentaClienteRateLimiters(): void
    {
        RateLimiter::for('registro', function (Request $request): array {
            return [
                Limit::perMinute(3)->by('registro|'.$request->ip()),
                Limit::perHour(10)->by('registro-hora|'.$request->ip()),
                Limit::perDay(30)->by('registro-dia|'.$request->ip()),
            ];
        });

        RateLimiter::for('recuperar-contrasena', function (Request $request): array {
            $correo = Str::transliterate($request->string('email')->lower()->trim()->toString());

            return [
                Limit::perMinute(3)->by('recuperar-contrasena|'.$correo),
                Limit::perHour(5)->by('recuperar-contrasena-hora|'.$correo),
                Limit::perDay(10)->by('recuperar-contrasena-dia|'.$correo),
                Limit::perMinute(10)->by('recuperar-contrasena-ip|'.$request->ip()),
                Limit::perHour(30)->by('recuperar-contrasena-ip-hora|'.$request->ip()),
                Limit::perDay(100)->by('recuperar-contrasena-ip-dia|'.$request->ip()),
            ];
        });

        RateLimiter::for('restablecer-contrasena', function (Request $request): Limit {
            return Limit::perMinute(5)->by('restablecer-contrasena|'.$request->ip());
        });

        RateLimiter::for('cliente-acceso', function (Request $request): array {
            $cuenta = (string) ($request->user()?->id ?? $request->ip());

            return [
                Limit::perMinute(5)->by('cliente-acceso|'.$cuenta),
                Limit::perHour(20)->by('cliente-acceso-hora|'.$cuenta),
            ];
        });

        RateLimiter::for('google-conflicto', function (Request $request): array {
            return [
                Limit::perMinute(5)->by('google-conflicto|'.$request->ip()),
                Limit::perHour(20)->by('google-conflicto-hora|'.$request->ip()),
            ];
        });

        RateLimiter::for('verificacion-correo', function (Request $request): Limit {
            return Limit::perMinute(6)->by('verificacion-correo|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('reenvio-verificacion', function (Request $request): array {
            $cuenta = (string) ($request->user()?->id ?? $request->ip());

            return [
                Limit::perMinute(1)->by('reenvio-verificacion|'.$cuenta),
                Limit::perHour(5)->by('reenvio-verificacion-hora|'.$cuenta),
                Limit::perHour(20)->by('reenvio-verificacion-ip|'.$request->ip()),
            ];
        });
    }

    /**
     * Correos de verificación de correo y de restablecimiento de contraseña
     * en español. Los enlaces los arma Laravel: firmado y temporal para la
     * verificación (`verification.verify`) y `password.reset` solo con el
     * token: el correo no viaja en la URL (no queda en historiales, registros
     * del servidor ni cabeceras `Referer`) y el cliente lo escribe en el formulario.
     */
    /**
     * Registra en cada conexión SQLite la función que normaliza texto para la
     * búsqueda insensible a acentos y mayúsculas (`BusquedaTexto`). MariaDB y
     * MySQL no la necesitan: lo resuelve la colación `utf8mb4_unicode_ci`.
     *
     * Se registra justo antes de la primera consulta de cada PDO (y de nuevo si
     * la conexión se reabre), sin abrir la conexión durante el arranque: así
     * comandos como `package:discover` funcionan aunque no exista la base.
     */
    private function configureBusquedaSqlite(): void
    {
        Event::listen(function (ConnectionEstablished $event): void {
            $conexion = $event->connection;

            if ($conexion->getDriverName() !== 'sqlite') {
                return;
            }

            $normalizar = fn (mixed $valor): ?string => $valor === null ? null : BusquedaTexto::normalizar((string) $valor);
            $pdoRegistrado = null;

            $conexion->beforeExecuting(function () use ($conexion, $normalizar, &$pdoRegistrado): void {
                $pdo = $conexion->getPdo();

                if ($pdo === $pdoRegistrado || ! $pdo instanceof Sqlite) {
                    return;
                }

                $pdo->createFunction(BusquedaTexto::FUNCION_SQLITE, $normalizar, 1, Sqlite::DETERMINISTIC);
                $pdoRegistrado = $pdo;
            });
        });
    }

    private function configureCorreosDeCuenta(): void
    {
        VerifyEmail::toMailUsing(fn (object $notifiable, string $url): MailMessage => (new MailMessage)
            ->subject('Verifica tu correo en '.config('app.name'))
            ->greeting('¡Hola!')
            ->line('Gracias por crear tu cuenta. Para empezar a agendar citas y comprar en la tienda, confirma tu correo electrónico.')
            ->action('Verificar mi correo', $url)
            ->line('El enlace vence en '.config('auth.verification.expire', 60).' minutos. Si no creaste esta cuenta, ignora este mensaje.')
            ->salutation('Saludos, '.config('app.name')));

        ResetPassword::toMailUsing(fn (object $notifiable, string $token): MailMessage => (new MailMessage)
            ->subject('Restablece tu contraseña de '.config('app.name'))
            ->greeting('¡Hola!')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta.')
            ->action('Restablecer contraseña', route('password.reset', ['token' => $token]))
            ->line('El enlace vence en '.config('auth.passwords.'.config('auth.defaults.passwords').'.expire').' minutos. Si no lo solicitaste, ignora este mensaje: tu contraseña no cambiará.')
            ->salutation('Saludos, '.config('app.name')));
    }

    /**
     * Define los limitadores con nombre del portal, cada uno con su propio contador.
     *
     * Los middleware `throttle:N,1` sin nombre identifican al usuario
     * autenticado solo por su id, de modo que todas las rutas que los usan
     * comparten contador: consultar la pantalla de vinculación agotaba el cupo
     * de las escrituras. Con un prefijo propio en cada clave, cada grupo de
     * rutas lleva su cuenta por usuario (o por IP si no hay sesión).
     *
     * - `agenda-clientes`: JSON de búsqueda de propietarios y de las mascotas
     *   de un propietario (`portal.citas.propietarios.*`), 60/min.
     * - `agenda-horarios`: JSON de horarios disponibles
     *   (`portal.citas.horarios-disponibles`), 30/min. Tiene cupo propio porque
     *   cada consulta evalúa la agenda completa del día del profesional.
     * - `vinculacion-consulta`: pantalla de vinculación, 30/min.
     * - `vinculacion-escritura`: vincular y deshacer una vinculación, 10/min.
     * - `fusion-consulta`: pantallas de fusión de propietarios y mascotas
     *   (búsqueda de duplicados y vista previa), 30/min.
     * - `fusion-escritura`: ejecutar una fusión (irreversible), 5/min.
     * - `comercial-escritura`: escrituras de caja (abrir, movimientos, cerrar) y
     *   registro de ventas, 30/min. Cupo holgado para un mostrador con mucha
     *   actividad, pero que frena el envío automatizado de formularios.
     * - `login-google`: inicio de sesión con Google de los clientes (redirección
     *   a Google y callback, `auth.google.*`), 10/min por IP: las rutas son de
     *   invitado, por lo que no hay usuario con el que contar.
     * - `cliente-escritura`: escrituras del portal de clientes (alta de la
     *   ficha propia, alta de mascotas y solicitud de vinculación,
     *   `cliente.*.store` y `cliente.vinculacion.solicitar`), 10/min.
     * - `cliente-pago`: crear citas en línea, iniciar pagos y cancelar citas,
     *   5/min por cuenta.
     * - `cliente-pago-retorno`: regreso desde Checkout Pro
     *   (`cliente.pagos.retorno`), 20/min por cuenta. Tiene cupo propio para
     *   que el retorno legítimo (que puede recargarse o repetirse con cada
     *   intento de pago) no agote el de `cliente-pago`, pero frena el sondeo
     *   automatizado de referencias externas.
     * - `mp-webhook`: notificaciones firmadas de Mercado Pago, 120/min por IP.
     */
    private function configurePortalRateLimiters(): void
    {
        RateLimiter::for('login-google', function (Request $request): Limit {
            return Limit::perMinute(10)->by('login-google|'.$request->ip());
        });

        RateLimiter::for('agenda-clientes', function (Request $request): Limit {
            return Limit::perMinute(60)->by('agenda-clientes|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('agenda-horarios', function (Request $request): Limit {
            return Limit::perMinute(30)->by('agenda-horarios|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('vinculacion-consulta', function (Request $request): Limit {
            return Limit::perMinute(30)->by('vinculacion-consulta|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('vinculacion-escritura', function (Request $request): Limit {
            return Limit::perMinute(10)->by('vinculacion-escritura|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('fusion-consulta', function (Request $request): Limit {
            return Limit::perMinute(30)->by('fusion-consulta|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('fusion-escritura', function (Request $request): Limit {
            return Limit::perMinute(5)->by('fusion-escritura|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('cliente-escritura', function (Request $request): Limit {
            return Limit::perMinute(10)->by('cliente-escritura|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('cliente-pago', function (Request $request): Limit {
            return Limit::perMinute(5)->by('cliente-pago|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('cliente-pago-retorno', function (Request $request): Limit {
            return Limit::perMinute(20)->by('cliente-pago-retorno|'.($request->user()?->id ?? $request->ip()));
        });

        RateLimiter::for('mp-webhook', function (Request $request): Limit {
            return Limit::perMinute(120)->by('mp-webhook|'.$request->ip());
        });

        RateLimiter::for('comercial-escritura', function (Request $request): Limit {
            return Limit::perMinute(30)->by('comercial-escritura|'.($request->user()?->id ?? $request->ip()));
        });
    }

    /**
     * Regla por defecto de las contraseñas (`Password::defaults()`), usada por
     * la gestión de usuarios, la cuenta del profesional y
     * `app:create-administrator`: mínimo de 12 caracteres y máximo de 72, el
     * límite de bcrypt (los caracteres posteriores se ignorarían al cifrar).
     */
    private function configurePasswordDefaults(): void
    {
        Password::defaults(fn (): Password => Password::min(12)->max(72));
    }

    /**
     * Binding explícito y GLOBAL del parámetro de ruta `{usuario}`: en todas
     * las rutas que lo declaren solo resuelve cuentas del personal
     * (`User::personal()`), de modo que una cuenta de Propietario (o un id
     * inexistente) responde 404 antes de validar la petición o de llegar al
     * controlador.
     *
     * Hoy lo usan únicamente `portal.usuarios.edit`, `portal.usuarios.update`
     * y `portal.usuarios.estado`. Una ruta que necesite resolver cualquier
     * cuenta (incluidas las de Propietario) debe usar otro nombre de
     * parámetro: así lo hace `portal.cuentas-cliente.estado` con `{cuenta}`,
     * cuyo servicio rechaza con 404 las cuentas que no son de Propietario.
     */
    private function configureRouteBindings(): void
    {
        Route::bind('usuario', fn (string $valor): User => User::query()
            ->personal()
            ->whereKey($valor)
            ->firstOrFail());
    }

    /**
     * En producción, todas las URL generadas (`route()`, `url()`, `asset()`)
     * usan `https`, aunque la petición llegue al servidor por HTTP desde la
     * CDN. En los demás entornos se respeta el esquema de la petición.
     */
    private function configureHttpsInProduction(): void
    {
        URL::forceHttps($this->app->isProduction());
    }

    /**
     * Excluye el proceso de cola (`queue:listen`) de `php artisan dev`.
     *
     * La aplicación no despacha trabajos ni define clases `ShouldQueue`, y
     * `queue:listen` arranca el framework completo cada pocos segundos, lo que
     * consume CPU y memoria en desarrollo sin aportar nada. La lista de
     * exclusiones solo se consulta al ejecutar `dev`/`dev:list`, por lo que
     * declararla en `boot()` es efectiva. Si en el futuro se usan colas, debe
     * eliminarse esta llamada.
     */
    private function configureDevCommands(): void
    {
        DevCommands::except('queue');
    }

    /**
     * Activa la detección de cargas diferidas (N+1) fuera de producción.
     *
     * - Pruebas automatizadas: se lanza `LazyLoadingViolationException` para que
     *   la prueba falle y el N+1 se detecte antes de llegar a producción.
     * - Resto de entornos no productivos (`local`): se registra un
     *   `Log::warning` con la clase del modelo y el nombre de la relación, sin
     *   atributos ni datos personales, y la relación se carga de forma diferida
     *   para no romper pantallas que las pruebas no cubren.
     * - Producción: la detección queda desactivada y no hay coste adicional.
     *
     * Igual que el manejador por defecto del framework, se ignoran los modelos
     * sin persistir o recién creados, donde la carga diferida no es un N+1.
     */
    private function configureLazyLoadingDetection(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation): void {
            if (! $model->exists || $model->wasRecentlyCreated) {
                return;
            }

            if ($this->app->runningUnitTests()) {
                throw new LazyLoadingViolationException($model, $relation);
            }

            Log::warning('Carga diferida de relación detectada.', [
                'modelo' => $model::class,
                'relacion' => $relation,
            ]);
        });
    }
}
