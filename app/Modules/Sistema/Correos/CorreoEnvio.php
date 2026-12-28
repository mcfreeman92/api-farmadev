<?php

namespace App\Modules\Sistema\Correos;

use App\Models\User;
use App\Modules\Pedidos\Pedido;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Registro de un correo enviado y su resultado.
 *
 * @property int $id
 * @property string $destinatario
 * @property int|null $user_id
 * @property string $tipo
 * @property int|null $pedido_id
 * @property string|null $asunto
 * @property string $estado
 * @property string|null $tipo_error
 * @property string|null $error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('correo_envios')]
#[Fillable(['destinatario', 'user_id', 'tipo', 'pedido_id', 'asunto', 'estado', 'tipo_error', 'error'])]
class CorreoEnvio extends Model
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }
}
