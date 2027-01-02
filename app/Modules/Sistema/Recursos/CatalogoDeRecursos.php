<?php

namespace App\Modules\Sistema\Recursos;

use App\Modules\Catalogo\Categoria;
use App\Modules\Catalogo\Laboratorio;
use App\Modules\Catalogo\PrincipioActivo;
use App\Modules\Clientes\Ruta;
use App\Modules\Contenido\Aviso;
use App\Modules\Contenido\BannerLogin;
use App\Modules\Contenido\BarraPromocion;
use App\Modules\Contenido\Dispositivo;
use App\Modules\Contenido\NotificacionCompra;
use App\Modules\Contenido\Slider;
use App\Modules\Lealtad\AlcanceRegla;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Campana;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\Regla;
use App\Modules\Lealtad\Servicios\ReglasDeRecursos;
use App\Modules\Modulo;
use App\Modules\Pagos\MetodoPago;
use App\Modules\Precios\ListaPrecio;
use App\Modules\Sucursales\Sucursal;
use Closure;

/**
 * Los catálogos simples del panel. Cada uno es una tabla con un formulario
 * sin lógica propia; lo que tiene reglas de negocio (productos, precios,
 * promociones, pedidos, clientes) tiene su propia pantalla.
 */
final class CatalogoDeRecursos
{
    /** @var array<string, Recurso>|null */
    private ?array $recursos = null;

    public function buscar(string $clave): ?Recurso
    {
        return $this->todos()[$clave] ?? null;
    }

    /**
     * @return array<string, Recurso>
     */
    public function todos(): array
    {
        return $this->recursos ??= collect($this->definir())->keyBy(fn (Recurso $r) => $r->clave)->all();
    }

