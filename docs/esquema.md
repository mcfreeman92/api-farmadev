# Esquema de datos

Esquema propio, diseñado a partir de las funciones y las reglas de negocio confirmadas, sin copiar las tablas de los sistemas actuales (ni las de la plantilla de cursos). Los nombres internos van en español y normalizados; la API legado (fase 3) los traduce a los nombres de siempre, así que los fronts no notan el cambio.

La migración de datos desde los sistemas actuales queda fuera de este proyecto. La tabla del final dice dónde cae cada dato de hoy para que puedas armarla.

## Convenciones

- Montos en `decimal(12,2)`, tasas y porcentajes en `decimal(5,2)`. Nunca `float`.
- Fechas de vigencia (`inicia_el`, `termina_el`) en días, en la hora de la instalación (Ciudad de México por defecto, regla 5).
- Catálogos con `clave` estable (por ejemplo `estados_pago.clave = 'pagado'`) para que el código no dependa del texto que se muestra.
- Los pedidos guardan una copia de lo que importa al comprar (producto, precio, promoción, dirección, datos fiscales): los cambios posteriores del catálogo no alteran pedidos pasados.
- Productos, categorías y laboratorios se borran con borrado lógico (`deleted_at`) para no romper pedidos viejos. Los usuarios no se borran: se desactivan.
- Cada llave foránea dice qué pasa al borrar: `cascade` en lo que es parte del padre, `null` en lo que solo lo referencia, `restrict` donde borrar perdería historia (pedidos, pagos, puntos).

## Diagrama

```mermaid
erDiagram
    users ||--o| clientes : "perfil de cliente"
    users }o--|| sucursales : "compra en"
    users ||--o{ direcciones_envio : tiene
    users ||--o{ datos_facturacion : tiene
    users ||--o{ carrito_items : tiene
    users ||--o{ favoritos : tiene
    users ||--o{ pedidos : compra
    clientes }o--o| rutas : "va en"
    clientes }o--o| users : "vendedor"

    laboratorios ||--o{ productos : fabrica
    productos }o--o{ categorias : categoria_producto
    productos }o--o{ principios_activos : principio_activo_producto
    productos ||--o{ producto_imagenes : galeria
    productos }o--o{ productos : producto_relacionado
    productos ||--o{ producto_sucursal : "precio y existencia"
    sucursales ||--o{ producto_sucursal : ""
    productos ||--o{ promociones : tiene

    pedidos ||--|{ pedido_lineas : contiene
    pedidos }o--|| estados_pago : ""
    pedidos }o--|| estados_envio : ""
    pedidos }o--|| sucursales : "se surte en"
    pedidos ||--o{ pagos : cobros
    pedido_lineas }o--o| productos : "copia de"
    pedido_lineas }o--o| promociones : "aplicó"

    lealtad_bolsas ||--o{ lealtad_reglas : ""
    lealtad_bolsas ||--o{ lealtad_premios : ""
    lealtad_premios ||--o{ lealtad_premio_existencias : "por sucursal"
    lealtad_premios ||--o{ lealtad_canjes : ""
    users ||--o{ lealtad_movimientos : puntos
    pedidos ||--o{ lealtad_movimientos : genera
```

## Tablas por módulo

| Módulo           | Tablas                                                                                                                                                                                                                                                                                                                                |
| ---------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Sistema (fase 1) | `users`, `roles`, `permissions` y pivotes de Spatie, `sucursales`, `ajustes`, `activity_log`, `personal_access_tokens`, `notifications`                                                                                                                                                                                               |
| Catálogo         | `productos`, `laboratorios`, `categorias`, `principios_activos`, `categoria_producto`, `principio_activo_producto`, `producto_imagenes`, `producto_relacionado`                                                                                                                                                                       |
| Precios          | `producto_sucursal` (precio y existencia), `promociones`                                                                                                                                                                                                                                                                              |
| Clientes         | `clientes`, `rutas`, `direcciones_envio`, `datos_facturacion`                                                                                                                                                                                                                                                                         |
| Carrito          | `carrito_items`, `favoritos`                                                                                                                                                                                                                                                                                                          |
| Pedidos          | `pedidos`, `pedido_lineas`, `estados_pago`, `estados_envio`                                                                                                                                                                                                                                                                           |
| Pagos            | `pagos`, `metodos_pago`, `webhook_eventos`                                                                                                                                                                                                                                                                                            |
| Contenido        | `sliders`, `producto_slider`, `banners_login`, `avisos`, `barras_promocion`, `notificaciones_compra`, `campanas_correo`                                                                                                                                                                                                               |
| Lealtad          | `lealtad_bolsas`, `lealtad_campanas`, `lealtad_reglas` (+ `lealtad_regla_producto`, `lealtad_regla_categoria`, `lealtad_regla_sucursal`), `lealtad_premios`, `lealtad_premio_existencias`, `lealtad_canjes`, `lealtad_canje_historial`, `lealtad_movimientos`                                                                         |
| Correos          | `correo_envios`, `correo_supresiones`                                                                                                                                                                                                                                                                                                 |
| Panel (fase 5)   | `listas_precios`, `lista_precio_productos` (y `lista_precio_id` en `clientes`, `rutas` y `sucursales`), `ruta_horarios`, `inventario_movimientos` (y `existencia_minima` en `producto_sucursal`), `pedido_calificaciones`, `solicitudes_factura`, `vendedor_metas`, `actividad_clientes`, `carrito_avisos`, `asistente_configuracion` |

