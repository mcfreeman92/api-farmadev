<?php

namespace App\Modules\Lealtad;

use App\Modules\Pedidos\Pedido;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Un pedido que lealtad ya tomó en cuenta, haya dado puntos o no.
 *
 * @property int $id
 * @property int $pedido_id
 * @property Carbon $registrado_en
 * @property bool $requiere_revision Pagado sin un cobro verificado: decide un administrador.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_pedidos')]
#[Fillable(['pedido_id', 'registrado_en', 'requiere_revision'])]
class PedidoRevisado extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'registrado_en' => 'datetime',
            'requiere_revision' => 'boolean',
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
