import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';

export type BreadcrumbItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
};

export type NavItem = {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Permiso necesario para ver la opción en el menú. */
    permiso?: string;
    /** Solo para quien ve todas las sucursales. */
    soloGlobal?: boolean;
    /** Número que se muestra junto a la opción (pendientes). */
    insignia?: number;
};

export type NavGroup = {
    title: string;
    items: NavItem[];
};
