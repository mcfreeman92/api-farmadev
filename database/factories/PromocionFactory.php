<?php

namespace Database\Factories;

use App\Modules\Catalogo\Producto;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Promocion>
 */
class PromocionFactory extends Factory
{
    protected $model = Promocion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Descuento '.fake()->randomElement([5, 10, 15, 20]).'%',
            'tipo' => TipoPromocion::Normal,
            'producto_id' => Producto::factory(),
            'sucursal_id' => null,
            'descuento' => fake()->randomElement([5, 10, 15, 20]),
            'cantidad_minima' => 1,
            'jerarquia' => 1,
            'inicia_el' => now()->subDays(3)->toDateString(),
            'termina_el' => now()->addDays(10)->toDateString(),
        ];
    }

    public function volumen(int $piezas, float $descuento): static
    {
        return $this->state(fn () => [
            'nombre' => "{$descuento}% llevando {$piezas}",
            'tipo' => TipoPromocion::Volumen,
            'cantidad_minima' => $piezas,
            'descuento' => $descuento,
        ]);
    }

    public function axb(int $lleva, int $paga): static
    {
        return $this->state(fn () => [
            'nombre' => "{$lleva}x{$paga}",
            'tipo' => TipoPromocion::AxB,
            'descuento' => 0,
            'cantidad_minima' => $lleva,
            'piezas_lleva' => $lleva,
            'piezas_paga' => $paga,
        ]);
    }

    public function vencida(): static
    {
        return $this->state(fn () => [
            'inicia_el' => now()->subDays(30)->toDateString(),
            'termina_el' => now()->subDay()->toDateString(),
        ]);
    }
}
