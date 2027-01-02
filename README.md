# API-farmadev

Backend y panel de administración del ecommerce, en Laravel 13. Un solo código que se instala por separado en el servidor de cada cliente, con su propia base de datos y sus módulos encendidos por configuración.

- **API** para los fronts del ecommerce (Sanctum). La [API legado](docs/api-legado.md) responde con el mismo contrato que los sistemas actuales; la [API v2](docs/api-v2.yaml), para fronts nuevos, está documentada en OpenAPI (sesión, catálogo, carrito, checkout, pedidos y pagos).
- **Panel** en React con Inertia dentro del mismo Laravel (TypeScript, Tailwind, shadcn/ui): tablero con ventas por periodo, pedidos, clientes y solicitudes de acceso, productos, promociones, listas de precios, inventario con alertas, facturación, calificaciones, lealtad, rutas y horarios, consultores, asistentes de compra con sus clientes y metas, carritos abandonados, clientes inactivos y en tiempo real, catálogos, archivos, exportación a Excel y un asistente de IA con el proveedor que elija cada cliente.
- **Roles y permisos** con `spatie/laravel-permission`: Cliente y Administrador fijos, los demás roles se crean en el panel con permisos por módulo y alcance por sucursal.

Más detalle en [docs/arquitectura.md](docs/arquitectura.md), el modelo de datos en [docs/esquema.md](docs/esquema.md), la guía de servidor en [docs/despliegue.md](docs/despliegue.md) y el paso de cada cliente a producción en [docs/produccion.md](docs/produccion.md).

## Desarrollo local

Requisitos: PHP 8.3+, Composer 2 y Node 22.

```bash
composer setup          # instala, crea .env, migra y compila el panel
php artisan db:seed     # datos de ejemplo
composer dev            # servidor, colas, logs y Vite
```

El seeder crea un catálogo de ejemplo (productos, precios por sucursal, promociones, clientes, pedidos, contenido y lealtad) y estos usuarios, todos con la contraseña `password` (solo existe fuera de producción):

| Correo                | Rol                                       |
| --------------------- | ----------------------------------------- |
| admin@example.com     | Administrador                             |
| gerente@example.com   | Gerente de sucursal (solo Sucursal Norte) |
| consultor@example.com | Consultor: solo ve la tienda              |
| asistente@example.com | Asistente de compra                       |
| cliente@example.com   | Cliente (no entra al panel)               |

## Comandos útiles

| Comando                                            | Para qué                                                                              |
| -------------------------------------------------- | ------------------------------------------------------------------------------------- |
| `composer test`                                    | Estilo (Pint), tipos (Larastan) y pruebas (Pest)                                      |
| `composer ci:check`                                | Lo mismo que corre el CI, incluido el panel                                           |
| `composer lint`                                    | Corrige el estilo de PHP                                                              |
| `npm run check:fix`                                | Corrige el estilo y lint del panel                                                    |
| `php artisan farmadev:instalar`                    | Prepara una instalación nueva y su primer administrador                               |
| `php artisan farmadev:permisos`                    | Crea los permisos de módulos nuevos (corre en cada despliegue)                        |
| `php artisan farmadev:catalogos`                   | Carga los catálogos base, como los estados de pago y envío (corre en cada despliegue) |
| `php artisan carritos:vaciar`                      | Vacía los carritos de todos los clientes                                              |
| `php artisan lealtad:historico --desde=AAAA-MM-DD` | Da puntos a pedidos anteriores a encender lealtad (`--simular` solo los cuenta)       |
| `php artisan lealtad:vencer`                       | Vence los puntos con fecha pasada (corre solo cada noche)                             |
| `php artisan sap:sincronizar`                      | Importa de SAP con las equivalencias del panel (`--ahora` para no usar la cola)       |

## Seguridad

Ninguna credencial va en el código ni en el repositorio: las del servidor van en el `.env`, que está fuera de git, y las de pago se cargan en el panel y se guardan cifradas. El CI escanea la historia completa en busca de secretos y falla si encuentra alguno.

## Licencia

Apache 2.0. Ver [LICENSE](LICENSE).
