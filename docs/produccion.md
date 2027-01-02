# Paso a producción

Cómo llevar a un cliente del backend actual a FarmaDev sin cortarle la tienda. Cada cliente tiene su propia instalación ([despliegue](despliegue.md)), así que el paso se hace **un cliente a la vez** y cada uno puede volver atrás sin afectar a los demás.

## 1. Entorno de pruebas del cliente

Antes de tocar producción, cada cliente tiene una instalación de pruebas en su propio subdominio (por ejemplo `pruebas-api.cliente.com`), con su propia base de datos y su propio `.env`.

- `APP_ENV=staging` y `APP_DEBUG=false`: los errores se ven en los logs, no en la respuesta.
- Pasarelas en modo Pruebas (panel, Pagos) con las llaves de prueba de cada una. Nunca las llaves reales en pruebas.
- Los webhooks de prueba de PayPal y OpenPay apuntan a la URL de pruebas.
- `MAIL_MAILER` hacia un buzón de pruebas (Mailpit o similar) para que ningún correo llegue a clientes reales.
- SAP apagado (sin conexión guardada en el panel) o apuntando a la base de pruebas de SAP, nunca a la productiva.
- Una copia reciente de los datos del cliente (la migración de datos la hace el equipo del cliente). Si la copia tiene datos personales, el servidor de pruebas se trata igual que el de producción.

Con eso, un front actual del cliente se puede apuntar a la URL de pruebas (cambiando solo su URL base) para probar flujos completos: registro y aprobación, catálogo, promociones, carrito, pedido, pago de prueba, notificaciones, lealtad y panel.

## 2. Marcha en paralelo

La API legado de FarmaDev responde con el mismo contrato que el backend actual. Para comprobarlo con datos reales del cliente:

```bash
export FARMADEV_COMPARAR_TOKEN_VIEJO=...   # token de un cliente de prueba en el backend actual
export FARMADEV_COMPARAR_TOKEN_NUEVO=...   # token del mismo cliente en FarmaDev
php artisan farmadev:comparar-api https://api.cliente.com/api https://pruebas-api.cliente.com/api
```

El comando pide las mismas rutas de lectura a los dos backends y compara la **forma** de cada respuesta (qué campos hay y de qué tipo), no los valores. Solo hace `GET`; no crea pedidos ni cambia datos. Marca:

- un campo que el backend actual manda y FarmaDev no (`falta`),
- un campo que cambió de tipo, por ejemplo texto a número (`tipo`),
- una ruta que responde con otro código HTTP.

Que FarmaDev mande campos de más no es problema para los fronts actuales, y solo se cuenta. Con `--rutas=sucursales,perfil` se revisan rutas sueltas. Los tokens se leen del entorno para que no queden en el historial de la terminal; sin ellos solo se comparan las rutas públicas.

Cada diferencia marcada se revisa: o se corrige en FarmaDev, o se confirma que el front no usa ese campo.

## 3. Lista antes del cambio

En el servidor de producción del cliente, con el `.env` real:

```bash
php artisan farmadev:verificar
```

Revisa, sin mostrar ningún secreto, que `APP_ENV` sea `production`, que `APP_DEBUG` esté apagado, que haya `APP_KEY`, que la URL use https, la zona horaria de México, la conexión y las migraciones de la base, que la cola no sea `sync`, que el cron del scheduler esté corriendo, que el correo no esté en `log` y que cada pasarela activa tenga sus llaves y esté en modo real. Termina con error si algo falla, así que puede ir al final de `deploy/deploy.sh` o a un monitoreo.

Además, a mano:

- [ ] Los webhooks reales de PayPal y OpenPay apuntan a la URL de producción, y un pago real pequeño (que luego se reembolsa) llega como pagado.
- [ ] El administrador entró al panel y cambió su contraseña inicial.
- [ ] Los roles y permisos de las personas del cliente están revisados (gerentes, consultores, asistentes de compra).
- [ ] `GET /up` responde 200 desde fuera del servidor.
- [ ] Hay respaldo automático de la base de datos y se probó restaurar uno.

## 4. Cambio de un cliente

1. **Congelar**: avisar al cliente de una ventana corta sin pedidos (o en la hora de menos movimiento).
2. **Datos**: el equipo del cliente pasa los datos finales al servidor nuevo.
3. **Revisar**: `php artisan farmadev:verificar` y `farmadev:comparar-api` contra la instalación nueva.
4. **Cambiar**: apuntar el DNS (o la URL base de los fronts) al servidor nuevo. Si el DNS tiene un TTL largo, bajarlo uno o dos días antes.
5. **Vigilar** las primeras horas: logs, trabajos fallidos (`php artisan queue:failed`), pagos que no llegan como pagados y la auditoría del panel.

El backend anterior se queda encendido y sin cambios unos días, solo para consulta.

## 5. Volver atrás

Si algo grave falla después del cambio:

1. Regresar el DNS (o la URL de los fronts) al backend anterior.
2. Los pedidos y pagos que entraron en FarmaDev mientras estuvo activo se pasan a mano o con la herramienta de migración del cliente; la auditoría y la tabla de pedidos del panel dicen cuáles fueron.
3. Corregir, volver a pruebas y repetir desde el paso 2.

Como cada cliente es una instalación aparte, volver atrás a uno no afecta a los que ya están en FarmaDev.
