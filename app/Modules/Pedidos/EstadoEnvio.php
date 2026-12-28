<?php

namespace App\Modules\Pedidos;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Catálogo de estados de envío (regla 10).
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
#[Table('estados_envio')]
#[Fillable(['clave', 'nombre', 'alias', 'orden', 'final'])]
class EstadoEnvio extends Model
{
    public const PENDIENTE = 'pendiente';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['alias' => 'array', 'final' => 'boolean', 'orden' => 'integer'];
    }
}
