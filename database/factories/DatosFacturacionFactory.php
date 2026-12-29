<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Clientes\DatosFacturacion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DatosFacturacion>
 */
class DatosFacturacionFactory extends Factory
{
    protected $model = DatosFacturacion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'rfc' => strtoupper(fake()->bothify('???######???')),
            'razon_social' => fake()->company(),
            'regimen_fiscal' => '601',
            'uso_cfdi' => 'G01',
            'codigo_postal' => fake()->numerify('0####'),
            'predeterminada' => true,
        ];
    }
}
