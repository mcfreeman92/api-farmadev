import { usePage } from '@inertiajs/react';
import {
    Award,
    Bell,
    Boxes,
    Building2,
    ClipboardList,
    CreditCard,
    FlaskConical,
    FolderTree,
    Gift,
    Image,
    LayoutGrid,
    Megaphone,
    Package,
    PackageX,
    Percent,
    Pill,
    Route,
    ScrollText,
    Settings2,
    ShieldCheck,
    UserCheck,
    UserRound,
    Users,
} from 'lucide-react';
import { usePuede } from '@/hooks/use-puede';
import { dashboard } from '@/routes';
import { index as clientes } from '@/routes/clientes';
import { canjes } from '@/routes/lealtad';
import { index as notificaciones } from '@/routes/notificaciones';
import { index as pedidos } from '@/routes/pedidos';
import { index as productos } from '@/routes/productos';
import { index as promociones } from '@/routes/promociones';
import { index as recursos } from '@/routes/recursos';
import { index as auditoria } from '@/routes/sistema/auditoria';
import { edit as configuraciones } from '@/routes/sistema/configuraciones';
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
                    title: 'Rutas',
                    href: recursos('rutas'),
                    icon: Route,
                    permiso: 'clientes.ver',
                },
                {
                    title: 'Métodos de pago',
                    href: recursos('metodos-pago'),
                    icon: CreditCard,
                    permiso: 'pagos.ver',
                },
                {
                    title: 'Banners y avisos',
                    href: recursos('sliders'),
                    icon: Image,
                    permiso: 'contenido.ver',
                },
                {
                    title: 'Avisos de compra',
                    href: recursos('notificaciones-compra'),
                    icon: Megaphone,
                    permiso: 'contenido.ver',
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
                    title: 'Reglas de puntos',
                    href: recursos('reglas-lealtad'),
                    icon: Boxes,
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
                    title: 'Auditoría',
                    href: auditoria(),
                    icon: ScrollText,
                    permiso: 'auditoria.ver',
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
                if (!item.permiso) {
                    return true;
                }

                const modulo = item.permiso.split('.')[0];

                return modulosActivos.includes(modulo) && puede(item.permiso);
            }),
        }))
        .filter((grupo) => grupo.items.length > 0);
}
