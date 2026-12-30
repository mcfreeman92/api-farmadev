import { usePage } from '@inertiajs/react';
import {
    AppWindow,
    Award,
    Bot,
    CircleUser,
    BriefcaseBusiness,
    Bell,
    Boxes,
    Building2,
    CalendarRange,
    ClipboardList,
    Coins,
    CreditCard,
    DatabaseZap,
    FileText,
    FlaskConical,
    FolderOpen,
    FolderTree,
    Gift,
    Glasses,
    Image,
    KeyRound,
    LayoutGrid,
    LogIn,
    Megaphone,
    Package,
    PackageX,
    Palette,
    Percent,
    Pill,
    Radio,
    RectangleHorizontal,
    Route,
    Scale,
    ScrollText,
    Settings2,
    Sparkles,
    Star,
    Tags,
    ShieldCheck,
    ShoppingCart,
    UserCheck,
    UserRound,
    UserX,
    Users,
    Wallet,
    Warehouse,
} from 'lucide-react';
import { usePuede } from '@/hooks/use-puede';
import { dashboard } from '@/routes';
import { edit as miCuenta } from '@/routes/profile';
import { index as asistentesCompra } from '@/routes/asistentes-compra';
import { index as archivos } from '@/routes/archivos';
import { index as asistente } from '@/routes/asistente';
import { index as bannersLogin } from '@/routes/banners-login';
import { index as calificaciones } from '@/routes/calificaciones';
import { index as clientes } from '@/routes/clientes';
import { index as consultores } from '@/routes/consultores';
import { index as facturacion } from '@/routes/facturacion';
import { index as llaves } from '@/routes/integraciones/llaves';
import { index as sap } from '@/routes/integraciones/sap';
import { index as inventario } from '@/routes/inventario';
import { canjes, resumen as resumenLealtad } from '@/routes/lealtad';
import { index as notificaciones } from '@/routes/notificaciones';
import { index as pagos } from '@/routes/pagos';
import { index as pedidos } from '@/routes/pedidos';
import { index as productos } from '@/routes/productos';
import { index as promociones } from '@/routes/promociones';
import { index as reglasCompra } from '@/routes/reglas-compra';
import { index as recursos } from '@/routes/recursos';
import { carritos, enLinea, inactivos } from '@/routes/seguimiento';
import { index as auditoria } from '@/routes/sistema/auditoria';
import { edit as configuraciones } from '@/routes/sistema/configuraciones';
import { edit as marca } from '@/routes/sistema/marca';
import { index as roles } from '@/routes/sistema/roles';
import { index as usuarios } from '@/routes/sistema/usuarios';
import type { NavGroup } from '@/types';

/**
 * Menú del panel, con los grupos del diseño de referencia. Cada opción
 * declara el permiso que necesita y solo se muestra si el usuario lo tiene
 * y su módulo está encendido.
 */
