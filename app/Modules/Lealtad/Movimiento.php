<?php

namespace App\Modules\Lealtad;

use App\Models\User;
use App\Modules\Pedidos\Pedido;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Movimiento del libro de puntos. Los puntos llevan signo; "restantes" es lo
 * que queda sin usar de una acumulación, para gastar primero lo que vence antes.
 *
 * @property int $id
 * @property int $user_id
 * @property int $bolsa_id
 * @property TipoMovimiento $tipo
 * @property EstadoMovimiento $estado
 * @property int $puntos
 * @property int $restantes
 * @property string|null $importe_base
 * @property Carbon|null $vence_el
 * @property int|null $pedido_id
 * @property int|null $canje_id
 * @property int|null $regla_id
 * @property int|null $campana_id
 * @property int|null $movimiento_origen_id
 * @property array<int, mixed>|null $asignaciones
 * @property string|null $notas
 * @property int|null $creado_por
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_movimientos')]
#[Fillable(['user_id', 'bolsa_id', 'tipo', 'estado', 'puntos', 'restantes', 'importe_base', 'vence_el', 'pedido_id', 'canje_id', 'regla_id', 'campana_id', 'movimiento_origen_id', 'asignaciones', 'notas', 'creado_por'])]
class Movimiento extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimiento::class,
            'estado' => EstadoMovimiento::class,
            'puntos' => 'integer',
            'restantes' => 'integer',
            'importe_base' => 'decimal:2',
            'vence_el' => 'date',
            'asignaciones' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Bolsa, $this>
     */
    public function bolsa(): BelongsTo
    {
        return $this->belongsTo(Bolsa::class);
    }

    /**
     * @return BelongsTo<Pedido, $this>
     */
    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    /**
     * @return BelongsTo<Canje, $this>
     */
    public function canje(): BelongsTo
    {
        return $this->belongsTo(Canje::class);
    }

    /**
     * @return BelongsTo<Campana, $this>
     */
    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class);
    }

    /**
     * @return BelongsTo<Regla, $this>
     */
    public function regla(): BelongsTo
    {
        return $this->belongsTo(Regla::class);
    }
}
