<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\EstadoCliente;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cliente>
 */
class ClienteFactory extends Factory
{
    protected $model = Cliente::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->cliente(),
            'numero' => fake()->unique()->numerify('C-#####'),
            'apellidos' => fake()->lastName().' '.fake()->lastName(),
            'nombre_farmacia' => 'Farmacia '.fake()->lastName(),
            'rfc' => strtoupper(fake()->bothify('????######???')),
            'celular' => fake()->numerify('55########'),
            'estado' => EstadoCliente::Aprobado,
            'aprobado_en' => now(),
        ];
    }

    public function pendiente(): static
    {
        return $this->state(fn () => [
            'estado' => EstadoCliente::Pendiente,
            'aprobado_en' => null,
        ]);
    }
}
