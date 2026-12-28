<?php

namespace Database\Factories;

use App\Modules\Catalogo\Categoria;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Categoria>
 */
class CategoriaFactory extends Factory
{
    protected $model = Categoria::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => ucfirst(fake()->unique()->word()),
            'orden' => fake()->numberBetween(0, 20),
            'activa' => true,
        ];
    }
}
