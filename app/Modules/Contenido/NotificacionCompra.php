<?php

namespace App\Modules\Contenido;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Aviso de "alguien compró..." que el ecommerce muestra.
 *
 * @property int $id
 * @property string $producto
 * @property string $cliente
 * @property string|null $imagen
 * @property bool $activa
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('notificaciones_compra')]
#[Fillable(['producto', 'cliente', 'imagen', 'activa'])]
class NotificacionCompra extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activa' => 'boolean',
        ];
    }
}
