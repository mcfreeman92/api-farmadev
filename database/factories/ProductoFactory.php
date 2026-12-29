<?php

namespace Database\Factories;

use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    protected $model = Producto::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $nombre = fake()->randomElement(['Paracetamol', 'Ibuprofeno', 'Naproxeno', 'Amoxicilina', 'Loratadina', 'Omeprazol', 'Metformina', 'Losartán', 'Cetirizina', 'Ciprofloxacino', 'Diclofenaco', 'Ranitidina', 'Enalapril', 'Atorvastatina', 'Clonazepam', 'Salbutamol', 'Prednisona', 'Ketorolaco', 'Butilhioscina', 'Dexametasona']).' '.fake()->randomElement([10, 20, 30, 100, 250, 500]).' mg';

        return [
            'sku' => strtoupper(fake()->unique()->bothify('??-#####')),
            'codigo_barras' => fake()->ean13(),
            'slug' => Str::slug($nombre).'-'.fake()->unique()->numberBetween(1, 999999),
            'nombre' => $nombre,
            'descripcion_corta' => fake()->sentence(),
            'laboratorio_id' => Laboratorio::factory(),
            'presentacion' => fake()->randomElement(['Caja con 10 tabletas', 'Frasco 120 ml', 'Caja con 20 cápsulas']),
            'piezas_por_caja' => fake()->randomElement([12, 24, 48]),
            'iva_tasa' => fake()->randomElement(['0.00', '16.00']),
            'costo' => fake()->randomFloat(2, 10, 200),
            'venta_maxima_diaria' => 0,
            'activo' => true,
        ];
    }

    public function conIva(): static
    {
        return $this->state(fn () => ['iva_tasa' => '16.00']);
    }

    public function sinIva(): static
    {
        return $this->state(fn () => ['iva_tasa' => '0.00']);
    }
}