## Decisiones

- **Cliente separado de la cuenta.** `users` guarda lo de cualquier cuenta (correo, contraseña, sucursal, activo); `clientes` guarda lo del negocio del cliente (número, farmacia, RFC, ruta, vendedor, aprobación, restricción). El personal interno no carga columnas que no usa.
- **Un laboratorio por producto.** Hoy es una relación de muchos a muchos que en la práctica tiene uno; la API legado lo devuelve como lista de uno.
- **Principios activos como catálogo** con orden, en lugar de seis columnas de texto.
- **Precio nulo = no se vende en esa sucursal** (regla 8). El pedido lo rechaza y avisa.
- **Promociones** con `tipo` (normal, volumen, axb), `jerarquia` y vigencia. `sucursal_id` nulo aplica a todas. Los escalones de volumen son varias filas de la misma jerarquía con distinta `cantidad_minima`. `origen` y `codigo_externo` sirven para las que importe SAP.
- **Estados de pago y envío como catálogos** (regla 10) con `alias`: los textos que mandan los fronts hoy. La fase 3 traduce el texto libre de la API legado al estado.
- **Pagos e idempotencia.** Un cobro es único por `pasarela + referencia_externa`, y un aviso de pasarela por `pasarela + evento_id`. Así un reintento no duplica cobros.
- **Precios en las líneas de pedido**: `precio_unitario` es el de lista sin IVA; `subtotal` es sin IVA ya con descuento, `iva` y `total` con IVA. Salen del motor de precios al comprar y no se recalculan.
- **Costo del producto** (`productos.costo`, `pedido_lineas.costo_unitario`) para medir ganancias en reportes y en el asistente; nunca sale en la API pública.
- **Lealtad** con un libro de movimientos con signo y `restantes` por acumulación, para gastar primero los puntos que vencen antes (regla 14).
- **Notificaciones** con la tabla estándar de Laravel, que sirve a la campana del ecommerce y del panel.

## Dónde cae cada dato de hoy

Para la migración de datos. "Se calcula" quiere decir que la API legado lo arma a partir de otros datos.

