import { usePage } from '@inertiajs/react';
import {
    LayoutGrid,
    ScrollText,
    Settings2,
    ShieldCheck,
    Users,
} from 'lucide-react';
import { usePuede } from '@/hooks/use-puede';
import { dashboard } from '@/routes';
import { index as auditoria } from '@/routes/sistema/auditoria';
import { edit as configuraciones } from '@/routes/sistema/configuraciones';
import { index as roles } from '@/routes/sistema/roles';
import { index as usuarios } from '@/routes/sistema/usuarios';
import type { NavGroup } from '@/types';

/**
 * Menú del panel. Cada opción declara el permiso que necesita y solo se
 * muestra si el usuario lo tiene y su módulo está encendido.
 */
export function useNavegacion(): NavGroup[] {
    const puede = usePuede();
    const { modulosActivos } = usePage().props;

    const grupos: NavGroup[] = [
        {
            title: 'Principal',
            items: [{ title: 'Panel', href: dashboard(), icon: LayoutGrid }],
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
                    title: 'Roles y permisos',
                    href: roles(),
                    icon: ShieldCheck,
                    permiso: 'roles.ver',
                },
                {
                    title: 'Configuraciones',
                    href: configuraciones(),
                    icon: Settings2,
                    permiso: 'configuraciones.ver',
                },
                {
                    title: 'Auditoría',
                    href: auditoria(),
                    icon: ScrollText,
                    permiso: 'auditoria.ver',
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
