<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Pedidos\EstadoEnvio;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Los estados de pago y envío salen del catálogo, así que la base debe
 * tener los catálogos cargados (BaseSeeder).
 *
 * @extends Factory<Pedido>
 */
class PedidoFactory extends Factory
{
    protected $model = Pedido::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->randomFloat(2, 200, 5000);
        $iva = round($subtotal * 0.16, 2);

        return [
            'folio' => fake()->unique()->bothify('P-########'),
            'user_id' => User::factory()->cliente(),
            'sucursal_id' => Sucursal::factory(),
            'forma_pago' => 'transferencia',
            'estado_pago_id' => fn () => EstadoPago::query()->where('clave', EstadoPago::PENDIENTE)->value('id'),
            'estado_envio_id' => fn () => EstadoEnvio::query()->where('clave', EstadoEnvio::PENDIENTE)->value('id'),
            'subtotal' => $subtotal,
            'descuento' => 0,
            'iva' => $iva,
            'total' => round($subtotal + $iva, 2),
        ];
    }
}
