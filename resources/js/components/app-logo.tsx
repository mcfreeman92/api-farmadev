import { usePage } from '@inertiajs/react';
import { Logotipo } from '@/components/logotipo';

export default function AppLogo() {
    const { name } = usePage().props;

    return (
        <>
            <Logotipo className="size-9 group-data-[collapsible=icon]:size-8" />
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    {name}
                </span>
                <span className="truncate text-xs text-sidebar-foreground/70">
                    Panel de administración
                </span>
            </div>
        </>
    );
}
