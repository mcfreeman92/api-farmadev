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
    - Las llaves de pasarelas e integraciones (se agregan en las fases siguientes) van solo aquí.
3. Corre el primer despliegue: `deploy/deploy.sh main` (el script vive en el repo; la primera vez cópialo al servidor o clona el repo aparte).
4. Prepara la instalación y el primer administrador:
    ```bash
    cd /var/www/farmadev/current
    php artisan farmadev:instalar
    ```
    Crea permisos, roles fijos y catálogos base, y pide el nombre de la primera sucursal y los datos del administrador. La contraseña se escribe en pantalla y no queda en el historial.
5. Configura nginx con [`deploy/nginx.conf`](../deploy/nginx.conf), los procesos con [`deploy/supervisor.conf`](../deploy/supervisor.conf) y el programador en cron:
    ```
    * * * * * cd /var/www/farmadev/current && php artisan schedule:run >> /dev/null 2>&1
    ```
6. Si la instalación usa tiempo real, llena `REVERB_*` con valores propios (`php artisan reverb:install` los genera) y pon `BROADCAST_CONNECTION=reverb`. Como `VITE_REVERB_*` se leen al compilar, despliega de nuevo después de cambiarlos.

## Actualizar

```bash
deploy/deploy.sh main        # o una etiqueta: deploy/deploy.sh v1.2.0
```

El script descarga la versión, instala dependencias, compila el panel, corre migraciones, `farmadev:permisos` y `farmadev:catalogos`, arma las cachés y solo al final cambia el enlace `current`. Las colas y Reverb se reinician para tomar el código nuevo.

Para que no haya tiempo fuera, las migraciones deben ser compatibles con la versión anterior durante unos segundos (agregar columnas antes de usarlas, quitar las viejas en un despliegue posterior).

## Volver atrás

```bash
deploy/deploy.sh --volver
```

Regresa `current` a la versión anterior. Las migraciones no se revierten solas: si la versión nueva cambió el esquema, revisa antes qué hace falta.

## Qué queda programado

| Tarea                                                 | Frecuencia      |
| ----------------------------------------------------- | --------------- |
| Borrar tokens de API vencidos                         | diario          |
| Limpiar trabajos fallidos de más de 7 días            | diario          |
| Limpiar lotes de colas viejos                         | diario          |
| Borrar enlaces de restablecer contraseña vencidos     | cada 15 minutos |
| Borrar auditoría más vieja que `ACTIVITY_LOGGER_DAYS` | semanal         |

Ninguna tarea de mantenimiento se expone como ruta web.
