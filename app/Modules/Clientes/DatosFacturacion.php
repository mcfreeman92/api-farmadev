<?php

namespace App\Modules\Clientes;

use App\Models\User;
use Database\Factories\DatosFacturacionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Datos fiscales mexicanos para facturar (RFC, régimen fiscal, uso de CFDI).
 *
 * @property int $id
 * @property int $user_id
 * @property string $rfc
 * @property string $razon_social
 * @property string $regimen_fiscal
 * @property string $uso_cfdi
 * @property string|null $calle
 * @property string|null $numero_exterior
 * @property string|null $numero_interior
 * @property string|null $colonia
 * @property string $codigo_postal
 * @property string|null $ciudad
 * @property string|null $estado
 * @property bool $predeterminada
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('datos_facturacion')]
#[Fillable([
    'user_id', 'rfc', 'razon_social', 'regimen_fiscal', 'uso_cfdi', 'calle', 'numero_exterior',
    'numero_interior', 'colonia', 'codigo_postal', 'ciudad', 'estado', 'predeterminada',
])]
#[UseFactory(DatosFacturacionFactory::class)]
class DatosFacturacion extends Model
{
    /** @use HasFactory<DatosFacturacionFactory> */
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
            'rfc', 'razon_social', 'regimen_fiscal', 'uso_cfdi', 'calle', 'numero_exterior',
            'numero_interior', 'colonia', 'codigo_postal', 'ciudad', 'estado',
        ]);
    }
}
