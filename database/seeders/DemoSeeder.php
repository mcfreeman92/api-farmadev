<?php

namespace Database\Seeders;

use App\Models\User;
use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\PrincipioActivo;
use App\Modules\Catalogo\Producto;
use App\Modules\Clientes\Cliente;
use App\Modules\Clientes\DatosFacturacion;
use App\Modules\Clientes\DireccionEnvio;
use App\Modules\Clientes\EstadoCliente;
use App\Modules\Clientes\Ruta;
use App\Modules\Contenido\Aviso;
use App\Modules\Contenido\BarraPromocion;
use App\Modules\Contenido\Slider;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\Regla;
use App\Modules\Pagos\MetodoPago;
use App\Modules\Pedidos\EstadoEnvio;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Precios\Precio;
use App\Modules\Precios\Promocion;
use App\Modules\Precios\TipoPromocion;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Datos de prueba realistas de una distribuidora farmacéutica: catálogo,
 * precios por sucursal, los tres tipos de promoción, clientes con sus
 * direcciones, pedidos, contenido y lealtad. Solo fuera de producción.
 */
class DemoSeeder extends Seeder
{
    /**
     * Nombre, principio activo, presentación, laboratorio, categoría, tasa de IVA, precio base.
     *
     * @var list<array{0: string, 1: string|null, 2: string, 3: string, 4: string, 5: string, 6: float}>
     */
    private const PRODUCTOS = [
        ['Paracetamol 500 mg', 'Paracetamol', 'Caja con 10 tabletas', 'Genéricos del Centro', 'Analgésicos', '0.00', 18.50],
        ['Paracetamol 750 mg', 'Paracetamol', 'Caja con 20 tabletas', 'Genéricos del Centro', 'Analgésicos', '0.00', 34.00],
        ['Ibuprofeno 400 mg', 'Ibuprofeno', 'Caja con 10 tabletas', 'Farmacéutica Norte', 'Analgésicos', '0.00', 22.00],
        ['Naproxeno 250 mg', 'Naproxeno', 'Caja con 30 tabletas', 'Farmacéutica Norte', 'Analgésicos', '0.00', 41.00],
        ['Amoxicilina 500 mg', 'Amoxicilina', 'Caja con 12 cápsulas', 'Laboratorios Altamira', 'Antibióticos', '0.00', 58.00],
        ['Azitromicina 500 mg', 'Azitromicina', 'Caja con 3 tabletas', 'Laboratorios Altamira', 'Antibióticos', '0.00', 96.00],
        ['Ciprofloxacino 500 mg', 'Ciprofloxacino', 'Caja con 14 tabletas', 'Laboratorios Altamira', 'Antibióticos', '0.00', 74.00],
        ['Loratadina 10 mg', 'Loratadina', 'Caja con 10 tabletas', 'Genéricos del Centro', 'Antialérgicos', '0.00', 25.00],
        ['Cetirizina 10 mg', 'Cetirizina', 'Caja con 10 tabletas', 'Farmacéutica Norte', 'Antialérgicos', '0.00', 29.00],
        ['Omeprazol 20 mg', 'Omeprazol', 'Caja con 14 cápsulas', 'Genéricos del Centro', 'Gastrointestinal', '0.00', 32.00],
        ['Loperamida 2 mg', 'Loperamida', 'Caja con 12 tabletas', 'Farmacéutica Norte', 'Gastrointestinal', '0.00', 27.50],
        ['Metformina 850 mg', 'Metformina', 'Caja con 30 tabletas', 'Salud Integral', 'Crónicos', '0.00', 39.00],
        ['Losartán 50 mg', 'Losartán', 'Caja con 30 tabletas', 'Salud Integral', 'Crónicos', '0.00', 48.00],
        ['Antigripal día y noche', 'Paracetamol', 'Caja con 12 tabletas', 'Farmacéutica Norte', 'Antigripales', '0.00', 64.00],
        ['Jarabe para la tos 120 ml', 'Dextrometorfano', 'Frasco 120 ml', 'Salud Integral', 'Antigripales', '0.00', 71.00],
        ['Vitamina C 1 g efervescente', 'Ácido ascórbico', 'Tubo con 10 tabletas', 'Nutrivida', 'Vitaminas', '16.00', 55.00],
        ['Complejo B inyectable', null, 'Caja con 3 ampolletas', 'Nutrivida', 'Vitaminas', '16.00', 89.00],
        ['Gasas estériles 10x10', null, 'Paquete con 10', 'Material Médico MX', 'Material de curación', '16.00', 24.00],
        ['Alcohol etílico 500 ml', null, 'Botella 500 ml', 'Material Médico MX', 'Material de curación', '16.00', 38.00],
        ['Venda elástica 10 cm', null, 'Pieza', 'Material Médico MX', 'Material de curación', '16.00', 21.00],
        ['Crema hidratante 200 ml', null, 'Tubo 200 ml', 'Dermacuidado', 'Dermatología', '16.00', 118.00],
        ['Protector solar FPS 50', null, 'Frasco 120 ml', 'Dermacuidado', 'Dermatología', '16.00', 189.00],
        ['Suero oral sabor coco', null, 'Botella 625 ml', 'Salud Integral', 'Gastrointestinal', '0.00', 26.00],
        ['Termómetro digital', null, 'Pieza', 'Material Médico MX', 'Material de curación', '16.00', 79.00],
    ];