    /**
     * @return list<Recurso>
     */
    private function definir(): array
    {
        $vigencia = fn () => [
            Campo::fechaHora('inicia_en', 'Se muestra desde'),
            Campo::fechaHora('termina_en', 'Se muestra hasta')->reglas(['after_or_equal:inicia_en']),
        ];

        return [
            (new Recurso('categorias', 'Categoría', 'Categorías', 'Grupos de productos que ve el cliente en la tienda.', Categoria::class, Modulo::Catalogo, [
                Campo::texto('nombre', 'Nombre', 120)->requerido()->enListado(),
                Campo::area('descripcion', 'Descripción', 1000),
                Campo::imagen('imagen', 'Imagen'),
                Campo::entero('orden', 'Orden')->ayuda('Menor número sale primero.')->enListado(),
                Campo::texto('codigo_externo', 'Código del grupo (SAP)', 60)->reglas(['unique:categorias,codigo_externo,{id}'])->ayuda('Liga la categoría con su grupo de artículos en SAP u otro sistema.'),
                Campo::casilla('activa', 'Activa')->enListado(),
            ]))->ordenarPor('orden'),

            (new Recurso('laboratorios', 'Laboratorio', 'Laboratorios', 'Fabricantes de los productos.', Laboratorio::class, Modulo::Catalogo, [
                Campo::texto('nombre', 'Nombre', 150)->requerido()->enListado(),
                Campo::texto('codigo_fabricante', 'Código del fabricante (SAP)', 60)->enListado(),
                Campo::imagen('logo', 'Logo'),
                Campo::casilla('activo', 'Activo')->enListado(),
            ]))->buscarEn(['nombre', 'codigo_fabricante']),

            new Recurso('principios-activos', 'Principio activo', 'Principios activos', 'Sustancias de los productos; el cliente puede buscar por ellas.', PrincipioActivo::class, Modulo::Catalogo, [
                Campo::texto('nombre', 'Nombre', 150)->requerido()->reglas(['unique:principios_activos,nombre,{id}'])->enListado(),
            ]),

            (new Recurso('sucursales', 'Sucursal', 'Sucursales', 'Cada cliente compra solo en su sucursal.', Sucursal::class, Modulo::Sucursales, [
                Campo::texto('nombre', 'Nombre', 150)->requerido()->enListado(),
                Campo::area('descripcion', 'Descripción', 1000),
                Campo::texto('direccion', 'Dirección', 500)->enListado(),
                Campo::texto('telefono', 'Teléfono', 30),
                Campo::texto('whatsapp', 'WhatsApp', 30),
                Campo::texto('correo', 'Correo', 255)->reglas(['email']),
                Campo::texto('codigo_almacen', 'Código de almacén (SAP)', 30)->ayuda('Liga la sucursal con su almacén en SAP.')->enListado(),
                Campo::imagen('logo', 'Logo'),
                Campo::opcion('lista_precio_id', 'Lista de precios', $this->listas(), 'Precios normales')->reglas(['exists:listas_precios,id'])->ayuda('Para todos los clientes de la sucursal, salvo que su ruta o el cliente tengan otra.'),
                Campo::casilla('activa', 'Activa')->enListado(),
            ]))->porSucursal('id'),

            (new Recurso('rutas', 'Ruta', 'Rutas', 'Rutas de reparto a las que se asignan los clientes.', Ruta::class, Modulo::Clientes, [
                Campo::texto('nombre', 'Nombre', 150)->requerido()->enListado(),
                Campo::area('descripcion', 'Descripción', 1000)->enListado(),
                Campo::opcion('sucursal_id', 'Sucursal', $this->sucursales(), 'Todas las sucursales')->reglas(['exists:sucursales,id'])->enListado(),
                Campo::opcion('lista_precio_id', 'Lista de precios', $this->listas(), 'La de la sucursal')->reglas(['exists:listas_precios,id']),
                Campo::casilla('activa', 'Activa')->enListado(),
            ]))->porSucursal()->accion('Horarios', '/rutas/{id}/horarios'),

            (new Recurso('listas-precios', 'Lista de precios', 'Listas de precios', 'Precios especiales por cliente, ruta o sucursal. Gana la del cliente, luego la de su ruta y luego la de su sucursal.', ListaPrecio::class, Modulo::Precios, [
                Campo::texto('nombre', 'Nombre', 150)->requerido()->enListado(),
                Campo::area('descripcion', 'Descripción', 1000),
                Campo::casilla('activa', 'Activa')->enListado(),
            ]))->accion('Productos', '/listas-precios/{id}'),

            (new Recurso('metodos-pago', 'Método de pago', 'Métodos de pago', 'Logos de formas de pago que la tienda muestra.', MetodoPago::class, Modulo::Pagos, [
                Campo::texto('nombre', 'Nombre', 100)->requerido()->enListado(),
                Campo::imagen('imagen', 'Imagen'),
                Campo::entero('orden', 'Orden')->enListado(),
                Campo::casilla('activo', 'Activo')->enListado(),
            ]))->ordenarPor('orden'),

            (new Recurso('sliders', 'Banner', 'Banners de inicio', 'Imágenes del carrusel de la tienda.', Slider::class, Modulo::Contenido, [
                Campo::texto('titulo', 'Título', 150)->enListado(),
                Campo::imagen('imagen', 'Imagen')->requerido(),
                Campo::enlace('enlace', 'Enlace'),
                Campo::texto('tipo', 'Tipo', 40)->ayuda('Lo usan los fronts actuales (por ejemplo, banner o categoría).'),
                Campo::opcion('dispositivo', 'Se muestra en', $this->opcionesDe(Dispositivo::class, ['todos' => 'Todos', 'escritorio' => 'Escritorio', 'movil' => 'Celular']))->requerido()->porDefecto('todos')->enListado(),
                Campo::entero('orden', 'Orden')->enListado(),
                Campo::casilla('activo', 'Activo')->enListado(),
                ...$vigencia(),
            ]))->buscarEn(['titulo'])->ordenarPor('orden'),

            (new Recurso('avisos', 'Aviso emergente', 'Aviso emergente', 'Imagen que la tienda muestra al entrar (modal).', Aviso::class, Modulo::Contenido, [
                Campo::imagen('imagen', 'Imagen')->requerido(),
                Campo::enlace('enlace', 'Enlace')->enListado(),
                Campo::casilla('activo', 'Activo')->enListado(),
                ...$vigencia(),
            ]))->buscarEn(['enlace'])->ordenarPor('id'),

            (new Recurso('barras-promocion', 'Barra de promoción', 'Barra de promoción', 'Franja superior de la tienda con texto y cuenta regresiva.', BarraPromocion::class, Modulo::Contenido, [
                Campo::texto('texto', 'Texto', 255)->requerido()->enListado(),
                Campo::imagen('imagen', 'Imagen'),
                Campo::enlace('enlace', 'Enlace'),
                Campo::fechaHora('cuenta_hasta', 'Cuenta regresiva hasta')->enListado(),
                Campo::casilla('activa', 'Activa')->enListado(),
            ]))->buscarEn(['texto'])->ordenarPor('id'),

            (new Recurso('banners-login', 'Banner de acceso', 'Banners de acceso', 'Imágenes de la pantalla de inicio de sesión de la tienda.', BannerLogin::class, Modulo::Contenido, [
                Campo::texto('nombre_interno', 'Nombre interno', 150)->requerido()->enListado(),
                Campo::texto('titulo', 'Título', 150),
                Campo::area('descripcion', 'Descripción', 500),
                Campo::texto('etiqueta', 'Etiqueta', 60),
                Campo::imagen('imagen_escritorio', 'Imagen de escritorio')->requerido(),
                Campo::imagen('imagen_movil', 'Imagen de celular'),
                Campo::texto('boton_texto', 'Texto del botón', 60),
                Campo::enlace('boton_enlace', 'Enlace del botón'),
                Campo::opcion('posicion_texto', 'Posición del texto', fn () => [
                    ['valor' => 'izquierda', 'nombre' => 'Izquierda'], ['valor' => 'centro', 'nombre' => 'Centro'], ['valor' => 'derecha', 'nombre' => 'Derecha'],
                ])->porDefecto('izquierda'),
                Campo::decimal('opacidad', 'Oscurecer la imagen (0 a 1)')->reglas(['max:1'])->porDefecto(0),
                Campo::entero('prioridad', 'Prioridad')->porDefecto(1),
                Campo::entero('orden', 'Orden')->enListado(),
                Campo::casilla('predeterminado', 'Predeterminado', false),
                Campo::casilla('activo', 'Activo')->enListado(),
                ...$vigencia(),
            ]))->buscarEn(['nombre_interno', 'titulo'])->ordenarPor('orden'),

            (new Recurso('notificaciones-compra', 'Aviso de compra', 'Avisos de compra', 'Mensajes "Alguien compró…" que la tienda muestra de vez en cuando.', NotificacionCompra::class, Modulo::Contenido, [
                Campo::texto('producto', 'Producto', 255)->requerido()->enListado(),
                Campo::texto('cliente', 'Quién (texto)', 255)->requerido()->enListado(),
                Campo::imagen('imagen', 'Imagen'),
                Campo::casilla('activa', 'Activo')->enListado(),
            ]))->buscarEn(['producto', 'cliente'])->ordenarPor('id'),

            (new Recurso('bolsas', 'Bolsa de puntos', 'Bolsas de puntos', 'Lealtad: la bolsa general y una por laboratorio que tenga su propio programa.', Bolsa::class, Modulo::Lealtad, [
                Campo::opcion('laboratorio_id', 'Laboratorio', $this->laboratorios(), 'General (sin laboratorio)')->reglas(['exists:laboratorios,id', 'unique:lealtad_bolsas,laboratorio_id,{id}'])->ayuda('Solo la bolsa general va sin laboratorio.')->enListado(),
                Campo::texto('nombre', 'Nombre', 150)->requerido()->enListado(),
                Campo::area('descripcion', 'Descripción', 1000),
                Campo::area('condiciones', 'Condiciones (una por renglón)', 3000),
                Campo::imagen('logo', 'Logo'),
                Campo::casilla('activa', 'Activa')->enListado(),
            ]))->soloAlcanceGlobal()->antesDeGuardar(ReglasDeRecursos::bolsa(...))->enLugarDeEliminar(ReglasDeRecursos::borrarBolsa(...)),

            (new Recurso('campanas-lealtad', 'Campaña de puntos', 'Campañas de puntos', 'Agrupan reglas de una bolsa por temporada: fuera de sus fechas, sus reglas no dan puntos.', Campana::class, Modulo::Lealtad, [
                Campo::texto('nombre', 'Nombre', 150)->requerido()->enListado(),
                Campo::opcion('bolsa_id', 'Bolsa', $this->bolsas())->requerido()->reglas(['exists:lealtad_bolsas,id'])->enListado(),
                Campo::fecha('inicia_el', 'Desde')->requerido()->enListado(),
                Campo::fecha('termina_el', 'Hasta')->requerido()->reglas(['after_or_equal:inicia_el'])->enListado(),
                Campo::casilla('activa', 'Activa')->enListado(),
            ]))->soloAlcanceGlobal()->ordenarPor('id'),

            (new Recurso('reglas-lealtad', 'Regla de puntos', 'Reglas de puntos', 'Cuántos puntos da cada compra, en qué bolsa y por cuánto tiempo.', Regla::class, Modulo::Lealtad, [
                Campo::texto('nombre', 'Nombre', 150)->requerido()->enListado(),
                Campo::opcion('bolsa_id', 'Bolsa', $this->bolsas())->requerido()->reglas(['exists:lealtad_bolsas,id'])->enListado(),
                Campo::opcion('campana_id', 'Campaña', $this->campanas(), 'Ninguna')->reglas(['exists:lealtad_campanas,id'])->enListado(),
                Campo::decimal('pesos_por_punto', 'Pesos por punto')->requerido()->reglas(['gt:0'])->porDefecto(10)->enListado(),
                Campo::decimal('multiplicador', 'Multiplicador')->reglas(['gt:0'])->porDefecto(1)->ayuda('2 da el doble de puntos.'),
                Campo::decimal('monto_minimo', 'Compra mínima')->porDefecto(0),
                Campo::entero('maximo_por_pedido', 'Máximo de puntos por pedido', 1)->porDefecto(null)->ayuda('Vacío es sin límite.'),
                Campo::opcion('alcance', 'Aplica a', $this->opcionesDe(AlcanceRegla::class, ['todo' => 'Toda la compra', 'categorias' => 'Categorías elegidas', 'productos' => 'Productos elegidos']))->requerido()->porDefecto('todo'),
                Campo::varios('categorias', 'Categorías (si aplica a categorías elegidas)', $this->categorias()),
                Campo::buscador('productos', 'Productos (si aplica a productos elegidos)', '/productos/buscar', 'productos'),
                Campo::varios('sucursales', 'Solo en estas sucursales (vacío = todas)', $this->sucursales()),
                Campo::entero('dias_vigencia_puntos', 'Días que duran los puntos', 1)->porDefecto(180)->ayuda('Cuenta desde que se acreditan.'),
                Campo::entero('prioridad', 'Prioridad', 1)->porDefecto(1)->ayuda('Si varias reglas aplican, gana la de número mayor.'),
                Campo::fecha('inicia_el', 'Desde')->requerido()->enListado(),
                Campo::fecha('termina_el', 'Hasta')->requerido()->reglas(['after_or_equal:inicia_el'])->enListado(),
                Campo::casilla('activa', 'Activa')->enListado(),
            ]))->soloAlcanceGlobal()->ordenarPor('id')->antesDeGuardar(ReglasDeRecursos::regla(...)),

            (new Recurso('premios', 'Premio', 'Premios', 'Lo que los clientes canjean con sus puntos.', Premio::class, Modulo::Lealtad, [
                Campo::texto('nombre', 'Nombre', 150)->requerido()->enListado(),
                Campo::opcion('bolsa_id', 'Bolsa', $this->bolsas())->requerido()->reglas(['exists:lealtad_bolsas,id'])->enListado(),
                Campo::entero('puntos', 'Puntos', 1)->requerido()->enListado(),
                Campo::opcion('categoria', 'Categoría', $this->categoriasDePremio())->requerido()->porDefecto('Promocional'),
                Campo::area('descripcion', 'Descripción', 2000),
                Campo::imagen('imagen', 'Imagen'),
                Campo::texto('sku', 'SKU', 60),
                Campo::entero('limite_por_cliente', 'Límite por cliente', 1)->porDefecto(null)->ayuda('Vacío es sin límite.'),
                Campo::decimal('costo_unitario', 'Costo unitario')->porDefecto(0),
                Campo::fecha('vigente_hasta', 'Vigente hasta'),
                Campo::texto('entrega', 'Cómo se entrega', 255),
                Campo::casilla('activo', 'Activo')->enListado(),
            ]))->buscarEn(['nombre', 'sku'])->soloAlcanceGlobal()->enLugarDeEliminar(ReglasDeRecursos::borrarPremio(...))->accion('Existencias', '/lealtad/premios/{id}/existencias'),
        ];
    }

