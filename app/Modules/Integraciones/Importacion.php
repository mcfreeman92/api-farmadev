<?php

namespace App\Modules\Integraciones;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una corrida de importación: cuándo, quién la pidió y qué pasó.
 *
 * @property int $id
 * @property string $origen
 * @property EstadoImportacion $estado
 * @property int|null $user_id
 * @property array<string, int>|null $cuenta
 * @property list<array{codigo: string, mensaje: string}>|null $errores
 * @property string|null $mensaje
 * @property Carbon|null $termino_en
 * @property Carbon|null $created_at
 */
#[Table('importaciones')]
#[Fillable(['origen', 'estado', 'user_id', 'cuenta', 'errores', 'mensaje', 'termino_en'])]
class Importacion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estado' => EstadoImportacion::class,
            'cuenta' => 'array',
            'errores' => 'array',
            'termino_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
