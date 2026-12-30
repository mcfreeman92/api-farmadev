# API de integración

Para que un sistema externo (un robot, un ERP) administre el catálogo sin pasar por el panel. Es aparte de la API de la tienda y tiene su propia autenticación.

Dirección: `https://TU-DOMINIO/api/integracion/v1`

## Llaves

Se crean en el panel, en **API de integración** (permisos `integraciones.ver`, `.crear` y `.eliminar`, con un rol de alcance global). Se muestran una sola vez; en la base queda solo un hash. Cada llave tiene:

- **Permisos** por recurso: `leer`, `escribir` (crear y actualizar) y `eliminar`. Nadie puede dar a una llave más de lo que su rol permite.
- **IP permitidas** y **vencimiento**, opcionales.

Se manda en cada petición: `Authorization: Bearer fdi_...`. Una llave no abre el panel ni la tienda, y un usuario no entra aquí. Límite: 300 peticiones por minuto por llave; 20 intentos fallidos por minuto por IP. Si se pasa, responde `429` con `Retry-After`.

`GET /` dice con qué llave se entró y qué puede hacer.

## Recursos

| Recurso              | El código es            | Campos                                                                                                                                                                                                                                                                     |
| -------------------- | ----------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `sucursales`         | Código de almacén       | `nombre`*, `descripcion`, `direccion`, `telefono`, `whatsapp`, `correo`, `activa`                                                                                                                                                                                          |
| `categorias`         | Código del grupo        | `nombre`*, `descripcion`, `orden`, `activa`                                                                                                                                                                                                                                |
| `laboratorios`       | Código del fabricante   | `nombre`*, `activo`                                                                                                                                                                                                                                                        |
| `principios-activos` | Su nombre               | `nombre`, solo para renombrarlo                                                                                                                                                                                                                                            |
| `productos`          | SKU                     | `nombre`*, `codigo_barras`, `descripcion_corta`, `descripcion`, `laboratorio`, `categorias`, `principios_activos`, `departamento`, `presentacion`, `piezas_por_caja`, `iva_tasa` (0, 8 o 16), `costo`, `venta_maxima_diaria`, `temporada`, `remate`, `caducidad`, `activo` |
| `promociones`        | El que le dé el sistema | `nombre`_, `tipo`_ (`normal`, `volumen`, `axb`), `producto`* (SKU), `sucursal` (nula = todas), `descuento`, `cantidad_minima`, `piezas_lleva`, `piezas_paga`, `jerarquia`, `inicia_el`_, `termina_el`_, `descripcion`                                                      |

\* Obligatorio al crear. Las relaciones (`laboratorio`, `categorias`, `principios_activos`, `producto`, `sucursal`) van por su código y deben existir.

| Petición                       | Qué hace                                                                                          |
| ------------------------------ | ------------------------------------------------------------------------------------------------- |
| `GET /{recurso}`               | Lista. Filtros: `pagina`, `por_pagina` (hasta 200), `modificado_desde`                            |
| `GET /{recurso}/{codigo}`      | Uno                                                                                               |
| `PUT /{recurso}/{codigo}`      | Crea (`201`) o actualiza (`200`). Lo que no se manda se conserva. Repetirlo no duplica            |
| `DELETE /{recurso}/{codigo}`   | Elimina (`204`). Una sucursal con clientes o pedidos responde `409`: se apaga con `activa: false` |
| `POST /{recurso}/lote`         | Hasta 200 filas: `{"filas": [{"codigo": "...", ...}, {"codigo": "...", "eliminar": true}]}`       |
| `POST /productos/{sku}/imagen` | Sube la foto como archivo (`imagen`, multipart, hasta 2 MB)                                       |

Un código con caracteres especiales va codificado en la dirección (`%23`, `%3F`).

Las promociones del panel y las de SAP no se ven ni se cambian por aquí.

## Precios y existencias

`GET /precios?producto=SKU&sucursal=CODIGO` y `POST /precios/lote`:

```json
{
    "filas": [
        {
            "producto": "A-1",
            "sucursal": "101",
            "precio": 12.5,
            "existencia": 40
        }
    ]
}
```

La existencia se fija en la cantidad enviada y deja su movimiento en Inventario. Lo que no se manda (`precio`, `existencia`, `existencia_minima`) se conserva; `precio: null` deja el producto sin precio.

## Lotes y errores

Cada fila se guarda por separado. La respuesta de un lote es `200` con `correctas`, `errores` y un `resultado` por fila (`creado`, `actualizado`, `eliminado` o `error`), así que hay que revisar `errores`.

Los demás errores son `application/problem+json` con un `codigo` estable: `llave-invalida` (401), `ip-no-permitida` y `prohibido` (403), `no-encontrado` (404), `conflicto` (409), `datos-invalidos` (422, con `errores` por campo) y `demasiadas-peticiones` (429). Un campo que no existe se rechaza en lugar de ignorarse.

## Ejemplo

```bash
curl -X PUT https://TU-DOMINIO/api/integracion/v1/productos/A-1 \
  -H "Authorization: Bearer $LLAVE" \
  -H "Content-Type: application/json" \
  -d '{"nombre": "Paracetamol 500 mg", "iva_tasa": 0, "laboratorio": "7", "categorias": ["GEN"]}'
```

## Si también se usa SAP

SAP y esta API escriben los mismos datos: gana el último. Conviene que cada dato tenga una sola fuente. En **Importar de SAP** se puede dejar de importar lo que lleve el otro sistema.
