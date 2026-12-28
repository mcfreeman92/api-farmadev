<?php

namespace App\Modules\Pagos;

use App\Modules\Pedidos\Pedido;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un intento de cobro en una pasarela. La referencia externa es única por
 * pasarela para no registrar dos veces el mismo cobro.
 *
 * @property int $id
 * @property int $pedido_id
 * @property Pasarela $pasarela
 * @property string|null $referencia_externa
 * @property EstadoTransaccion $estado
 * @property string $monto
 * @property string $moneda
 * @property array<string, mixed>|null $respuesta
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('pagos')]
#[Fillable(['pedido_id', 'pasarela', 'referencia_externa', 'estado', 'monto', 'moneda', 'respuesta'])]
class Pago extends Model
{
    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'estado' => 'pendiente',
        'moneda' => 'MXN',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pasarela' => Pasarela::class,
            'estado' => EstadoTransaccion::class,
            'monto' => 'decimal:2',
            'respuesta' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }
}
