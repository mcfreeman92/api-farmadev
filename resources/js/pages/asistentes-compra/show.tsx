import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import Heading from '@/components/heading';
import { SelectorMultiple } from '@/components/selector-multiple';
import type { Elegido } from '@/components/selector-multiple';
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
import {
    asignar,
    clientes as buscarClientes,
    index,
    meta as rutaMeta,
    quitar,
    show,
} from '@/routes/asistentes-compra';

type ClienteCartera = {
    id: number;
    nombre: string;
    farmacia: string | null;
    ventas: number;
    pedidos: number;
    ultima_compra: string | null;
    atendible: boolean;
};

export default function AsistenteCompra({
    periodo,
    asistente,
    clientes,
    fuera_de_cartera,
    puedeEditar,
}: {
    periodo: string;
    asistente: { id: number; nombre: string; meta: string | null };
    clientes: ClienteCartera[];
    fuera_de_cartera: number;
    puedeEditar: boolean;
}) {
    const form = useForm({ periodo, monto: asistente.meta ?? '' });
    const nuevos = useForm<{ clientes: Elegido[] }>({ clientes: [] });
    const total = clientes.reduce((s, c) => s + c.ventas, 0) + fuera_de_cartera;

    return (
        <>
            <Head title={asistente.nombre} />
            <div className="space-y-6 p-4">
                <div>
                    <Link
                        href={index({ query: { periodo } })}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Asistentes de compra
                    </Link>
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <Heading
                            title={asistente.nombre}
                            description={`Vendió ${pesos(total)} en el mes${fuera_de_cartera > 0 ? `, ${pesos(fuera_de_cartera)} de clientes fuera de su cartera` : ''}.`}
                        />
                        <Input
                            type="month"
                            value={periodo}
                            aria-label="Mes"
                            className="w-44"
                            onChange={(e) =>
                                e.target.value &&
                                router.get(show(asistente.id).url, {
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
                            form.put(rutaMeta(asistente.id).url, {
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
                {puedeEditar && (
                    <form
                        className="max-w-xl space-y-2"
                        onSubmit={(e) => {
                            e.preventDefault();
                            nuevos.transform((d) => ({
                                clientes: d.clientes.map((c) => c.id),
                            }));
                            nuevos.post(asignar(asistente.id).url, {
                                preserveScroll: true,
                                onSuccess: () => nuevos.reset(),
                            });
                        }}
                    >
                        <label
                            htmlFor="clientes"
                            className="text-sm font-medium"
                        >
                            Asignar clientes
                        </label>
                        <SelectorMultiple
                            id="clientes"
                            url={buscarClientes(asistente.id).url}
                            valor={nuevos.data.clientes}
                            onCambio={(c) => nuevos.setData('clientes', c)}
                            placeholder="Busca por nombre, correo, farmacia o número"
                        />
                        <p className="text-xs text-muted-foreground">
                            Clientes aprobados de su sucursal. Si otro asistente
                            ya atiende a uno, deja de verlo.
                        </p>
                        {nuevos.errors.clientes && (
                            <p className="text-sm text-red-600">
                                {nuevos.errors.clientes}
                            </p>
                        )}
                        <Button
                            variant="outline"
                            disabled={
                                nuevos.processing ||
                                nuevos.data.clientes.length === 0
                            }
                        >
                            Asignar
                        </Button>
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
                                {puedeEditar && (
                                    <TableHead className="text-right">
                                        Acciones
                                    </TableHead>
                                )}
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {clientes.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={puedeEditar ? 5 : 4}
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
                                        {!c.atendible && (
                                            <span className="block text-xs text-amber-600">
                                                No lo puede atender: está
                                                inactivo, sin aprobar o en otra
                                                sucursal.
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
                                    {puedeEditar && (
                                        <TableCell className="text-right">
                                            <Button
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    window.confirm(
                                                        `¿Quitar a ${c.nombre} de su cartera?`,
                                                    ) &&
                                                    router.delete(
                                                        quitar({
                                                            asistente:
                                                                asistente.id,
                                                            cliente: c.id,
                                                        }).url,
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    )
                                                }
                                            >
                                                Quitar
                                            </Button>
                                        </TableCell>
                                    )}
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>
        </>
    );
}