    public function run(): void
    {
        $sucursales = collect(['Matriz', 'Sucursal Norte', 'Sucursal Sur'])
            ->map(fn (string $nombre) => Sucursal::firstOrCreate(['nombre' => $nombre]));

        $laboratorios = [];
        $categorias = [];
        $principios = [];

        foreach (self::PRODUCTOS as $i => [$nombre, $principio, $presentacion, $laboratorio, $categoria, $iva, $precioBase]) {
            $laboratorios[$laboratorio] ??= Laboratorio::firstOrCreate(['nombre' => $laboratorio]);
            $categorias[$categoria] ??= Categoria::firstOrCreate(['nombre' => $categoria], ['orden' => count($categorias)]);

            $producto = Producto::firstOrCreate(['sku' => sprintf('FD-%05d', $i + 1)], [
                'slug' => Str::slug($nombre),
                'nombre' => $nombre,
                'descripcion_corta' => "{$nombre}, {$presentacion}.",
                'laboratorio_id' => $laboratorios[$laboratorio]->id,
                'presentacion' => $presentacion,
                'piezas_por_caja' => 24,
                'iva_tasa' => $iva,
                'costo' => round($precioBase * 0.7, 2),
                'venta_maxima_diaria' => $i % 6 === 0 ? 10 : 0,
                'temporada' => $categoria === 'Antigripales',
                'remate' => $i === 20,
            ]);

            $producto->categorias()->syncWithoutDetaching([$categorias[$categoria]->id]);

            if ($principio !== null) {
                $principios[$principio] ??= PrincipioActivo::firstOrCreate(['nombre' => $principio]);
                $producto->principiosActivos()->syncWithoutDetaching([$principios[$principio]->id => ['orden' => 1]]);
            }

            foreach ($sucursales as $n => $sucursal) {
                // Cada sucursal tiene su precio; la Sur no maneja material de curación (precio nulo, regla 8).
                $sinPrecio = $sucursal->nombre === 'Sucursal Sur' && $categoria === 'Material de curación';

                Precio::updateOrCreate(
                    ['producto_id' => $producto->id, 'sucursal_id' => $sucursal->id],
                    [
                        'precio' => $sinPrecio ? null : round($precioBase * (1 + $n * 0.03), 2),
                        'existencia' => ($i * 37 + $n * 11) % 400,
                    ],
                );
            }
        }

        $this->promociones($sucursales->first());
        $clientes = $this->clientes($sucursales->all());
        $this->pedidos($clientes);
        $this->contenido();
        $this->lealtad(Laboratorio::where('nombre', 'Genéricos del Centro')->firstOrFail());
    }

    private function promociones(Sucursal $matriz): void
    {
        $producto = fn (string $sku) => Producto::where('sku', $sku)->firstOrFail();

        Promocion::firstOrCreate(['nombre' => '10% en Paracetamol 500 mg'], [
            'tipo' => TipoPromocion::Normal, 'producto_id' => $producto('FD-00001')->id,
            'descuento' => 10, 'jerarquia' => 1,
            'inicia_el' => now()->startOfMonth(), 'termina_el' => now()->endOfMonth(),
        ]);

        // Escalones de volumen en la misma jerarquía.
        foreach ([[6, 5], [12, 8]] as [$piezas, $descuento]) {
            Promocion::firstOrCreate(['nombre' => "{$descuento}% llevando {$piezas} Ibuprofeno"], [
                'tipo' => TipoPromocion::Volumen, 'producto_id' => $producto('FD-00003')->id,
                'descuento' => $descuento, 'cantidad_minima' => $piezas, 'jerarquia' => 2,
                'inicia_el' => now()->startOfMonth(), 'termina_el' => now()->endOfMonth(),
            ]);
        }

        Promocion::firstOrCreate(['nombre' => '3x2 en Loratadina (Matriz)'], [
            'tipo' => TipoPromocion::AxB, 'producto_id' => $producto('FD-00008')->id, 'sucursal_id' => $matriz->id,
            'cantidad_minima' => 3, 'piezas_lleva' => 3, 'piezas_paga' => 2, 'jerarquia' => 3,
            'inicia_el' => now()->startOfMonth(), 'termina_el' => now()->endOfMonth(),
        ]);
    }

