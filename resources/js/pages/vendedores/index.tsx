import { Head, Link, router } from '@inertiajs/react';
import Heading from '@/components/heading';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, pesos } from '@/lib/formato';
import { index, show } from '@/routes/vendedores';

type Vendedor = {
    id: number;
    nombre: string;
    sucursal: string | null;
    clientes: number;
    compraron: number;
    pedidos: number;
    ventas: number;
    meta: number | null;
    avance: number | null;
};

export function Avance({ valor }: { valor: number | null }) {
    if (valor === null) {
        return <span className="text-muted-foreground">Sin meta</span>;
    }

    return (
        <div className="flex items-center gap-2">
            <div className="h-2 w-24 rounded-full bg-muted">
                <div
                    className={`h-2 rounded-full ${valor >= 100 ? 'bg-emerald-500' : 'bg-primary'}`}
                    style={{ width: `${Math.min(100, valor)}%` }}
                />
            </div>
            <span className="text-sm tabular-nums">{valor}%</span>
        </div>
    );
}

export default function Vendedores({
    periodo,
    vendedores,
}: {
    periodo: string;
    vendedores: Vendedor[];
}) {
    return (
        <>
            <Head title="Vendedores" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title="Vendedores"
                        description="Cartera, ventas del mes y avance contra su meta. Vendedor es quien tiene permiso de comprar a nombre de clientes."
                    />
                    <Input
                        type="month"
                        value={periodo}
                        aria-label="Mes"
                        className="w-44"
                        onChange={(e) =>
                            e.target.value &&
                            router.get(
                                index().url,
                                { periodo: e.target.value },
                                { preserveState: true },
                            )
                        }
                    />
                </div>
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Vendedor</TableHead>
                                <TableHead className="text-right">
                                    Cartera
                                </TableHead>
                                <TableHead className="text-right">
                                    Compraron
                                </TableHead>
                                <TableHead className="text-right">
                                    Pedidos
                                </TableHead>
                                <TableHead className="text-right">
                                    Ventas
                                </TableHead>
                                <TableHead>Meta</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {vendedores.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay vendedores. Dale a un rol el
                                        permiso de comprar a nombre de clientes.
                                    </TableCell>
                                </TableRow>
                            )}
                            {vendedores.map((v) => (
                                <TableRow key={v.id}>
                                    <TableCell>
                                        <Link
                                            href={show(v.id, {
                                                query: { periodo },
                                            })}
                                            className="font-medium hover:underline"
                                        >
                                            {v.nombre}
                                        </Link>
                                        {v.sucursal && (
                                            <span className="block text-xs text-muted-foreground">
                                                {v.sucursal}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {entero(v.clientes)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {entero(v.compraron)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {entero(v.pedidos)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {pesos(v.ventas)}
                                    </TableCell>
                                    <TableCell>
                                        <Avance valor={v.avance} />
                                        {v.meta !== null && (
                                            <span className="text-xs text-muted-foreground">
                                                de {pesos(v.meta)}
                                            </span>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>
        </>
    );
}

Vendedores.layout = {
    breadcrumbs: [{ title: 'Vendedores', href: index() }],
};
