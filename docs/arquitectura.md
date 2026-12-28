# Arquitectura

Un solo código en Laravel 13 que se instala por separado para cada cliente. Cada instalación tiene su base de datos, su `.env` y sus módulos encendidos.

## Piezas

| Pieza               | Qué es                                                                                                                                                                                                                                                                                                                                                                 |
| ------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| API                 | Rutas en `routes/api.php` con Sanctum (tokens con vencimiento) y el limitador `api`. La API legado (`app/Modules/ApiLegado`) traduce los módulos al contrato de hoy; ver [api-legado.md](api-legado.md). La API v2 (`/api/v2`, `app/Modules/ApiV2`, rutas en `routes/api_v2.php`) sigue [api-v2.yaml](api-v2.yaml) y responde errores como `application/problem+json`. |
| Panel               | React con Inertia dentro del mismo Laravel (kit oficial: TypeScript, Tailwind, shadcn/ui, Fortify con verificación en dos pasos). Rutas en `routes/web.php`.                                                                                                                                                                                                           |
| Colas y programador | Cola en base de datos (o Redis) y `routes/console.php` para las tareas periódicas.                                                                                                                                                                                                                                                                                     |
| Tiempo real         | Laravel Reverb. El panel solo se conecta si la instalación tiene `VITE_REVERB_APP_KEY`.                                                                                                                                                                                                                                                                                |

## Módulos

`app/Modules/Modulo.php` declara los módulos y sus permisos (`<modulo>.<accion>`):

- De negocio, encendidos por instalación (`FARMADEV_MODULOS` o la pantalla de Configuraciones): Catálogo, Precios, Carrito, Pedidos, Pagos, Clientes, Contenido, Lealtad, Integraciones y Reportes.
- De sistema, siempre encendidos: Usuarios, Roles, Sucursales, Configuraciones y Auditoría.

El código de cada módulo vive en `app/Modules/<Nombre>/`, agrupado por tema y no por tipo de archivo: el modelo, el controlador, el Form Request y la política de algo están juntos. Lo de sistema está en `app/Modules/Sistema/` (Acceso, Usuarios, Configuracion, Auditoria).

Un módulo apagado desaparece del menú y del editor de roles; sus permisos siguen existiendo para que nadie los pierda si se vuelve a encender.

## Roles y permisos

Con `spatie/laravel-permission`:

- **Cliente**: fijo, con ese nombre exacto porque los fronts actuales lo buscan así. Solo tiene `acceso.ecommerce`.
- **Administrador**: fijo, tiene todo. No se le asignan permisos: `Gate::before` le da cualquier permiso `modulo.accion`, y las políticas siguen corriendo para reglas como no borrar un rol fijo.
- **Los demás** se crean en el panel con permisos por módulo (ver, crear, editar, eliminar, exportar), `acceso.panel` y `acceso.ecommerce`, y un alcance: todas las sucursales o solo la del usuario.

Reglas que se cuidan en el servidor:

- Solo entra al panel un usuario activo con `acceso.panel` (o Administrador). Si pierde el acceso con la sesión abierta, se le saca.
- Quien tiene alcance por sucursal solo ve y gestiona usuarios de su sucursal.
- Nadie puede dar un rol con permisos que él no tiene, ni un rol global si su alcance es por sucursal; Administrador solo lo da otro Administrador.
- Los usuarios no se borran: se desactivan, y al desactivarlos se les cortan los tokens de API.

`php artisan farmadev:permisos` crea permisos y roles fijos, y `php artisan farmadev:catalogos` los catálogos base (estados de pago y envío). Los dos son idempotentes y corren en cada despliegue.

## Precios

`App\Modules\Precios\MotorPrecios` es el único lugar donde se calcula un importe: carrito, pedido, PDF, lealtad y las dos APIs lo usan. Parte del precio con IVA (lo suma si la instalación carga precios sin IVA), elige la promoción vigente de mayor jerarquía y, en las de volumen, el escalón más alto que alcanza la cantidad. La API legado solo cambia la forma (precios sin IVA, etiquetas de antes) con `App\Modules\ApiLegado\PreciosLegado`.

## Pedidos, pagos y lealtad

- **Crear un pedido** pasa siempre por `Pedidos\Crear\RevisarPedido` (precio en la sucursal, existencia, venta máxima diaria, compra mínima, direcciones del cliente) y `CrearPedido` (una transacción, totales guardados por línea, idempotencia por clave). La API legado, la v2 y el panel usan las mismas dos clases.
- **El estado de pago** nace en Pendiente y solo lo cambia `Pagos\RegistrarPago`, que llaman las pasarelas (al volver el cliente, por su webhook verificado) o el panel. Un pago aprobado marca Pagado solo si cubre el total; un aviso viejo no regresa un pago aprobado.
- **Eventos**: `PedidoCreado`, `PedidoPagado` y `PagoRevertido` disparan los puntos de lealtad (pendientes al crear, acreditados al pagar, cancelados si se rechaza) y los avisos por campana y correo.
- **Correos**: van por la cola. `Sistema\Correos\ControlDeCorreos` registra cada envío y suspende un tipo de correo tras tres fallos seguidos.
- **SAP Business One** (opcional): `Integraciones\Sap` trae artículos, precio de una lista y existencia por almacén en un trabajo de cola. Las credenciales van en el `.env` y la verificación TLS nunca se apaga.
- **PDF y reportes**: `Reportes\Pdf\DocumentosPdf` (pedido carta, ticket de 80 mm, catálogo de precios y de ofertas por sucursal) y `Reportes\ReporteVentas` (CSV para Excel, por pedido o por producto, limitado a la sucursal de quien lo pide).

## Datos

El esquema completo, sus decisiones y dónde cae cada dato de los sistemas actuales están en [esquema.md](esquema.md).

## Configuración por instalación

`config/farmadev.php` toma los valores del `.env`. La pantalla de Configuraciones guarda en la tabla `ajustes` los que el cliente puede cambiar (marca y datos de contacto, zona horaria, remitente de correos, módulos, pasarelas, si los precios incluyen IVA, compra mínima y con qué front es compatible la API legado) y `App\Modules\Sistema\Configuracion\Ajustes` los aplica sobre `config()` al arrancar. Las credenciales nunca se guardan ahí: solo en el `.env` del servidor.

## Auditoría

`spatie/laravel-activitylog` registra quién creó, cambió o borró usuarios, roles, sucursales y ajustes, y los cambios de permisos y roles asignados. Nunca guarda contraseñas ni secretos de 2FA. Se ve en Sistema → Auditoría con el permiso `auditoria.ver`.

## Calidad

- Pest para pruebas (`php artisan test`), Pint para estilo, Larastan nivel 7 para tipos.
- Vite+ (`npm run check`, con Oxlint y su formateador) y `tsc` para el panel. El kit oficial cambió ESLint y Prettier por Vite+; se conservó.
- En el CI: todo lo anterior, `composer audit`, `npm audit` y un escaneo de secretos con Gitleaks sobre toda la historia.
- Fuera de producción, una consulta perezosa (N+1) o un atributo descartado hace fallar la prueba.
