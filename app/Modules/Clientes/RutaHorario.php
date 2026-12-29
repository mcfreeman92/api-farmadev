<?php

namespace App\Modules\Clientes;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Día de reparto de una ruta: hasta qué hora se toman pedidos y en qué
 * horario se entregan. Día 1 es lunes y 7 domingo.
 *
 * @property int $id
 * @property int $ruta_id
 * @property int $dia
 * @property string|null $hora_corte
 * @property string|null $entrega_desde
 * @property string|null $entrega_hasta
 * @property string|null $nota
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('ruta_horarios')]
#[Fillable(['ruta_id', 'dia', 'hora_corte', 'entrega_desde', 'entrega_hasta', 'nota'])]
class RutaHorario extends Model
{
    public const DIAS = [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'];

    /**
     * @return BelongsTo<Ruta, $this>
     */
    public function ruta(): BelongsTo
    {
        return $this->belongsTo(Ruta::class);
    }
}
