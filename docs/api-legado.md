# API legado

La API legado (`/api/...`) reúne las rutas de los cuatro backends anteriores
(La Farmacia Central, Luin, FarmadistOTC y Dimefa) con los mismos métodos,
parámetros, nombres de campo y mensajes, para que los fronts actuales sigan
funcionando sin cambios. Las reglas de negocio no se copiaron: salen de los
módulos nuevos (motor de precios, carrito, clientes).

Los fronts nuevos deben usar la API v2 (`docs/api-v2.yaml`).

## Autenticación

- `POST /api/ingresar` con `email` y `password` devuelve `token` (Sanctum, vence
  según `SANCTUM_EXPIRATION`) y `user`. Se manda como `Authorization: Bearer`.
- Pueden entrar los clientes aprobados y activos, el Administrador, quien
  tenga `acceso.ecommerce`, y quien pueda comprar a nombre de clientes.
- Sin sesión, las rutas protegidas responden `401 {"message": "Unauthenticated."}`
  como antes.

## Variante del front

Algunas respuestas eran distintas en Dimefa. El ajuste **Fronts actuales** de
Configuraciones (o `FARMADEV_API_LEGADO_VARIANTE`) elige:

|                 | `estandar` (LFC, Luin, FOTC)             | `dimefa`          |
| --------------- | ---------------------------------------- | ----------------- |
| `user.sucursal` | nombre                                   | objeto sucursal   |
| slider          | `link` codificado, `type`, `device_type` | `link1`, `banner` |

## Asistente de compra: comprar a nombre de un cliente

Cabecera `X-Operar-Como: <id del cliente>`, igual que en La Farmacia Central. El
rol **Asistente de compra** llega en `roles` y `role` como `Vendedor`, el nombre
que los fronts conocen:

- Sin cabecera, recibe `428 {"msg": "Selecciona el cliente con el que vas a operar.", "code": "CLIENTE_REQUERIDO"}`
  salvo en `perfil`, `user`, `desconectar` y `vendedor/clientes`.
- Solo clientes activos y aprobados de su sucursal (o de todas si su rol es
  global) (regla 13). El Asistente de compra, solo los que tiene asignados; otro
  rol con el permiso, también los que nadie atiende.
- Mientras opera no puede cambiar la cuenta del cliente (perfil, contraseña,
  avatar, notificaciones) ni canjear sus puntos.
- Lo da el permiso **Comprar a nombre de clientes de su sucursal**
  (`acceso.operar_como_cliente`).

## Errores

| Caso                          | Respuesta                                                               |
| ----------------------------- | ----------------------------------------------------------------------- |
| Validación                    | `422 {"msg": "Error de validación", "message": "...", "errors": {...}}` |
| Sin sesión                    | `401 {"message": "Unauthenticated."}`                                   |
| Sin permiso                   | `403 {"msg": "..."}`                                                    |
| Asistente sin cliente elegido | `428 {"msg": "...", "code": "CLIENTE_REQUERIDO"}`                       |
| No existe                     | `404 {"msg": "..."}`                                                    |
| Demasiados intentos           | `429 {"msg": "..."}`                                                    |
| Error interno                 | `500 {"msg": "Ha ocurrido un error. Intenta de nuevo."}` sin detalles   |

Antes, los errores internos devolvían el mensaje de la excepción (con SQL y
rutas del servidor). Ahora quedan solo en el log.

## Precios

`data_suc` mantiene la forma de antes: precios **sin IVA**, `price` con el
descuento de la promoción anunciada (normal o de volumen; la AxB no cambia el
precio unitario), `iva_amount` y `promocion` con `old_price`, `discount`
(etiqueta), `type` (`normal`, `volume`, `axb`), `percent`, `min_quantity`,
`total_pieces` y `pieces_to_pay`. Los importes del carrito (`all_sale`,
`amount_all`) salen del motor de precios único (reglas 1 a 4), así que el
carrito, el pedido y el PDF dan el mismo total. `amount_save` sigue siendo sin
IVA como antes.

## Rutas

