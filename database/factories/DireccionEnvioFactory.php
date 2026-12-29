<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Clientes\DireccionEnvio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DireccionEnvio>
 */
class DireccionEnvioFactory extends Factory
{
    protected $model = DireccionEnvio::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'nombre' => 'Farmacia',
            'calle' => fake()->streetName(),
            'numero_exterior' => fake()->buildingNumber(),
            'colonia' => 'Centro',
            'codigo_postal' => fake()->numerify('0####'),
            'ciudad' => fake()->city(),
            'estado' => fake()->randomElement(['Ciudad de México', 'Estado de México', 'Jalisco', 'Nuevo León', 'Puebla']),
            'predeterminada' => true,
        ];
    }
}
