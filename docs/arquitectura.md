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

- De negocio, encendidos por instalación (`FARMADEV_MODULOS` o la pantalla de Configuraciones): Catálogo, Precios, Carrito, Pedidos, Pagos, Clientes, Contenido, Lealtad, Integraciones, Reportes, Inventario, Facturación y Asistente de IA.
- De sistema, siempre encendidos: Usuarios, Roles, Sucursales, Configuraciones y Auditoría.

El código de cada módulo vive en `app/Modules/<Nombre>/`, agrupado por tema y no por tipo de archivo: el modelo, el controlador, el Form Request y la política de algo están juntos. Lo de sistema está en `app/Modules/Sistema/` (Acceso, Usuarios, Configuracion, Auditoria).

Un módulo apagado desaparece del menú y del editor de roles; sus permisos siguen existiendo para que nadie los pierda si se vuelve a encender.

## Roles y permisos

Con `spatie/laravel-permission`:

- **Cliente**: fijo, con ese nombre exacto porque los fronts actuales lo buscan así. Solo tiene `acceso.ecommerce`.
- **Administrador**: fijo, tiene todo. No se le asignan permisos: `Gate::before` le da cualquier permiso `modulo.accion`, y las políticas siguen corriendo para reglas como no borrar un rol fijo.
- **Consultor**: fijo. Solo entra a la tienda y nunca hace un pedido: no arma carrito, no compra, no paga, no canjea puntos y no opera como un cliente. El rol manda aunque la cuenta tenga otros. Lo cuidan el filtro de rutas `puede.comprar` (carrito, compra, checkout, pagos y canjes en las dos APIs; responde 403 con código `solo-consulta`), `RevisarPedido` y `Monedero`. Sus cuentas se gestionan en el módulo Consultores del panel, no en Usuarios.
- **Asistente de compra**: fijo, con alcance de sucursal (es el "Vendedor" de La Farmacia Central). Entra a la tienda solo a nombre de los clientes que tiene asignados (`clientes.vendedor_id`) y a un panel donde solo ve a esos clientes, sus pedidos y el catálogo, sin editar. El límite está en `User::soloSuCartera()`, `limitarClientes()` y `limitarPedidos()`: toda pantalla del panel que muestre clientes o pedidos debe usarlos. Si la cuenta tiene además un rol interno, manda ese. Un rol editable con el permiso de comprar a nombre de clientes atiende también a los que nadie tiene asignados. Sus cuentas, clientes y metas se gestionan en el módulo Asistentes de compra. La API de los fronts de hoy lo sigue llamando `Vendedor`.
- **Los demás** se crean en el panel con permisos por módulo (ver, crear, editar, eliminar, exportar), `acceso.panel` y `acceso.ecommerce`, y un alcance: todas las sucursales o solo la del usuario.

Reglas que se cuidan en el servidor:

- Solo entra al panel un usuario activo con `acceso.panel` (o Administrador). Si pierde el acceso con la sesión abierta, se le saca.
- Quien tiene alcance por sucursal solo ve y gestiona usuarios de su sucursal.
- Nadie puede dar un rol con permisos que él no tiene, ni un rol global si su alcance es por sucursal; Administrador solo lo da otro Administrador.
- Los usuarios no se borran: se desactivan, y al desactivarlos se les cortan los tokens de API.

`php artisan farmadev:instalar` crea además roles de ejemplo editables (Propietario, Coordinador Comercial, Responsable de Inventario y Gerente de sucursal); si ya existe un rol con ese nombre no lo toca. `php artisan farmadev:permisos` crea permisos y roles fijos, y `php artisan farmadev:catalogos` los catálogos base (estados de pago y envío). Los dos son idempotentes y corren en cada despliegue.

## Precios