    /**
     * @param  array<int, Sucursal>  $sucursales
     * @return list<User>
     */
    private function clientes(array $sucursales): array
    {
        $clientes = [];

        foreach ($sucursales as $n => $sucursal) {
            $ruta = Ruta::firstOrCreate(['nombre' => "Ruta {$sucursal->nombre}"], ['sucursal_id' => $sucursal->id]);

            foreach ([1, 2] as $k) {
                $correo = "farmacia{$n}{$k}@example.com";
                $user = User::where('email', $correo)->first()
                    ?? User::factory()->cliente()->enSucursal($sucursal)->create([
                        'name' => fake()->firstName(),
                        'email' => $correo,
                    ]);

                Cliente::firstOrCreate(['user_id' => $user->id], [
                    'numero' => sprintf('C-%03d%02d', $n + 1, $k),
                    'apellidos' => fake()->lastName().' '.fake()->lastName(),
                    'nombre_farmacia' => 'Farmacia '.fake()->lastName(),
                    'celular' => fake()->numerify('55########'),
                    'ruta_id' => $ruta->id,
                    'estado' => $k === 2 && $n === 2 ? EstadoCliente::Pendiente : EstadoCliente::Aprobado,
                    'aprobado_en' => $k === 2 && $n === 2 ? null : now(),
                ]);

                if (! $user->direccionesEnvio()->exists()) {
                    DireccionEnvio::factory()->for($user)->create();
                    DatosFacturacion::factory()->for($user)->create();
                }

                $clientes[] = $user;
            }
        }

        return $clientes;
    }

    /**
     * @param  list<User>  $clientes
     */
    private function pedidos(array $clientes): void
    {
        $pagado = EstadoPago::where('clave', EstadoPago::PAGADO)->firstOrFail();
        $pendientePago = EstadoPago::where('clave', EstadoPago::PENDIENTE)->firstOrFail();
        $envio = EstadoEnvio::where('clave', EstadoEnvio::PENDIENTE)->firstOrFail();

        foreach ($clientes as $n => $cliente) {
            $folio = sprintf('P-DEMO-%04d', $n + 1);

            if (Pedido::where('folio', $folio)->exists() || $cliente->sucursal_id === null) {
                continue;
            }

            $precios = Precio::with('producto')
                ->where('sucursal_id', $cliente->sucursal_id)
                ->whereNotNull('precio')
                ->inRandomOrder()
                ->limit(3)
                ->get();

            $lineas = $precios->map(function (Precio $precio) {
                $producto = $precio->producto;
                $cantidad = fake()->numberBetween(1, 6);
                $subtotal = round((float) $precio->precio * $cantidad, 2);
                $iva = round($subtotal * (float) $producto->iva_tasa / 100, 2);

                return [
                    'producto_id' => $producto->id,
                    'sku' => $producto->sku,
                    'nombre' => $producto->nombre,
                    'cantidad' => $cantidad,
                    'precio_unitario' => $precio->precio,
                    'iva_tasa' => $producto->iva_tasa,
                    'subtotal' => $subtotal,
                    'iva' => $iva,
                    'total' => round($subtotal + $iva, 2),
                    'costo_unitario' => $producto->costo,
                ];
            });

            $direccion = $cliente->direccionesEnvio()->first();

            $pedido = Pedido::create([
                'folio' => $folio,
                'user_id' => $cliente->id,
                'sucursal_id' => $cliente->sucursal_id,
                'capturado_por' => $cliente->id,
                'forma_pago' => 'transferencia',
                'estado_pago_id' => $n % 2 === 0 ? $pagado->id : $pendientePago->id,
                'estado_envio_id' => $envio->id,
                'subtotal' => $lineas->sum('subtotal'),
                'iva' => $lineas->sum('iva'),
                'total' => $lineas->sum('total'),
                'direccion_envio_id' => $direccion?->id,
                'direccion_envio' => $direccion?->copia(),
            ]);

            $pedido->lineas()->createMany($lineas->all());
        }
    }

    private function contenido(): void
    {
        foreach (['Transferencia bancaria', 'PayPal', 'Tarjeta (OpenPay)'] as $orden => $nombre) {
            MetodoPago::firstOrCreate(['nombre' => $nombre], ['orden' => $orden]);
        }

        Slider::firstOrCreate(['titulo' => 'Temporada de frío'], ['imagen' => 'sliders/temporada-frio.jpg', 'tipo' => 'temporada']);
        Aviso::firstOrCreate(['imagen' => 'avisos/horario-fin-de-anio.jpg']);
        BarraPromocion::firstOrCreate(['texto' => 'Envío sin costo en pedidos mayores a $3,000'], ['cuenta_hasta' => now()->endOfMonth()]);
    }

    private function lealtad(Laboratorio $laboratorio): void
    {
        $general = Bolsa::firstOrCreate(['nombre' => 'Puntos Farmadev'], ['tipo' => 'general']);
        Bolsa::firstOrCreate(['nombre' => "Puntos {$laboratorio->nombre}"], ['tipo' => 'laboratorio', 'laboratorio_id' => $laboratorio->id]);

        Regla::firstOrCreate(['nombre' => '1 punto por cada $100'], [
            'bolsa_id' => $general->id, 'pesos_por_punto' => 100,
            'inicia_el' => now()->startOfYear(), 'termina_el' => now()->endOfYear(),
        ]);

        Premio::firstOrCreate(['nombre' => 'Báscula digital'], ['bolsa_id' => $general->id, 'puntos' => 500, 'categoria' => 'Equipo médico']);
    }
}
