import { Head, router } from '@inertiajs/react';
import { FiltroSelect } from '@/components/filtro-select';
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
import { entero, fechaHora } from '@/lib/formato';
import { index, movimientos as rutaMovimientos } from '@/routes/inventario';
import type { Paginado } from '@/types';

type Movimiento = {
    id: number;
    fecha: string | null;
    producto: string;
    sku: string;
    sucursal: string;
    tipo: string;
    tipo_nombre: string;
    cantidad: number;
    anterior: number;
    nueva: number;
    motivo: string | null;
    usuario: string | null;
};

export default function Movimientos({
    movimientos,
    filtros,
    tipos,
}: {
    movimientos: Paginado<Movimiento>;
    filtros: { tipo: string; producto: string };
    tipos: { valor: string; nombre: string }[];
}) {
    return (
        <>
            <Head title="Movimientos de inventario" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Movimientos de inventario"
                    description="Cada cambio de existencia, quién lo hizo y por qué."
                />
                <FiltroSelect
                    etiqueta="Tipo"
                    todos="Todos los tipos"
                    valor={filtros.tipo}
                    onCambio={(v) =>
                        router.get(
                            rutaMovimientos().url,
                            { ...filtros, tipo: v },
                            { preserveState: true },
                        )
                    }
                    opciones={tipos}
                />
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Fecha</TableHead>
                                <TableHead>Producto</TableHead>
                                <TableHead>Sucursal</TableHead>
                                <TableHead>Tipo</TableHead>
                                <TableHead className="text-right">
                                    Cambio
                                </TableHead>
                                <TableHead className="text-right">
                                    Queda
                                </TableHead>
                                <TableHead>Motivo</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {movimientos.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={7}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Sin movimientos.
                                    </TableCell>
                                </TableRow>
                            )}
                            {movimientos.data.map((m) => (
                                <TableRow key={m.id}>
                                    <TableCell className="text-sm whitespace-nowrap">
                                        {fechaHora(m.fecha)}
                                    </TableCell>
                                    <TableCell>
                                        {m.producto}
                                        <span className="block text-xs text-muted-foreground">
                                            {m.sku}
                                        </span>
                                    </TableCell>
                                    <TableCell>{m.sucursal}</TableCell>
                                    <TableCell>{m.tipo_nombre}</TableCell>
                                    <TableCell
                                        className={`text-right tabular-nums ${m.cantidad < 0 ? 'text-red-600' : 'text-emerald-600'}`}
                                    >
                                        {m.cantidad > 0 ? '+' : ''}
                                        {entero(m.cantidad)}
                                    </TableCell>
                                    <TableCell className="text-right tabular-nums">
                                        {entero(m.nueva)}
                                    </TableCell>
                                    <TableCell className="text-sm">
                                        {m.motivo}
                                        {m.usuario && (
                                            <span className="block text-xs text-muted-foreground">
                                                {m.usuario}
                                            </span>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
                <Paginacion pagina={movimientos} />
            </div>
        </>
    );
}

Movimientos.layout = {
    breadcrumbs: [
        { title: 'Inventario', href: index() },
        { title: 'Movimientos', href: rutaMovimientos() },
    ],
};