| Ruta                                                                                                                                                   | Estado                  |
| ------------------------------------------------------------------------------------------------------------------------------------------------------ | ----------------------- |
| `ingresar`, `registrar`, `recuperar-pass`, `auth-google`                                                                                               | Listas                  |
| `perfil`, `user`, `editarperfil`, `subir-avatar`, `apicambiar-pass`, `cambiar-pass`, `desconectar`                                                     | Listas                  |
| `sucursales`, `sucursal/{id}`, `rutas`, `configuracion`, `get-configuration-api`                                                                       | Listas                  |
| Catálogo: `products/*`, `product/{id_or_slug}`, `allproducts/*`, `products-*`, `product-promociones`, `category-product`, `laboratorios`               | Listas                  |
| Contenido: `slider`, `modal`, `top-promo`, `fake-noti`, `metodos-pago`                                                                                 | Listas                  |
| `login-banners` (Luin, pública)                                                                                                                        | Lista                   |
| `cart-user`, `cart-user-delete-all`, `fav-user`, `fav-user-delete-all`                                                                                 | Listas                  |
| `shipping-address*`, `billing-address*`                                                                                                                | Listas                  |
| `noti*`, `change-noti-read/{id}`, `notifications/*`                                                                                                    | Listas                  |
| `vendedor/clientes`                                                                                                                                    | Lista                   |
| `compra` (GET), `compra/{id}` (GET), `purchases`, `purchases/details/{id}`                                                                             | Listas                  |
| `compra` (POST), `compra/payment/openpay`, `compra/payment/transfer`, `compra/payment/verify-3ds/{id}`, `openpay-config`                               | Listas                  |
| `compra-pdf/{id}`, `product/catalogo/{cant?}`, `promociones/catalogo-pdf`                                                                              | Listas                  |
| `webhook/openpay`, `callback-paypal`, `paypal-process/{orderId}`                                                                                       | Listas                  |
| `lealtad/bolsas`, `lealtad/premios`, `lealtad/movimientos`, `lealtad/canjes`, `lealtad/canjes/{id}/cancelar`, `lealtad/simular`, `lealtad/pedido/{id}` | Listas (módulo Lealtad) |
| `compra/{id}` (PUT, DELETE)                                                                                                                            | 403 a propósito         |
| `clear-expired-carts`                                                                                                                                  | No borra nada (regla 7) |

Se agregó `POST /api/restablecer-pass` (`token`, `email`, `password`,
`password_confirmation`) para que el front cambie la contraseña con el enlace
del correo.

También se agregó `POST /api/actividad` (con sesión): `plataforma` (`web`,
`android`, `ios` u `otra`) y `pantalla` (texto corto, opcional). Responde 204. Es opcional: el front que la llame cada minuto o al cambiar de
pantalla aparece en "Clientes en tiempo real" del panel; el que no la
llame sigue funcionando igual.

El usuario (`perfil`, `user`, `ingresar`) trae además `puede_comprar`. Es
falso para el rol Consultor, que solo ve la tienda: con él, armar el carrito,
comprar, pagar o canjear responde 403 `{"msg": "...", "code": "solo-consulta"}`.

## Diferencias con los backends anteriores

Cambios a propósito, por seguridad o por las reglas de negocio confirmadas:

- **Recuperar contraseña**: ya no se genera una contraseña y se manda por
  correo. Se manda un enlace a `FARMADEV_URL_RESTABLECER` (la página del
  front) con `token` y `email`; sin ese ajuste, a la pantalla del panel. La
  respuesta es la misma exista o no el correo.
- **Google**: antes se confiaba en el `id` y el `email` que mandaba el front.
  Ahora se valida el `idToken` con Google (`GOOGLE_CLIENT_ID`) y solo entra
  quien ya tiene cuenta; ya no se crean cuentas sin aprobación.
- **Contraseñas**: mínimo 8 caracteres (antes 6). Al cambiarla se cierran las
  demás sesiones.
- **Registro**: valida sucursal y ruta activas; el cliente queda pendiente y
  se avisa (campana y correo) a quien puede aprobar clientes en esa sucursal
  (regla 12). Ya no se crea una dirección de envío con la dirección de la
  sucursal.
- **Inicio de sesión**: 5 intentos por minuto por correo e IP
  (`FARMADEV_API_LEGADO_INTENTOS`), y el registro y Google tienen límite propio.
