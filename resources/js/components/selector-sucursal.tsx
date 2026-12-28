import { router, usePage } from '@inertiajs/react';
import { Store } from 'lucide-react';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { sucursal as elegirSucursal } from '@/routes/panel';

const TODAS = 'todas';

/**
 * Sucursal con la que se filtran el tablero y los listados. Quien solo ve
 * una sucursal la ve fija.
 */
export function SelectorSucursal() {
    const { panel } = usePage().props;

    if (!panel || panel.sucursales.length === 0) {
        return null;
    }

    if (!panel.puedeElegirSucursal) {
        return (
            <span className="hidden items-center gap-2 rounded-md border px-3 py-1.5 text-sm text-muted-foreground sm:flex">
                <Store className="size-4" />
                {panel.sucursales[0]?.nombre}
            </span>
        );
    }

    const cambiar = (valor: string) => {
        router.post(
            elegirSucursal().url,
            { sucursal_id: valor === TODAS ? null : Number(valor) },
            { preserveScroll: true },
        );
    };

    return (
        <Select
            value={panel.sucursal === null ? TODAS : String(panel.sucursal)}
            onValueChange={cambiar}
        >
            <SelectTrigger
                className="w-44 sm:w-56"
                aria-label="Sucursal del panel"
            >
                <Store className="size-4 text-muted-foreground" />
                <SelectValue />
            </SelectTrigger>
            <SelectContent>
                <SelectItem value={TODAS}>Todas las sucursales</SelectItem>
                {panel.sucursales.map((opcion) => (
                    <SelectItem key={opcion.id} value={String(opcion.id)}>
                        {opcion.nombre}
                    </SelectItem>
                ))}
            </SelectContent>
        </Select>
    );
}
