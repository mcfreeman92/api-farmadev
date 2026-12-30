import { Link, usePage } from '@inertiajs/react';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { toUrl } from '@/lib/utils';
import type { NavGroup, NavItem } from '@/types';

export function NavMain({ groups }: { groups: NavGroup[] }) {
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const { url } = usePage();
    const conFiltro = groups
        .flatMap((g) => g.items)
        .map((i) => toUrl(i.href))
        .filter((h) => h.includes('?'));

    // Una opción con filtro (p. ej. sin stock) solo se marca en esa vista,
    // y entonces la opción general de la misma ruta no se marca.
    const activa = (item: NavItem): boolean => {
        const href = toUrl(item.href);

        if (href.includes('?')) {
            return url === href;
        }

        return isCurrentOrParentUrl(item.href) && !conFiltro.includes(url);
    };

    return (
        <>
            {groups.map((group) => (
                <SidebarGroup key={group.title} className="px-2 py-1">
                    <SidebarGroupLabel className="text-[11px] font-semibold tracking-wider text-sidebar-foreground/60 uppercase">
                        {group.title}
                    </SidebarGroupLabel>
                    <SidebarMenu>
                        {group.items.map((item) => (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={activa(item)}
                                    tooltip={{ children: item.title }}
                                    className="text-sidebar-foreground/85 data-[active=true]:bg-sidebar-primary data-[active=true]:text-sidebar-primary-foreground data-[active=true]:shadow-sm"
                                >
                                    <Link href={item.href} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                        {item.insignia !== undefined &&
                                            item.insignia > 0 && (
                                                <span className="ml-auto rounded-full bg-red-600 px-1.5 text-[11px] leading-5 font-semibold text-white group-data-[collapsible=icon]:hidden">
                                                    {item.insignia > 99
                                                        ? '99+'
                                                        : item.insignia}
                                                </span>
                                            )}
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        ))}
                    </SidebarMenu>
                </SidebarGroup>
            ))}
        </>
    );
}
