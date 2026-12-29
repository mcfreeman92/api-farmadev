import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { entero, fecha, pesos } from '@/lib/formato';
import { show as verCliente } from '@/routes/clientes';
import { inactivos as rutaInactivos } from '@/routes/seguimiento';
import type { Paginado } from '@/types';

type Inactivo = {
    id: number;
    nombre: string;
    correo: string;
    farmacia: string | null;
    celular: string | null;
    sucursal: string | null;
    ultima_compra: string;
    pedidos: number;
    ticket: number;
    sugerencia: string[];
};

export default function Inactivos({
    clientes,
    dias,
}: {
    clientes: Paginado<Inactivo>;
    dias: number;
}) {
    return (
        <>
            <Head title="Clientes que dejaron de comprar" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Clientes que dejaron de comprar"
                    description="Clientes con compras anteriores que no han pedido en el periodo elegido. La sugerencia son los productos que más compraban, para ofrecérselos de nuevo."
                />
                <ToggleGroup
                    type="single"
                    variant="outline"
                    value={String(dias)}
                    onValueChange={(v) =>
                        v &&
                        router.get(
                            rutaInactivos().url,
                            { dias: v },
                            { preserveState: true },
                        )
                    }
                >
                    {[30, 60, 90, 180].map((d) => (
                        <ToggleGroupItem
                            key={d}
                            value={String(d)}
                            className="px-3"
                        >
                            +{d} días
                        </ToggleGroupItem>
                    ))}
                </ToggleGroup>
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Última compra</TableHead>
                                <TableHead className="text-right">
                                    Pedidos
                                </TableHead>
                                <TableHead className="text-right">
                                    Ticket promedio
                                </TableHead>
                                <TableHead>Sugerencia de recompra</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {clientes.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Ningún cliente en este periodo.
                                    </TableCell>
                                </TableRow>
                            )}
                            {clientes.data.map((c) => (
                                <TableRow key={c.id}>
                                    <TableCell>
                                        <Link
                                            href={verCliente(c.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {c.nombre}
                                        </Link>
                                        <span className="block text-xs text-muted-foreground">
                                            {c.farmacia ?? c.correo}
                                            {c.celular && ` · ${c.celular}`}
                                        </span>
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap">
                                        {fecha(c.ultima_compra)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {entero(c.pedidos)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {pesos(c.ticket)}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {c.sugerencia.join(', ') || '—'}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
                <Paginacion pagina={clientes} />
            </div>
        </>
    );
}

Inactivos.layout = {
    breadcrumbs: [
        { title: 'Clientes que dejaron de comprar', href: rutaInactivos() },
    ],
};
