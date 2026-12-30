<?php

namespace App\Modules\Pedidos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Catálogo de estados de pago (regla 10). Solo lo cambian la pasarela o el panel.
 *
 * @property int $id
 * @property string $clave
 * @property string $nombre
 * @property list<string>|null $alias
 * @property int $orden
 * @property bool $final
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('estados_pago')]
#[Fillable(['clave', 'nombre', 'alias', 'orden', 'final'])]
class EstadoPago extends Model
{
    public const PENDIENTE = 'pendiente';

    public const PAGADO = 'pagado';

    /** Estados con los que un pedido ya no cuenta como compra del cliente. */
    public const SIN_COMPRA = ['cancelado', 'rechazado'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['alias' => 'array', 'final' => 'boolean', 'orden' => 'integer'];
    }
}
