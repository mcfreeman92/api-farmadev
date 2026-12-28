import { Link, router, usePage } from '@inertiajs/react';
import { Bell } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    index as todas,
    leer,
    leerTodas,
    recientes,
} from '@/routes/notificaciones';
import type { Notificacion } from '@/types';

export function CampanaNotificaciones() {
    const { panel } = usePage().props;
    const [lista, setLista] = useState<Notificacion[] | null>(null);
    const sinLeer = panel?.notificacionesSinLeer ?? 0;

    const cargar = async (abierto: boolean) => {
        if (!abierto) {
            return;
        }

        const respuesta = await fetch(recientes().url, {
            headers: { Accept: 'application/json' },
        });

        if (respuesta.ok) {
            const datos = (await respuesta.json()) as {
                recientes: Notificacion[];
            };
            setLista(datos.recientes);
        }
    };

    const abrir = (notificacion: Notificacion) => {
        if (!notificacion.leida) {
            router.patch(
                leer(notificacion.id).url,
                {},
                { preserveScroll: true },
            );
        }

        if (notificacion.enlace) {
            router.visit(notificacion.enlace);
        }
    };

    return (
        <DropdownMenu onOpenChange={cargar}>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="relative rounded-full"
                    aria-label={`Notificaciones${sinLeer > 0 ? `, ${sinLeer} sin leer` : ''}`}
                >
                    <Bell />
                    {sinLeer > 0 && (
                        <span className="absolute -top-0.5 -right-0.5 flex min-w-4 items-center justify-center rounded-full bg-red-600 px-1 text-[10px] leading-4 font-semibold text-white">
                            {sinLeer > 99 ? '99+' : sinLeer}
                        </span>
                    )}
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-80">
                <DropdownMenuLabel className="flex items-center justify-between">
                    Notificaciones
                    {sinLeer > 0 && (
                        <button
                            type="button"
                            className="text-xs font-normal text-primary hover:underline"
                            onClick={() =>
                                router.post(
                                    leerTodas().url,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Marcar todas como leídas
                        </button>
                    )}
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                {lista === null && (
                    <p className="px-2 py-3 text-sm text-muted-foreground">
                        Cargando…
                    </p>
                )}
                {lista?.length === 0 && (
                    <p className="px-2 py-3 text-sm text-muted-foreground">
                        No tienes notificaciones.
                    </p>
                )}
                {lista?.map((notificacion) => (
                    <DropdownMenuItem
                        key={notificacion.id}
                        className="flex flex-col items-start gap-0.5"
                        onSelect={() => abrir(notificacion)}
                    >
                        <span
                            className={
                                notificacion.leida
                                    ? 'text-sm'
                                    : 'text-sm font-semibold'
                            }
                        >
                            {notificacion.titulo}
                        </span>
                        <span className="line-clamp-2 text-xs text-muted-foreground">
                            {notificacion.mensaje}
                        </span>
                    </DropdownMenuItem>
                ))}
                <DropdownMenuSeparator />
                <DropdownMenuItem asChild>
                    <Link href={todas()} className="justify-center text-sm">
                        Ver todas
                    </Link>
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