- **Propiedad**: carrito, favoritos, direcciones, pedidos y notificaciones
  solo se ven y cambian por su dueño (antes algunos se podían borrar con el id
  de otro cliente). Lo ajeno responde 404.
- **Catálogo**: solo productos activos con precio en la sucursal del cliente
  (regla 11). `cant` se limita a 200 por página (5000 en el listado corto).
- **Carrito**: un producto sin precio en la sucursal se rechaza con
  `code: "sin-precio"` (regla 8); `product` trae el producto con los campos de
  antes en lugar de la fila de la tabla.
- **Direcciones**: se validan los campos obligatorios (calle, código postal,
  ciudad y estado; RFC, razón social, régimen y uso de CFDI).
- **Búsqueda de pedidos** (`purchases`): solo filtra por `status_pago`,
  `status_envio`, `tipo_pago`, `tipo_envio`, `tipo_comprobante`, `cod_compra`,
  `total` y `created_at`, con operadores de comparación. Antes aceptaba
  cualquier columna.
- **Notificaciones**: las dos formas leen la misma campana; el `{user_id}` de
  la ruta se ignora y cada quien ve solo las suyas.
- **Configuración pública**: `get-configuration-api` devuelve solo datos del
  negocio (nombre, correo, teléfono, WhatsApp, dirección, logo y compra
  mínima), nunca llaves.
- **`clear-expired-carts`**: ya no vacía carritos (regla 7); el administrador
  los vacía desde el panel (pide contraseña y escribir VACIAR) o con
  `php artisan carritos:vaciar`.
- **Crear pedido** (`POST compra`): los importes salen del motor de precios
  del servidor, no de lo que manda el front; `status_pago` y `status_envio`
  del front se ignoran (el pedido nace Pendiente). Se rechaza con `422` y un
  `code` estable: `sin-precio` (con la lista en `productos`), `sin-existencia`,
  `limite-diario`, `compra-minima`, `regla-de-compra`, `direccion-invalida`,
  `facturacion-invalida`, `producto-no-existe`. Las direcciones deben ser del
  cliente. El texto de `tipo_pago`, `tipo_envio` y `tipo_comprobante` se
  guarda tal cual y se devuelve igual.
- **PayPal en la API legado**: si llega `cod_compra` con `tipo_pago` PayPal,
  se consulta la orden con PayPal y el pedido queda Pagado solo si la captura
  cubre el total. Una orden ya usada no paga un segundo pedido.
- **OpenPay**: se cobra el total que calcula el servidor; si el front manda
  otro `amount`, responde `409` con `code: "total-cambio"` y el total correcto
  para que el cliente lo confirme. Si el banco no responde, el pedido queda
  Pendiente (no se da por rechazado).
- **Editar o cancelar pedidos** (`PUT`/`DELETE compra/{id}`): responden 403;
  los cambios de estado los hace la pasarela o el panel.
- **Webhooks**: OpenPay con usuario y contraseña (panel, Pagos) y
  PayPal con su firma (ID del webhook en Pagos). En los dos casos se vuelve a
  consultar el cargo con la pasarela antes de cambiar el pedido, y cada aviso
  se procesa una sola vez.
- **PDF**: `compra-pdf/{id}` solo da los pedidos del propio cliente. El
  catálogo PDF ya no se guarda en una carpeta pública; se arma al pedirlo
  (máximo 3000 productos).
- **Lealtad**: rutas de Luin (`/api/lealtad/...`) con las mismas respuestas;
  desaparecen (404) si el módulo Lealtad está apagado. `type` de una bolsa es
  `general` o `lab`, y `processed` de un pedido es verdadero aunque no haya
  dado puntos.
- **Resource routes**: `cart-user` y `fav-user` publican index, store, show,
  update y destroy; las rutas `create` y `edit` de antes devolvían vacío y no
  se publican.

## Pruebas de contrato

`tests/Feature/ApiLegado` revisa rutas, campos y mensajes contra el código de
los backends anteriores. No hubo respuestas grabadas de los sistemas en
producción: cuando las haya, conviene guardarlas en `tests/Fixtures/legado` y
comparar las claves en estas pruebas.
