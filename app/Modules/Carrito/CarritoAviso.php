<?php

namespace App\Modules\Carrito;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Recordatorio de carrito abandonado que se mandó a un cliente.
 *
 * @property int $id
 * @property int $user_id
 * @property string $canal correo o whatsapp
 * @property int|null $enviado_por
 * @property Carbon|null $created_at
 */
#[Table('carrito_avisos')]
#[Fillable(['user_id', 'canal', 'enviado_por'])]
class CarritoAviso extends Model
{
    public const UPDATED_AT = null;
}
