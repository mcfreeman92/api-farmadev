<?php

namespace Database\Factories;

use App\Modules\Catalogo\Laboratorio;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Laboratorio>
 */
class LaboratorioFactory extends Factory
{
    protected $model = Laboratorio::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Laboratorios '.fake()->unique()->lastName(),
            'activo' => true,
        ];
    }
}
