import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { estado } from '@/routes/lealtad/canjes';

type Paso = { clave: string; nombre: string };

/**
 * Menú con los pasos que siguen para un canje. Pide el motivo al cancelar o
 * rechazar, porque se le manda al cliente.
 */
export function CambiarEstadoCanje({
    canje,
}: {
    canje: { id: number; siguientes: Paso[] };
}) {
    if (canje.siguientes.length === 0) {
        return null;
    }

    const mover = (paso: Paso) => {
        const notas = ['cancelado', 'rechazado'].includes(paso.clave)
            ? window.prompt(
                  `Motivo para dejar el canje como ${paso.nombre.toLowerCase()} (se le manda al cliente, opcional):`,
              )
            : '';

        if (notas === null) {
            return;
        }

        router.patch(
            estado(canje.id).url,
            { estado: paso.clave, notas },
            { preserveScroll: true },
        );
    };

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="outline" size="sm">
                    Cambiar estado
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {canje.siguientes.map((s) => (
                    <DropdownMenuItem key={s.clave} onSelect={() => mover(s)}>
                        {s.nombre}
                    </DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
