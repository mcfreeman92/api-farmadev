<?php

namespace Database\Factories;

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Precio;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Precio>
 */
class PrecioFactory extends Factory
{
    protected $model = Precio::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'producto_id' => Producto::factory(),
            'sucursal_id' => Sucursal::factory(),
            'precio' => fake()->randomFloat(2, 20, 600),
            'existencia' => fake()->numberBetween(0, 500),
        ];
    }
}
