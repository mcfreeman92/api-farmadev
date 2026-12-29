<?php

namespace App\Modules\Clientes;

use App\Models\User;
use Database\Factories\DireccionEnvioFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string|null $nombre
 * @property string $calle
 * @property string|null $numero_exterior
 * @property string|null $numero_interior
 * @property string|null $colonia
 * @property string $codigo_postal
 * @property string $ciudad
 * @property string $estado
 * @property string|null $referencias
 * @property bool $predeterminada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('direcciones_envio')]
#[Fillable([
    'user_id', 'nombre', 'calle', 'numero_exterior', 'numero_interior', 'colonia',
    'codigo_postal', 'ciudad', 'estado', 'referencias', 'predeterminada',
])]
#[UseFactory(DireccionEnvioFactory::class)]
class DireccionEnvio extends Model
{
    /** @use HasFactory<DireccionEnvioFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['predeterminada' => 'boolean'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Copia que se guarda en el pedido.
     *
     * @return array<string, mixed>
     */
    public function copia(): array
    {
        return $this->only([
            'nombre', 'calle', 'numero_exterior', 'numero_interior', 'colonia',
            'codigo_postal', 'ciudad', 'estado', 'referencias',
        ]);
    }
}
