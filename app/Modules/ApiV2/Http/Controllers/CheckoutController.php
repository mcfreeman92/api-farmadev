<?php

namespace App\Modules\ApiV2\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\ApiLegado\Http\Middleware\OperarComoCliente;
use App\Modules\ApiV2\Formato;
use App\Modules\ApiV2\Importe;
use App\Modules\ApiV2\Problema;
use App\Modules\Carrito\CarritoItem;
use App\Modules\Pagos\Pasarela;
use App\Modules\Pagos\PasarelasActivas;
use App\Modules\Pedidos\Crear\CrearPedido;
use App\Modules\Pedidos\Crear\RevisarPedido;
use App\Modules\Pedidos\Crear\SolicitudPedido;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\TipoComprobante;
use App\Modules\Pedidos\TipoEntrega;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

final class CheckoutController extends Controller
{
    public function __construct(
        private readonly RevisarPedido $revisar,
        private readonly Formato $formato,
    ) {}

    public function cotizar(Request $request): JsonResponse
    {
        $solicitud = $this->solicitud($request);

        return response()->json($this->formato->cotizacion($this->revisar->revisar($solicitud)));
    }

    public function crear(Request $request, CrearPedido $crear): JsonResponse
    {
        $clave = $request->header('Idempotency-Key');

        if (! is_string($clave) || $clave === '' || strlen($clave) > 80) {
            return Problema::respuesta(400, 'idempotencia-requerida', 'Manda la cabecera Idempotency-Key (máximo 80 caracteres).');
        }

        $cliente = $this->cliente($request);
        $previo = Pedido::query()->where('user_id', $cliente->id)->where('clave_idempotencia', $clave)->first();

        if ($previo instanceof Pedido) {
            return response()->json($this->formato->pedido($previo), 201);
        }

        $request->validate(['total_esperado' => ['required', 'regex:/^\d+(\.\d{1,2})?$/']]);

        return Cache::lock("v2-checkout:{$cliente->id}", 20)->block(10, function () use ($request, $crear, $clave, $cliente) {
            $solicitud = $this->solicitud($request, $clave);
            $revision = $this->revisar->revisar($solicitud);

            if (! $revision->sePuedeComprar()) {
                throw $revision->problemas[0];
            }

            if (Importe::de($revision->totales()['total']) !== Importe::de((string) $request->input('total_esperado'))) {
                return Problema::respuesta(409, 'total-cambio', 'El total cambió desde que lo viste. Revisa la cotización nueva.', extra: [
                    'cotizacion' => $this->formato->cotizacion($revision),
                ]);
            }

            $pedido = $crear($solicitud);

            CarritoItem::query()
                ->where('user_id', $cliente->id)
                ->whereIn('producto_id', array_keys($solicitud->cantidades))
                ->delete();

            return response()->json($this->formato->pedido($pedido), 201);
        });
    }

    private function solicitud(Request $request, ?string $clave = null): SolicitudPedido
    {
        $cliente = $this->cliente($request);
        $datos = $request->validate([
            'tipo_entrega' => ['required', Rule::enum(TipoEntrega::class)],
            'tipo_comprobante' => ['required', Rule::enum(TipoComprobante::class)],
            'forma_pago' => ['required', Rule::in(array_map(fn (Pasarela $p) => $p->value, PasarelasActivas::todas()))],
            'direccion_envio_id' => ['nullable', 'integer', Rule::requiredIf($request->input('tipo_entrega') === TipoEntrega::Envio->value)],
            'datos_facturacion_id' => ['nullable', 'integer', Rule::requiredIf($request->input('tipo_comprobante') === TipoComprobante::Factura->value)],
            'notas' => ['nullable', 'string', 'max:500'],
        ], [
            'forma_pago.in' => 'Esa forma de pago no está disponible.',
            'direccion_envio_id.required' => 'Elige una dirección de envío.',
            'datos_facturacion_id.required' => 'Elige los datos de facturación.',
        ]);

        $cantidades = CarritoItem::query()->where('user_id', $cliente->id)->pluck('cantidad', 'producto_id')
            ->mapWithKeys(fn ($cantidad, $id) => [(int) $id => (int) $cantidad])->all();
        $real = OperarComoCliente::usuarioReal($request);

        return new SolicitudPedido(
            cliente: $cliente,
            cantidades: $cantidades,
            tipoEntrega: TipoEntrega::from($datos['tipo_entrega']),
            tipoComprobante: TipoComprobante::from($datos['tipo_comprobante']),
            formaPago: $datos['forma_pago'],
            direccionEnvioId: isset($datos['direccion_envio_id']) ? (int) $datos['direccion_envio_id'] : null,
            datosFacturacionId: isset($datos['datos_facturacion_id']) ? (int) $datos['datos_facturacion_id'] : null,
            notas: $datos['notas'] ?? null,
            capturadoPor: $real,
            canal: 'v2',
            claveIdempotencia: $clave,
            exigirDireccion: true,
        );
    }

    private function cliente(Request $request): User
    {
        $cliente = $request->user();
        abort_unless($cliente instanceof User, 401);

        return $cliente;
    }
}
