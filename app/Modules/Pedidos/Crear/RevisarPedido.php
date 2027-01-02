<?php

namespace App\Modules\Pedidos\Crear;

use App\Models\User;
use App\Modules\Carrito\Disponibilidad;
use App\Modules\Catalogo\Producto;
use App\Modules\Clientes\DatosFacturacion;
use App\Modules\Clientes\DireccionEnvio;
use App\Modules\Pedidos\Http\Middleware\ExigirQuePuedeComprar;
use App\Modules\Pedidos\Reglas\ReglasDeCompra;
use App\Modules\Pedidos\TipoEntrega;
use App\Modules\Precios\MotorPrecios;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Revisa y cotiza un pedido sin guardarlo. La usan la cotización del
 * checkout y la creación del pedido, así que las dos dan lo mismo.
 *
 * Reglas: 6 (venta máxima diaria), 8 (sin precio en la sucursal se rechaza
 * y se avisa), 9 (no se aparta existencia, solo se revisa), 11 (el cliente
 * compra solo en su sucursal) y las reglas de compra del panel.
 */
final class RevisarPedido
{
    public function __construct(
        private readonly MotorPrecios $motor,
        private readonly Disponibilidad $disponibilidad,
        private readonly ReglasDeCompra $reglas,
    ) {}

    /**
     * Revisa y cotiza; al primer problema lanza el error.
     *
     * @return list<Renglon>
     *
     * @throws ErrorDePedido
     */
    public function __invoke(SolicitudPedido $solicitud): array
    {
        $revision = $this->revisar($solicitud);

        if (! $revision->sePuedeComprar()) {
            throw $revision->problemas[0];
        }

        return $revision->renglonesCotizados();
    }

    /**
     * Revisa todo y junta los problemas en vez de parar en el primero. Solo
     * lanza error si el cliente no puede comprar o no mandó productos.
     *
     * @throws ErrorDePedido
     */
    public function revisar(SolicitudPedido $solicitud): Revision
    {
        $cliente = $solicitud->cliente;

        if (! $cliente->puedeComprar() || $solicitud->capturadoPor?->puedeComprar() === false) {
            throw new ErrorDePedido('solo-consulta', ExigirQuePuedeComprar::MENSAJE);
        }

        if (! $cliente->puedeEntrarAlEcommerce() || $cliente->sucursal_id === null) {
            throw new ErrorDePedido('cliente-sin-acceso', 'Tu cuenta no puede hacer pedidos. Contacta a tu sucursal.');
        }

        $cantidades = array_filter($solicitud->cantidades, fn (int $cantidad) => $cantidad > 0);

        if ($cantidades === []) {
            throw new ErrorDePedido('sin-productos', 'Faltan datos para completar la compra');
        }

        $problemas = $this->revisarDirecciones($solicitud);
        $productos = $this->productos($cliente, array_keys($cantidades));
        $faltantes = array_values(array_diff(array_keys($cantidades), $productos->modelKeys()));

        if ($faltantes !== []) {
            $problemas[] = new ErrorDePedido('producto-no-existe', 'No se encuentran algunos de los productos en el sistema.', ['productos' => $faltantes]);
        }

        $sinPrecio = $productos->filter(fn (Producto $p) => ! $p->precioEnSucursal instanceof Precio || $p->precioEnSucursal->precio === null);

        if ($sinPrecio->isNotEmpty()) {
            $problemas[] = new ErrorDePedido(
                'sin-precio',
                'Estos productos no tienen precio en tu sucursal: '.$sinPrecio->pluck('nombre')->implode(', ').'.',
                ['productos' => array_values(array_map('intval', $sinPrecio->modelKeys()))],
            );
        }

        /** @var array<int, string> $nombres */
        $nombres = $productos->pluck('nombre', 'id')->all();
        $deReglas = $this->reglas->revisar($cliente, array_intersect_key($cantidades, $nombres), $nombres);
        $renglones = [];

        foreach ($productos as $producto) {
            $cantidad = $cantidades[$producto->id];
            $precio = $producto->precioEnSucursal;

            if (! $precio instanceof Precio || $precio->precio === null) {
                $renglones[] = new RenglonRevisado($producto, $cantidad, null, new ErrorDePedido(
                    'sin-precio',
                    $producto->nombre.' no tiene precio en tu sucursal.',
                    ['producto' => $producto->id],
                ));

                continue;
            }

            $problema = $this->revisarDisponibilidad($cliente, $producto, $cantidad);
            $renglones[] = new RenglonRevisado(
                $producto,
                $cantidad,
                $this->motor->cotizar($producto, $precio, $cantidad, $producto->promociones),
                $problema ?? $this->primeroDe($deReglas, $producto->id),
            );

            if ($problema !== null) {
                $problemas[] = $problema;
            }
        }

        array_push($problemas, ...$deReglas);
        $minimo = $this->reglas->compraMinima($cliente);
        $total = (new Revision($renglones, [], $minimo))->totales()['total'];

        if ($bajoMinimo = $this->reglas->problemaDeMinimo($cliente, $total)) {
            $problemas[] = $bajoMinimo;
        }

        return new Revision($renglones, $problemas, $minimo);
    }