| Hoy                                                                                                                       | En el esquema nuevo                                                                                                   |
| ------------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- |
| `users.name`                                                                                                              | `users.name`                                                                                                          |
| `users.suc_id`                                                                                                            | `users.sucursal_id`                                                                                                   |
| `users.status` (0 pendiente, 1 aprobado)                                                                                  | `clientes.estado` (`pendiente`, `aprobado`, `rechazado`)                                                              |
| `users.num_ciente`                                                                                                        | `clientes.numero`                                                                                                     |
| `users.apellidos`, `celular`, `telefono`, `nombre_farmacia`, `rfc`                                                        | `clientes.apellidos`, `celular`, `telefono`, `nombre_farmacia`, `rfc`                                                 |
| `users.ruta`                                                                                                              | `clientes.ruta_id`                                                                                                    |
| `users.restriccion`                                                                                                       | `clientes.restringido`                                                                                                |
| `users.vendedor_id` (LFC)                                                                                                 | `clientes.vendedor_id`                                                                                                |
| `users.avatar`, `google_id`                                                                                               | `users.avatar`, `users.google_id`                                                                                     |
| `role_users` y `roles`                                                                                                    | Roles de Spatie (`Cliente`, `Administrador` y los creados en el panel)                                                |
| `sucursals` (`name`, `logo`, `codeWarehouse`, …)                                                                          | `sucursales` (`nombre`, `logo`, `codigo_almacen`, …)                                                                  |
| `products.name`, `short_desc`, `log_desc`, `img_main`                                                                     | `productos.nombre`, `descripcion_corta`, `descripcion`, `imagen`                                                      |
| `products.status`                                                                                                         | `productos.activo`                                                                                                    |
| `products.contenido`                                                                                                      | `productos.presentacion`                                                                                              |
| `products.piezas_bulto`                                                                                                   | `productos.piezas_por_caja`                                                                                           |
| `products.iva`                                                                                                            | `productos.iva_tasa`                                                                                                  |
| `products.max_sale`                                                                                                       | `productos.venta_maxima_diaria`                                                                                       |
| `products.codeSAP`, `update_dataSAP`, `CreateDateSAP`                                                                     | `productos.codigo_sap`, `sap_actualizado_en`                                                                          |
| `products.fecha_caducidad` (DIM)                                                                                          | `productos.caducidad`                                                                                                 |
| `products.sustancia_activa_1` a `_6`                                                                                      | `principios_activos` + `principio_activo_producto`                                                                    |
| `products.laboratorio_text`, `categoria_text`                                                                             | Se calcula desde las relaciones                                                                                       |
| `products.fecha_oferta_*`, `por_cien_descuento_oferta`                                                                    | Se calcula desde `promociones`                                                                                        |
| `products.is_new` (Luin)                                                                                                  | Se calcula por fecha de alta                                                                                          |
| `product_laboratorios`                                                                                                    | `productos.laboratorio_id`                                                                                            |
| `category_products` (`Number`)                                                                                            | `categorias` (`codigo_externo`)                                                                                       |
| `category_product_relations`                                                                                              | `categoria_producto`                                                                                                  |
| `img_products`                                                                                                            | `producto_imagenes`                                                                                                   |
| `producto_relacionados`                                                                                                   | `producto_relacionado`                                                                                                |
| `product_sucursals.price`, `cant`                                                                                         | `producto_sucursal.precio`, `existencia`                                                                              |
| `product_promocions` (`discount`, `min_quantity`, `total_pieces`, `pieces_to_pay`, `hierarchy`, `start_date`, `end_date`) | `promociones` (`descuento`, `cantidad_minima`, `piezas_lleva`, `piezas_paga`, `jerarquia`, `inicia_el`, `termina_el`) |
| `cart_users` / `cart_b_d_s`                                                                                               | `carrito_items`                                                                                                       |
| `fav_users`                                                                                                               | `favoritos`                                                                                                           |
| `shipping_addresses` (`postal`, `anotaciones`, `num_ext`, `num_int`)                                                      | `direcciones_envio` (`codigo_postal`, `referencias`, `numero_exterior`, `numero_interior`)                            |
| `billing_addresses` (`rcf`, `cfdi`)                                                                                       | `datos_facturacion` (`rfc`, `uso_cfdi`)                                                                               |
| `compras.cod_compra`                                                                                                      | `pedidos.folio`                                                                                                       |
| `compras.tipo_pago`, `tipo_envio`, `tipo_comprobante`                                                                     | `pedidos.forma_pago`, `tipo_entrega`, `tipo_comprobante`                                                              |
| `compras.status_pago`, `status_envio` (texto)                                                                             | `pedidos.estado_pago_id`, `estado_envio_id` (catálogo, por `alias`)                                                   |
| `compras.capturado_por`, `vendedor_id` (LFC)                                                                              | `pedidos.capturado_por`, `vendedor_id`                                                                                |
| `compras.payment_reference_url` (Luin)                                                                                    | `pedidos.referencia_pago_url`                                                                                         |
| `compra_shippings`, `compra_billings`                                                                                     | `pedidos.direccion_envio`, `datos_facturacion` (copia en JSON)                                                        |
| `compra_products`                                                                                                         | `pedido_lineas` (sin las columnas del producto que no hacen falta)                                                    |
| `pagos` (`orderID`, `transaction_id`, `gateway`, `data`)                                                                  | `pagos` (`referencia_externa`, `pasarela`, `respuesta`)                                                               |
| `metodo_pagos`                                                                                                            | `metodos_pago`                                                                                                        |
| `sliders` (`link1`, `link`, `type`, `device_type`) y `slider_producs`                                                     | `sliders` (`enlace`, `tipo`, `dispositivo`) y `producto_slider`                                                       |
| `login_banners` (Luin)                                                                                                    | `banners_login`                                                                                                       |
| `modals`                                                                                                                  | `avisos`                                                                                                              |
| `top_promotions`                                                                                                          | `barras_promocion`                                                                                                    |
| `fake_notis`                                                                                                              | `notificaciones_compra`                                                                                               |
| `email_marketings`                                                                                                        | `campanas_correo`                                                                                                     |
| `configurations`                                                                                                          | `ajustes` (solo lo editable) y el `.env`                                                                              |
| `rutas`                                                                                                                   | `rutas`                                                                                                               |
| `loyalty_*` (Luin)                                                                                                        | `lealtad_*`                                                                                                           |
| `email_logs`, `email_suppressions` (Luin)                                                                                 | `correo_envios`, `correo_supresiones`                                                                                 |
| `notifications`, `user_notifications`                                                                                     | `notifications`                                                                                                       |
| Tablas de cursos (`courses`, `chapters`, `videos`, `carts`, `suscriptions`, …)                                            | No pasan                                                                                                              |
