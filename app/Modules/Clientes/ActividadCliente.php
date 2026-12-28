<?php

namespace App\Modules\Clientes;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Última señal de vida de un cliente: en qué plataforma y pantalla está.
 *
 * @property int $id
 * @property int $user_id
 * @property string $plataforma
 * @property string|null $pantalla
 * @property Carbon $visto_en
 */
#[Table('actividad_clientes')]
#[Fillable(['user_id', 'plataforma', 'pantalla', 'visto_en'])]
class ActividadCliente extends Model
{
    public $timestamps = false;

    /** Minutos sin señal para dejar de contarlo como conectado. */
    public const MINUTOS_CONECTADO = 5;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['visto_en' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
