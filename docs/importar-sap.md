# Importar de SAP Business One

En el panel, **Importar de SAP** (permisos `integraciones.ver` y `integraciones.editar`, con un rol de alcance global). La tienda solo lee del Service Layer; nunca escribe en SAP.

## 1. Conexión

Dirección (`https://servidor:50000/b1s/v1`), base, usuario y contraseña. Se guardan cifradas con la `APP_KEY` y la contraseña no se vuelve a mostrar. Si cambia el servidor hay que escribirla otra vez. Si el servidor usa un certificado propio, se pega en formato PEM; la verificación TLS no se puede apagar.

**Probar y leer datos de SAP** trae los campos del artículo con un ejemplo (también los propios, `U_*`), los almacenes, los grupos y las listas de precios.

## 2. Equivalencias

| En SAP             | En la tienda      | Cómo se liga                                                           |
| ------------------ | ----------------- | ---------------------------------------------------------------------- |
| Campo del artículo | Dato del producto | Se elige por dato; puede llenar siempre o solo si está vacío           |
| Almacén            | Sucursal          | `sucursales.codigo_almacen`, con su propia lista de precios            |
| Grupo de artículos | Categoría         | `categorias.codigo_externo`; las categorías puestas a mano se respetan |
| Fabricante         | Laboratorio       | `laboratorios.codigo_fabricante`                                       |
| Código de impuesto | IVA               | Por su tasa en SAP                                                     |
| Válido y congelado | Activo            | Válido y no congelado                                                  |

Un producto creado a mano con SKU igual al código de SAP se liga en lugar de duplicarse. Las imágenes, el SKU y la dirección web se manejan en el panel.

Las promociones salen de las tablas del complemento SO1 (`U_SO1_01PROMOCION` y sus tablas): descuento, volumen y "lleva X paga Y", por artículo o por fabricante. No son parte de SAP estándar, por eso vienen apagadas.

## 3. Importar

La vista previa traduce diez artículos sin guardar. **Importar ahora** manda el trabajo a la cola; la frecuencia elegida lo corre solo (necesita el cron de `schedule:run` y `queue:work`). También está `php artisan sap:sincronizar [--ahora]`.

El historial guarda cada corrida con su cuenta y hasta 50 errores. Un artículo que falla no detiene a los demás. Nunca corren dos a la vez.
