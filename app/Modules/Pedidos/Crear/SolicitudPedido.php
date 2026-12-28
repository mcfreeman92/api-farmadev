<?php

namespace App\Modules\Pedidos\Crear;

use App\Models\User;
use App\Modules\Pedidos\TipoComprobante;
use App\Modules\Pedidos\TipoEntrega;

/**
 * Lo que hace falta para crear un pedido, venga de la API legado, de la v2
 * o del panel.
 */
final readonly class SolicitudPedido
{
    /**
     * @param  array<int, int>  $cantidades  producto_id => piezas
     * @param  array<string, mixed>  $datosLegado
     */
    public function __construct(
        public User $cliente,
        public array $cantidades,
        public TipoEntrega $tipoEntrega = TipoEntrega::Recogida,
        public TipoComprobante $tipoComprobante = TipoComprobante::Factura,
        public ?string $formaPago = null,
        public ?int $direccionEnvioId = null,
        public ?int $datosFacturacionId = null,
        public ?string $notas = null,
        public ?User $capturadoPor = null,
        public string $canal = 'legado',
        public ?string $folio = null,
        public ?string $claveIdempotencia = null,
        public bool $exigirDireccion = false,
        public array $datosLegado = [],
    ) {}
}
