<?php

namespace App\Modules\Pedidos;

use App\Models\User;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Pedido que hay que facturar. Se crea sola cuando se paga un pedido que
 * pidió factura, o cuando el cliente la pide después.
 *
 * @property int $id
 * @property int $pedido_id
 * @property int $user_id
 * @property int|null $sucursal_id
 * @property string $estado pendiente, emitida o rechazada
 * @property array<string, mixed>|null $datos_facturacion
 * @property string|null $notas_cliente
 * @property string|null $respuesta
 * @property string|null $folio_fiscal
 * @property string|null $archivo_pdf
 * @property string|null $archivo_xml
 * @property int|null $atendida_por
 * @property Carbon|null $atendida_en
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('solicitudes_factura')]
#[Fillable(['pedido_id', 'user_id', 'sucursal_id', 'estado', 'datos_facturacion', 'notas_cliente', 'respuesta', 'folio_fiscal', 'archivo_pdf', 'archivo_xml', 'atendida_por', 'atendida_en'])]
class SolicitudFactura extends Model
{
    public const ESTADOS = ['pendiente' => 'Pendiente', 'emitida' => 'Emitida', 'rechazada' => 'Rechazada'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['datos_facturacion' => 'array', 'atendida_en' => 'datetime'];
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

    /**
     * @return BelongsTo<Sucursal, $this>
     */
    public function sucursal(): BelongsTo
    {
        return $this->belongsTo(Sucursal::class);
    }
}
