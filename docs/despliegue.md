# Despliegue en un servidor

Cada cliente tiene su propia instalación: su servidor (o su sitio), su base de datos y su `.env`. No hay multi-tenant. Esta guía deja una instalación nueva lista y explica cómo actualizarla sin tiempo fuera.

## Requisitos

- PHP 8.3 o más, con las extensiones `bcmath`, `ctype`, `curl`, `fileinfo`, `intl`, `mbstring`, `openssl`, `pdo_mysql` (o `pdo_sqlite`), `tokenizer`, `xml` y `zip`.
- Composer 2.
- Node 22 y npm (solo para compilar el panel durante el despliegue).
- MySQL 8 o MariaDB 10.6 (SQLite sirve para pruebas).
- nginx (o Apache) con HTTPS.
- Supervisor (o systemd) para las colas y Reverb.
- cron para las tareas programadas.

## Estructura en el servidor

```
/var/www/farmadev/
├── current -> releases/20261228120000   # lo que atiende el sitio
├── releases/                            # una carpeta por despliegue (se conservan 5)
└── shared/
    ├── .env                             # credenciales de ESTA instalación, nunca en git
    └── storage/                         # archivos subidos, logs, sesiones
```

## Primera instalación

1. Crea la base de datos y su usuario.
2. Crea `shared/.env` a partir de [`.env.example`](../.env.example) y llena al menos:
    - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`
    - `APP_KEY`: genera uno con `php artisan key:generate --show` y pégalo.
    - `DB_*`, `MAIL_*`, `SESSION_SECURE_COOKIE=true`.
    - `FARMADEV_MARCA`, `FARMADEV_MODULOS` y `FARMADEV_PASARELAS` según el cliente.
    - `FARMADEV_API_LEGADO_VARIANTE`: `estandar` o `dimefa`, según el front que ya usa el cliente.
    - `FARMADEV_URL_RESTABLECER`: la página del front donde el cliente elige su contraseña nueva.
    - `GOOGLE_CLIENT_ID` solo si el front tiene inicio de sesión con Google.
    - Pasarelas, solo las que use el cliente: `PAYPAL_*` y `OPENPAY_*` (llaves de producción, `PAYPAL_MODO=live`, `OPENPAY_SANDBOX=false`), y para transferencia `FARMADEV_TRANSFERENCIA_*`.
    - Webhooks: en PayPal da de alta `https://<dominio>/api/callback-paypal` con los eventos `CHECKOUT.ORDER.APPROVED` y `PAYMENT.CAPTURE.*` y copia su ID en `PAYPAL_WEBHOOK_ID`. En OpenPay da de alta `https://<dominio>/api/webhook/openpay` con un usuario y contraseña largos y ponlos en `OPENPAY_WEBHOOK_USUARIO` y `OPENPAY_WEBHOOK_CONTRASENA`.
    - Front nuevo (API v2): `FARMADEV_V2_URL_PAGO_TERMINADO` y `FARMADEV_V2_URL_PAGO_CANCELADO`, las páginas a las que vuelve el cliente después de PayPal o 3D Secure.
    - SAP Business One, si aplica: `SAP_URL` (termina en `/b1s/v1`), `SAP_BASE_DATOS`, `SAP_USUARIO`, `SAP_CONTRASENA`, `SAP_LISTA_PRECIOS` y `SAP_CADA_MINUTOS`. La verificación TLS nunca se apaga; si el servidor de SAP usa un certificado propio, pon la ruta de su CA en `SAP_CA`. Liga cada sucursal con su almacén en el campo "código de almacén".
    - Todas las llaves van solo aquí, nunca en el repositorio.
3. Corre el primer despliegue: `deploy/deploy.sh main` (el script vive en el repo; la primera vez cópialo al servidor o clona el repo aparte).
4. Prepara la instalación y el primer administrador:
    ```bash
    cd /var/www/farmadev/current
    php artisan farmadev:instalar
    ```
    Crea permisos, roles fijos, roles de ejemplo editables y catálogos base, y pide el nombre de la primera sucursal y los datos del administrador. La contraseña se escribe en pantalla y no queda en el historial.
5. Configura nginx con [`deploy/nginx.conf`](../deploy/nginx.conf), los procesos con [`deploy/supervisor.conf`](../deploy/supervisor.conf) y el programador en cron:
    ```
    * * * * * cd /var/www/farmadev/current && php artisan schedule:run >> /dev/null 2>&1
    ```
6. Si la instalación usa tiempo real, llena `REVERB_*` con valores propios (`php artisan reverb:install` los genera) y pon `BROADCAST_CONNECTION=reverb`. Como `VITE_REVERB_*` se leen al compilar, despliega de nuevo después de cambiarlos.

7. Asistente de IA (opcional): en el panel, Asistente IA, el administrador elige proveedor, modelo y carga su propia llave. Se guarda cifrada con la `APP_KEY`: si algún día cambias la `APP_KEY`, vuelve a cargar la llave. Cada pregunta se cobra en la cuenta del proveedor del cliente.
8. Respaldos: además de la base de datos, respalda `shared/storage/app` (las facturas subidas en la bandeja de facturación van en el disco privado y las imágenes de la tienda en `public`).

## Actualizar

```bash
deploy/deploy.sh main        # o una etiqueta: deploy/deploy.sh v1.2.0
```

El script descarga la versión, instala dependencias, compila el panel, corre migraciones, `farmadev:permisos` y `farmadev:catalogos`, arma las cachés y solo al final cambia el enlace `current`. Las colas y Reverb se reinician para tomar el código nuevo.

Para que no haya tiempo fuera, las migraciones deben ser compatibles con la versión anterior durante unos segundos (agregar columnas antes de usarlas, quitar las viejas en un despliegue posterior).

Después de cada despliegue, `php artisan farmadev:verificar` revisa que la instalación siga lista para producción (ver [produccion.md](produccion.md)).

## Volver atrás

```bash
deploy/deploy.sh --volver
```

Regresa `current` a la versión anterior. Las migraciones no se revierten solas: si la versión nueva cambió el esquema, revisa antes qué hace falta.

## Qué queda programado

| Tarea                                                 | Frecuencia         |
| ----------------------------------------------------- | ------------------ |
| Borrar tokens de API vencidos                         | diario             |
| Limpiar trabajos fallidos de más de 7 días            | diario             |
| Limpiar lotes de colas viejos                         | diario             |
| Borrar enlaces de restablecer contraseña vencidos     | cada 15 minutos    |
| Borrar auditoría más vieja que `ACTIVITY_LOGGER_DAYS` | semanal            |
| Vencer puntos de lealtad                              | diario, 00:15      |
| Latido para `farmadev:verificar`                      | cada minuto        |
| Sincronizar con SAP (si está configurado)             | `SAP_CADA_MINUTOS` |

Los correos, avisos y la sincronización con SAP corren en la cola: el proceso `queue:work` de [`deploy/supervisor.conf`](../deploy/supervisor.conf) debe estar activo. Si los correos a una dirección fallan tres veces seguidas, se dejan de mandar a esa dirección hasta que alguien la reactive.

Ninguna tarea de mantenimiento se expone como ruta web.