`App\Modules\Precios\MotorPrecios` es el único lugar donde se calcula un importe: carrito, pedido, PDF, lealtad y las dos APIs lo usan. Si el cliente tiene una lista de precios activa con ese producto (la suya, la de su ruta o la de su sucursal, en ese orden), usa ese precio en lugar del de la sucursal. Parte del precio con IVA (lo suma si la instalación carga precios sin IVA), elige la promoción vigente de mayor jerarquía y, en las de volumen, el escalón más alto que alcanza la cantidad. La API legado solo cambia la forma (precios sin IVA, etiquetas de antes) con `App\Modules\ApiLegado\PreciosLegado`.

## Pedidos, pagos y lealtad

- **Crear un pedido** pasa siempre por `Pedidos\Crear\RevisarPedido` (precio en la sucursal, existencia, venta máxima diaria, reglas de compra, direcciones del cliente) y `CrearPedido` (una transacción, totales guardados por línea, idempotencia por clave). La API legado, la v2 y el panel usan las mismas dos clases.
- **Reglas de compra** (`Pedidos\Reglas`): el administrador arma máximos de piezas o de compras por pedido, día, semana, mes o año, y mínimos por pedido en pesos o piezas, para todos o para ciertos productos, clientes o sucursal. `ReglasDeCompra` es el único motor: lo usan el carrito y `RevisarPedido`, así que aplican en las dos APIs y en compras de un asistente a nombre de un cliente. La compra mínima general es una regla más, y la venta máxima diaria de la ficha del producto se sigue respetando: manda el límite más estricto.
- **El estado de pago** nace en Pendiente y solo lo cambia `Pagos\RegistrarPago`, que llaman las pasarelas (al volver el cliente, por su webhook verificado) o el panel. Un pago aprobado marca Pagado solo si cubre el total; un aviso viejo no regresa un pago aprobado.
- **Credenciales de pago**: se cargan en el panel (Pagos) y `Pagos\Configuracion\CredencialesDePasarelas` las guarda cifradas y las pone en `config()` al arrancar y antes de cada trabajo de la cola. Los campos de cada forma de pago se declaran en `Pagos\Pasarela`: para sumar otra se agrega ahí y se escribe su cliente.
- **Eventos**: `PedidoCreado`, `PedidoPagado` y `PagoRevertido` disparan los puntos de lealtad (pendientes al crear, acreditados al pagar, cancelados si se rechaza) y los avisos por campana y correo.
- **Lealtad** (misma lógica que Luin): el cálculo está en `Lealtad\Servicios\Acumulacion` y los saldos, canjes y vencimientos en `Lealtad\Servicios\Monedero`. Cada pedido queda anotado en `lealtad_pedidos` aunque no dé puntos. Quien ve todas las sucursales maneja el programa (bolsas, reglas, campañas, premios, ajustes, aprobar o rechazar canjes); quien tiene una sola solo prepara y entrega los canjes de la suya. Cada canje avisa al equipo de la sucursal y al cliente por campana y correo (`Lealtad\Servicios\AvisosDeCanje`). `php artisan lealtad:historico --desde=AAAA-MM-DD` registra pedidos anteriores; los pagados sin un cobro aprobado quedan en Resumen de lealtad para que un administrador decida.
- Diferencia a propósito con Luin: si el pago de un pedido se rechaza y luego se paga, el cliente recupera sus puntos (en Luin se perdían).
- **Correos**: van por la cola. `Sistema\Correos\ControlDeCorreos` registra cada envío y suspende un tipo de correo tras tres fallos seguidos.
- **SAP Business One** (opcional): `Integraciones\Sap` importa del Service Layer con las equivalencias que se definen en el panel. La conexión se guarda cifrada en la base y la verificación TLS nunca se apaga. `TraductorDeArticulo` convierte un artículo en datos de la tienda sin tocar la base, y lo comparten la importación y la vista previa. Detalle en [`importar-sap.md`](importar-sap.md).
- **API de integración**: `Integraciones\Api` deja que un sistema externo administre el catálogo con llaves propias (`llaves_integracion`), separadas de los usuarios. Contrato en [`api-integracion.md`](api-integracion.md).
- **PDF y reportes**: `Reportes\Pdf\DocumentosPdf` (pedido carta, ticket de 80 mm, catálogo de precios y de ofertas por sucursal) y `Reportes\ReporteVentas` (CSV para Excel, por pedido o por producto, limitado a la sucursal de quien lo pide).

