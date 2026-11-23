<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureLazyLoadingDetection();
        $this->configureDevCommands();

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->string('email')->lower()->toString();

            return [
                Limit::perMinute(5)->by(
                    'email-ip:'.Str::transliterate($email.'|'.$request->ip()),
                ),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ];
        });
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