    /**
     * @param  list<ErrorDePedido>  $problemas
     */
    private function primeroDe(array $problemas, int $producto): ?ErrorDePedido
    {
        foreach ($problemas as $problema) {
            if (in_array($producto, (array) ($problema->detalles['productos'] ?? []), true)) {
                return $problema;
            }
        }

        return null;
    }

    private function revisarDisponibilidad(User $cliente, Producto $producto, int $cantidad): ?ErrorDePedido
    {
        $existencia = $this->disponibilidad->existencia($producto, (int) $cliente->sucursal_id);

        if ($existencia < $cantidad) {
            return new ErrorDePedido(
                'sin-existencia',
                'No hay suficiente existencia de '.$producto->nombre.'. Disponibles: '.max(0, $existencia).'.',
                ['producto' => $producto->id, 'disponible' => max(0, $existencia)],
            );
        }

        $maximo = $this->disponibilidad->maximoDelProducto($cliente, $producto, contarCarrito: false);

        if ($cantidad > $maximo) {
            return new ErrorDePedido(
                'limite-diario',
                'Ya alcanzó el límite permitido hoy para el producto: '.$producto->nombre.'. Puede llevar '.$maximo.'.',
                ['producto' => $producto->id, 'disponible' => $maximo],
            );
        }

        return null;
    }

    /**
     * @return list<ErrorDePedido>
     */
    private function revisarDirecciones(SolicitudPedido $solicitud): array
    {
        $cliente = $solicitud->cliente;
        $problemas = [];

        if ($solicitud->direccionEnvioId !== null
            && ! DireccionEnvio::query()->where('user_id', $cliente->id)->whereKey($solicitud->direccionEnvioId)->exists()) {
            $problemas[] = new ErrorDePedido('direccion-invalida', 'La dirección de envío no es tuya.');
        }

        if ($solicitud->datosFacturacionId !== null
            && ! DatosFacturacion::query()->where('user_id', $cliente->id)->whereKey($solicitud->datosFacturacionId)->exists()) {
            $problemas[] = new ErrorDePedido('facturacion-invalida', 'Los datos fiscales no son tuyos.');
        }

        if ($solicitud->exigirDireccion && $solicitud->tipoEntrega === TipoEntrega::Envio && $solicitud->direccionEnvioId === null) {
            $problemas[] = new ErrorDePedido('direccion-requerida', 'Elige una dirección de envío.');
        }

        return $problemas;
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Producto>
     */
    private function productos(User $cliente, array $ids): Collection
    {
        $sucursal = (int) $cliente->sucursal_id;

        return Producto::query()
            ->whereKey($ids)
            ->where('activo', true)
            ->with([
                'laboratorio',
                'categorias',
                'principiosActivos',
                'precioEnSucursal' => fn (HasOne $q) => $q->where('sucursal_id', $sucursal),
                'promociones' => fn (HasMany $q) => Promocion::limitarAVigentes($q, $sucursal),
            ])
            ->orderBy('id')
            ->get();
    }
}