export function useNavegacion(): NavGroup[] {
    const puede = usePuede();
    const { modulosActivos, panel } = usePage().props;
    const contadores = panel?.contadores;

    const grupos: NavGroup[] = [
        {
            title: 'Principal',
            items: [
                { title: 'Dashboard', href: dashboard(), icon: LayoutGrid },
                {
                    title: 'Pedidos',
                    href: pedidos(),
                    icon: ClipboardList,
                    permiso: 'pedidos.ver',
                    insignia: contadores?.pedidos,
                },
                {
                    title: 'Productos sin stock',
                    href: productos({ query: { vista: 'sin_stock' } }),
                    icon: PackageX,
                    permiso: 'catalogo.ver',
                    insignia: contadores?.sin_stock,
                },
                {
                    title: 'Calificaciones de pedidos',
                    href: calificaciones(),
                    icon: Star,
                    permiso: 'pedidos.ver',
                },
                {
                    title: 'Productos',
                    href: productos(),
                    icon: Package,
                    permiso: 'catalogo.ver',
                },
                {
                    title: 'Promociones',
                    href: promociones(),
                    icon: Percent,
                    permiso: 'precios.ver',
                },
                {
                    title: 'Reglas de compra',
                    href: reglasCompra(),
                    icon: Scale,
                    permiso: 'precios.ver',
                },
                {
                    title: 'Categorías',
                    href: recursos('categorias'),
                    icon: FolderTree,
                    permiso: 'catalogo.ver',
                },
                {
                    title: 'Sucursales',
                    href: recursos('sucursales'),
                    icon: Building2,
                    permiso: 'sucursales.ver',
                },
            ],
        },
        {
            title: 'Operación',
            items: [
                {
                    title: 'Solicitudes de acceso',
                    href: clientes({ query: { estado: 'pendiente' } }),
                    icon: UserCheck,
                    permiso: 'clientes.ver',
                    insignia: contadores?.solicitudes_acceso,
                },
                {
                    title: 'Solicitudes de facturación',
                    href: facturacion(),
                    icon: FileText,
                    permiso: 'facturacion.ver',
                    insignia: contadores?.facturas,
                },
                {
                    title: 'Clientes en tiempo real',
                    href: enLinea(),
                    icon: Radio,
                    permiso: 'clientes.ver',
                },
                {
                    title: 'Carritos abandonados',
                    href: carritos(),
                    icon: ShoppingCart,
                    permiso: 'clientes.ver',
                },
                {
                    title: 'Clientes inactivos',
                    href: inactivos(),
                    icon: UserX,
                    permiso: 'clientes.ver',
                },
                {
                    title: 'Asistentes de compra',
                    href: asistentesCompra(),
                    icon: BriefcaseBusiness,
                    permiso: 'asistentes_compra.ver',
                },
                {
                    title: 'Inventario',
                    href: inventario(),
                    icon: Warehouse,
                    permiso: 'inventario.ver',
                },
                {
                    title: 'Rutas y horarios',
                    href: recursos('rutas'),
                    icon: Route,
                    permiso: 'clientes.ver',
                },
                {
                    title: 'Listas de precios',
                    href: recursos('listas-precios'),
                    icon: Tags,
                    permiso: 'precios.ver',
                },
                {
                    title: 'Pagos',
                    href: pagos(),
                    icon: Wallet,
                    permiso: 'pagos.ver',
                },
                {
                    title: 'Logos de pago',
                    href: recursos('metodos-pago'),
                    icon: CreditCard,
                    permiso: 'pagos.ver',
                },
                {
                    title: 'Banners de inicio',
                    href: recursos('sliders'),
                    icon: Image,
                    permiso: 'contenido.ver',
                },
                {
                    title: 'Banners de acceso',
                    href: bannersLogin(),
                    icon: LogIn,
                    permiso: 'contenido.ver',
                },
                {
                    title: 'Barra de promoción',
                    href: recursos('barras-promocion'),
                    icon: RectangleHorizontal,
                    permiso: 'contenido.ver',
                },
                {
                    title: 'Aviso emergente',
                    href: recursos('avisos'),
                    icon: AppWindow,
                    permiso: 'contenido.ver',
                },
                {
                    title: 'Avisos de compra',
                    href: recursos('notificaciones-compra'),
                    icon: Megaphone,
                    permiso: 'contenido.ver',
                },
                {
                    title: 'Resumen de lealtad',
                    href: resumenLealtad(),
                    icon: Sparkles,
                    permiso: 'lealtad.ver',
                    soloGlobal: true,
                },
                {
                    title: 'Canjes de puntos',
                    href: canjes(),
                    icon: Gift,
                    permiso: 'lealtad.ver',
                },
                {
                    title: 'Premios',
                    href: recursos('premios'),
                    icon: Award,
                    permiso: 'lealtad.ver',
                },
                {
                    title: 'Bolsas de puntos',
                    href: recursos('bolsas'),
                    icon: Coins,
                    permiso: 'lealtad.ver',
                },
                {
                    title: 'Reglas de puntos',
                    href: recursos('reglas-lealtad'),
                    icon: Boxes,
                    permiso: 'lealtad.ver',
                },
                {
                    title: 'Campañas de puntos',
                    href: recursos('campanas-lealtad'),
                    icon: CalendarRange,
                    permiso: 'lealtad.ver',
                },
            ],
        },
        {
            title: 'Catálogos',
            items: [
                {
                    title: 'Laboratorios',
                    href: recursos('laboratorios'),
                    icon: FlaskConical,
                    permiso: 'catalogo.ver',
                },
                {
                    title: 'Principios activos',
                    href: recursos('principios-activos'),
                    icon: Pill,
                    permiso: 'catalogo.ver',
                },
            ],
        },
        {
            title: 'Control y sistema',
            items: [
                {
                    title: 'Usuarios',
                    href: usuarios(),
                    icon: Users,
                    permiso: 'usuarios.ver',
                },
                {
                    title: 'Clientes',
                    href: clientes(),
                    icon: UserRound,
                    permiso: 'clientes.ver',
                },
                {
                    title: 'Consultores',
                    href: consultores(),
                    icon: Glasses,
                    permiso: 'consultores.ver',
                },
                {
                    title: 'Roles',
                    href: roles(),
                    icon: ShieldCheck,
                    permiso: 'roles.ver',
                },
                {
                    title: 'Notificaciones',
                    href: notificaciones(),
                    icon: Bell,
                    insignia: panel?.notificacionesSinLeer,
                },
                {
                    title: 'Asistente IA',
                    href: asistente(),
                    icon: Bot,
                    permiso: 'asistente.ver',
                },
                {
                    title: 'Archivos',
                    href: archivos(),
                    icon: FolderOpen,
                    permiso: 'configuraciones.ver',
                },
                { title: 'Mi cuenta', href: miCuenta(), icon: CircleUser },
                {
                    title: 'Auditoría',
                    href: auditoria(),
                    icon: ScrollText,
                    permiso: 'auditoria.ver',
                },
                {
                    title: 'Importar de SAP',
                    href: sap(),
                    icon: DatabaseZap,
                    permiso: 'integraciones.ver',
                },
                {
                    title: 'API de integración',
                    href: llaves(),
                    icon: KeyRound,
                    permiso: 'integraciones.ver',
                },
                {
                    title: 'Marca y colores',
                    href: marca(),
                    icon: Palette,
                    permiso: 'configuraciones.ver',
                },
                {
                    title: 'Configuraciones',
                    href: configuraciones(),
                    icon: Settings2,
                    permiso: 'configuraciones.ver',
                },
            ],
        },
    ];

    return grupos
        .map((grupo) => ({
            ...grupo,
            items: grupo.items.filter((item) => {
                if (item.soloGlobal && !panel?.puedeElegirSucursal) {
                    return false;
                }

                if (!item.permiso) {
                    return true;
                }

                const modulo = item.permiso.split('.')[0];

                return modulosActivos.includes(modulo) && puede(item.permiso);
            }),
        }))
        .filter((grupo) => grupo.items.length > 0);
}
