<?php

namespace App\Modules\Pedidos;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Calificación que el cliente da a un pedido entregado (1 a 5 estrellas).
 *
 * @property int $id
 * @property int $pedido_id
 * @property int $user_id
 * @property int $estrellas
 * @property string|null $comentario
 * @property string|null $respuesta
 * @property int|null $respondido_por
 * @property Carbon|null $respondido_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('pedido_calificaciones')]
#[Fillable(['pedido_id', 'user_id', 'estrellas', 'comentario', 'respuesta', 'respondido_por', 'respondido_en'])]
class Calificacion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['estrellas' => 'integer', 'respondido_en' => 'datetime'];
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
