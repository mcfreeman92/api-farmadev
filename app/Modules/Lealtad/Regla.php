<?php

namespace App\Modules\Lealtad;

use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Producto;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Cómo se ganan puntos: importe con IVA / pesos por punto x multiplicador (regla 14).
 *
 * @property int $id
 * @property int $bolsa_id
 * @property int|null $campana_id
 * @property string $nombre
 * @property string $pesos_por_punto
 * @property string $monto_minimo
 * @property string $multiplicador
 * @property int|null $maximo_por_pedido
 * @property AlcanceRegla $alcance
 * @property int $dias_vigencia_puntos
 * @property int $prioridad
 * @property Carbon $inicia_el
 * @property Carbon $termina_el
 * @property bool $activa
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('lealtad_reglas')]
#[Fillable(['bolsa_id', 'campana_id', 'nombre', 'pesos_por_punto', 'monto_minimo', 'multiplicador', 'maximo_por_pedido', 'alcance', 'dias_vigencia_puntos', 'prioridad', 'inicia_el', 'termina_el', 'activa'])]
class Regla extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pesos_por_punto' => 'decimal:2',
            'monto_minimo' => 'decimal:2',
            'multiplicador' => 'decimal:2',
            'maximo_por_pedido' => 'integer',
            'alcance' => AlcanceRegla::class,
            'dias_vigencia_puntos' => 'integer',
            'prioridad' => 'integer',
            'inicia_el' => 'date',
            'termina_el' => 'date',
            'activa' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Bolsa, $this>
     */
    public function bolsa(): BelongsTo
    {
        return $this->belongsTo(Bolsa::class);
    }

    /**
     * @return BelongsTo<Campana, $this>
     */
    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class);
    }

    /**
     * @return BelongsToMany<Producto, $this>
     */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'lealtad_regla_producto', 'regla_id');
    }

    /**
     * @return BelongsToMany<Categoria, $this>
     */
    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(Categoria::class, 'lealtad_regla_categoria', 'regla_id');
    }

    /**
     * @return BelongsToMany<Sucursal, $this>
     */
    public function sucursales(): BelongsToMany
    {
        return $this->belongsToMany(Sucursal::class, 'lealtad_regla_sucursal', 'regla_id');
    }
}