    /**
     * @return Closure(): list<array{valor: string, nombre: string}>
     */
    private function sucursales(): Closure
    {
        return fn () => array_values(Sucursal::query()->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn (Sucursal $s) => ['valor' => (string) $s->id, 'nombre' => $s->nombre])->all());
    }

    /**
     * @return Closure(): list<array{valor: string, nombre: string}>
     */
    private function laboratorios(): Closure
    {
        return fn () => array_values(Laboratorio::query()->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn (Laboratorio $l) => ['valor' => (string) $l->id, 'nombre' => $l->nombre])->all());
    }

    /**
     * @return Closure(): list<array{valor: string, nombre: string}>
     */
    private function categorias(): Closure
    {
        return fn () => array_values(Categoria::query()->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn (Categoria $c) => ['valor' => (string) $c->id, 'nombre' => $c->nombre])->all());
    }

    /**
     * @return Closure(): list<array{valor: string, nombre: string}>
     */
    private function listas(): Closure
    {
        return fn () => array_values(ListaPrecio::query()->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn (ListaPrecio $l) => ['valor' => (string) $l->id, 'nombre' => $l->nombre])->all());
    }

    /**
     * @return Closure(): list<array{valor: string, nombre: string}>
     */
    private function bolsas(): Closure
    {
        return fn () => array_values(Bolsa::query()->orderBy('nombre')->get(['id', 'nombre'])
            ->map(fn (Bolsa $b) => ['valor' => (string) $b->id, 'nombre' => $b->nombre])->all());
    }

    /**
     * @return Closure(): list<array{valor: string, nombre: string}>
     */
    private function campanas(): Closure
    {
        return fn () => array_values(Campana::query()->with('bolsa:id,nombre')->orderByDesc('inicia_el')->get()
            ->map(fn (Campana $c) => ['valor' => (string) $c->id, 'nombre' => $c->nombre.' · '.$c->bolsa->nombre])->all());
    }

    /**
     * Las tres de Luin y las que ya tuvieran los premios guardados.
     *
     * @return Closure(): list<array{valor: string, nombre: string}>
     */
    private function categoriasDePremio(): Closure
    {
        return fn () => array_map(
            fn (string $c) => ['valor' => $c, 'nombre' => $c],
            array_values(array_unique([...Premio::CATEGORIAS, ...Premio::query()->whereNotNull('categoria')->distinct()->pluck('categoria')->all()])),
        );
    }

    /**
     * @param  class-string<\BackedEnum>  $enum
     * @param  array<string, string>  $nombres
     * @return Closure(): list<array{valor: string, nombre: string}>
     */
    private function opcionesDe(string $enum, array $nombres): Closure
    {
        return fn () => array_map(
            fn (\BackedEnum $caso) => ['valor' => (string) $caso->value, 'nombre' => $nombres[(string) $caso->value] ?? (string) $caso->value],
            $enum::cases(),
        );
    }
}
