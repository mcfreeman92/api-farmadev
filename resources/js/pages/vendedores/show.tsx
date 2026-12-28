import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, fecha, pesos } from '@/lib/formato';
import { show as verCliente } from '@/routes/clientes';
import { index, meta as rutaMeta, show } from '@/routes/vendedores';

type ClienteCartera = {
    id: number;
    nombre: string;
    farmacia: string | null;
    ventas: number;
    pedidos: number;
    ultima_compra: string | null;
};

export default function Vendedor({
    periodo,
    vendedor,
    clientes,
    fuera_de_cartera,
    puedeEditar,
}: {
    periodo: string;
    vendedor: { id: number; nombre: string; meta: string | null };
    clientes: ClienteCartera[];
    fuera_de_cartera: number;
    puedeEditar: boolean;
}) {
    const form = useForm({ periodo, monto: vendedor.meta ?? '' });
    const total = clientes.reduce((s, c) => s + c.ventas, 0) + fuera_de_cartera;

    return (
        <>
            <Head title={vendedor.nombre} />
            <div className="space-y-6 p-4">
                <div>
                    <Link
                        href={index({ query: { periodo } })}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Vendedores
                    </Link>
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <Heading
                            title={vendedor.nombre}
                            description={`Vendió ${pesos(total)} en el mes${fuera_de_cartera > 0 ? `, ${pesos(fuera_de_cartera)} de clientes fuera de su cartera` : ''}.`}
                        />
                        <Input
                            type="month"
                            value={periodo}
                            aria-label="Mes"
                            className="w-44"
                            onChange={(e) =>
                                e.target.value &&
                                router.get(show(vendedor.id).url, {
                                    periodo: e.target.value,
                                })
                            }
                        />
                    </div>
                </div>
                {puedeEditar && (
                    <form
                        className="flex items-end gap-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.put(rutaMeta(vendedor.id).url, {
                                preserveScroll: true,
                            });
                        }}
                    >
                        <div className="space-y-1">
                            <label
                                htmlFor="monto"
                                className="text-sm font-medium"
                            >
                                Meta de {periodo}
                            </label>
                            <Input
                                id="monto"
                                type="number"
                                min={0}
                                step="0.01"
                                className="w-40"
                                value={form.data.monto}
                                onChange={(e) =>
                                    form.setData('monto', e.target.value)
                                }
                                placeholder="Sin meta"
                            />
                        </div>
                        <Button variant="outline" disabled={form.processing}>
                            Guardar meta
                        </Button>
                        {form.errors.monto && (
                            <p className="text-sm text-red-600">
                                {form.errors.monto}
                            </p>
                        )}
                    </form>
                )}
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Cliente</TableHead>
                                <TableHead className="text-right">
                                    Pedidos del mes
                                </TableHead>
                                <TableHead className="text-right">
                                    Ventas del mes
                                </TableHead>
                                <TableHead>Última compra</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {clientes.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={4}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No tiene clientes asignados.
                                    </TableCell>
                                </TableRow>
                            )}
                            {clientes.map((c) => (
                                <TableRow key={c.id}>
                                    <TableCell>
                                        <Link
                                            href={verCliente(c.id)}
                                            className="font-medium hover:underline"
                                        >
                                            {c.nombre}
                                        </Link>
                                        {c.farmacia && (
                                            <span className="block text-xs text-muted-foreground">
                                                {c.farmacia}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {entero(c.pedidos)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {pesos(c.ventas)}
                                    </TableCell>
                                    <TableCell>
                                        {fecha(c.ultima_compra)}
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
