<?php

namespace App\Modules\Lealtad;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Cambio de estado de un canje y quién lo hizo.
 *
 * @property int $id
 * @property int $canje_id
 * @property string|null $estado_anterior
 * @property string $estado_nuevo
 * @property int|null $user_id
 * @property string|null $notas
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_canje_historial')]
#[Fillable(['canje_id', 'estado_anterior', 'estado_nuevo', 'user_id', 'notas'])]
class CanjeHistorial extends Model
{
    /**
     * @return BelongsTo<Canje, $this>
     */
    public function canje(): BelongsTo
    {
        return $this->belongsTo(Canje::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