## Panel

Cada pantalla es una página de Inertia en `resources/js/pages` con su controlador en el módulo. Lo común:

- **Sucursal global**: el selector del encabezado (`Sistema\Panel\SucursalDelPanel`) filtra listas y tablero para quien tiene alcance global; quien tiene alcance por sucursal siempre ve solo la suya.
- **Insignias del menú** (`Sistema\Panel\Contadores`): pedidos por surtir, registros por aprobar, productos sin existencia y facturas por emitir, guardadas un minuto.
- **Catálogos simples** (categorías, laboratorios, sucursales, rutas, listas de precios, contenido, lealtad): una sola pantalla genérica que se describe en `Sistema\Recursos\CatalogoDeRecursos`.
- **Banners de acceso** (`Contenido\Http\BannersLoginController`, como en Luin): programados por fechas y prioridad, con vista previa, y uno predeterminado que se muestra cuando no hay otro vigente. La tienda los lee sin sesión en `GET /api/login-banners` (forma de Luin) y `GET /api/v2/banners-acceso`. El historial de cambios sale de la auditoría.
- **Exportar a Excel**: cada listado principal se descarga con sus filtros como CSV UTF-8 con BOM (`App\Support\ExportarExcel`), con el permiso `<modulo>.exportar`.
- **Inventario**: toda existencia que cambia (panel o SAP) pasa por `Inventario\Existencias`, que deja el movimiento. Alertas de sin existencia, existencia bajo el mínimo y caducidad próxima.
- **Facturación**: al pagarse un pedido que pidió factura se abre una solicitud; el personal sube el PDF y el XML (disco privado) y el cliente recibe el aviso y la descarga desde la API v2.
- **Clientes en tiempo real**: los fronts que llaman `POST /api/actividad` (o `/api/v2/actividad`) aparecen con su pantalla y carrito; la página se refresca sola cada 15 segundos.
- **Asistente de IA** (`app/Modules/Asistente`, Laravel AI SDK): el administrador elige proveedor y modelo y carga la llave, que se guarda cifrada con la `APP_KEY` en `asistente_configuracion` y nunca vuelve al navegador. En el panel contesta con herramientas de solo lectura y los permisos de quien pregunta; en la tienda busca productos y arma una propuesta de pedido que el cliente confirma.

## Datos

El esquema completo, sus decisiones y dónde cae cada dato de los sistemas actuales están en [esquema.md](esquema.md).

## Configuración por instalación

`config/farmadev.php` toma los valores del `.env`. La pantalla de Configuraciones guarda en la tabla `ajustes` los que el cliente puede cambiar (marca y datos de contacto, zona horaria, remitente de correos, módulos, pasarelas, si los precios incluyen IVA, compra mínima y con qué front es compatible la API legado) y `App\Modules\Sistema\Configuracion\Ajustes` los aplica sobre `config()` al arrancar. Las credenciales nunca se guardan ahí: solo en el `.env` del servidor. La única excepción es la llave del asistente de IA, que el administrador carga en el panel y queda cifrada en su propia tabla, fuera de la auditoría.

## Auditoría

`spatie/laravel-activitylog` registra quién creó, cambió o borró usuarios, roles, sucursales y ajustes, y los cambios de permisos y roles asignados. Nunca guarda contraseñas ni secretos de 2FA. Se ve en Sistema → Auditoría con el permiso `auditoria.ver`.

## Calidad

- Pest para pruebas (`php artisan test`), Pint para estilo, Larastan nivel 7 para tipos.
- Vite+ (`npm run check`, con Oxlint y su formateador) y `tsc` para el panel. El kit oficial cambió ESLint y Prettier por Vite+; se conservó.
- En el CI: todo lo anterior, `composer audit`, `npm audit` y un escaneo de secretos con Gitleaks sobre toda la historia.
- Fuera de producción, una consulta perezosa (N+1) o un atributo descartado hace fallar la prueba.
