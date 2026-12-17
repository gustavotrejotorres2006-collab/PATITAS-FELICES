<?php

/**
 * Mensajes de validación en español de la duración y el precio del formulario
 * de servicios del portal: cada regla de esos campos muestra un mensaje propio
 * y claro. El alta y la edición comparten `ServicioRequest`, por lo que basta
 * con ejercitar el alta.
 */

use App\Models\Servicio;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Administrador autenticado para las peticiones de la prueba.
 */
function validacionServicioAdministrador(): User
{
    return UserFactory::new()->administrador()->create();
}

/**
 * Datos válidos del formulario de servicio con los cambios indicados.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function validacionServicioDatos(array $cambios = []): array
{
    return array_merge([
        'codigo' => 'CON-01',
        'nombre' => 'Consulta general',
        'duracion_minutos' => 30,
        'precio' => '350.00',
    ], $cambios);
}

dataset('mensajes de duración y precio', [
    'duración vacía' => ['duracion_minutos', '', 'Indica la duración del servicio en minutos.'],
    'duración con decimales' => ['duracion_minutos', '30.5', 'La duración debe ser un número entero de minutos, sin decimales.'],
    'duración con texto' => ['duracion_minutos', 'media hora', 'La duración debe ser un número entero de minutos, sin decimales.'],
    'duración menor que 5' => ['duracion_minutos', 0, 'La duración debe estar entre 5 y 480 minutos (8 horas).'],
    'duración mayor que 480' => ['duracion_minutos', 485, 'La duración debe estar entre 5 y 480 minutos (8 horas).'],
    'duración no múltiplo de 5' => ['duracion_minutos', 32, 'La duración debe ser múltiplo de 5 minutos (por ejemplo, 15, 30 o 45).'],
    'precio vacío' => ['precio', '', 'Indica el precio del servicio; usa 0 si no tiene costo.'],
    'precio con texto' => ['precio', '$1,200', 'El precio debe ser un número, sin el signo de pesos ni separadores de miles.'],
    'precio negativo' => ['precio', '-1', 'El precio no puede ser negativo.'],
    'precio mayor que el máximo' => ['precio', '100000000', 'El precio no puede ser mayor que $99,999,999.99.'],
    'precio con tres decimales' => ['precio', '10.555', 'El precio admite como máximo dos decimales.'],
]);

it('muestra un mensaje claro en el alta de un servicio', function (string $campo, mixed $valor, string $mensaje): void {
    $this->actingAs(validacionServicioAdministrador())
        ->from(route('portal.servicios.create'))
        ->post(route('portal.servicios.store'), validacionServicioDatos([$campo => $valor]))
        ->assertRedirect(route('portal.servicios.create'))
        ->assertSessionHasErrors([$campo => $mensaje]);

    expect(Servicio::withTrashed()->where('codigo', 'CON-01')->exists())->toBeFalse();
})->with('mensajes de duración y precio');
