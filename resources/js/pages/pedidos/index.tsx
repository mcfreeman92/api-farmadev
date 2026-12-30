import { Head, Link, router } from '@inertiajs/react';
import { Download, Search } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Estado } from '@/components/estado';
import { FiltroSelect } from '@/components/filtro-select';
import { BotonExportar } from '@/components/boton-exportar';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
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
import { fechaHora, pesos } from '@/lib/formato';
import { index, show } from '@/routes/pedidos';
import { ventas } from '@/routes/reportes';
import type { Paginado } from '@/types';

type EstadoValor = { clave: string | null; nombre: string | null };

type Pedido = {
    id: number;
    folio: string;
    fecha: string | null;
    cliente: string | null;
    correo: string | null;
    sucursal: string | null;
    vendedor: string | null;
    total: number;
    forma_pago: string | null;
    estado_pago: EstadoValor;
    estado_envio: EstadoValor;
    entrega: string;
};

type Filtros = {
    q: string;
    estado_pago: string;
    estado_envio: string;
    canal: string;
    desde: string;
    hasta: string;
};

type Opcion = { clave: string; nombre: string };

const CANALES = [
    { valor: 'legado', nombre: 'Tienda actual' },
    { valor: 'v2', nombre: 'Tienda nueva (v2)' },
    { valor: 'panel', nombre: 'Panel' },
];

function hace(dias: number): string {
    const fecha = new Date();
    fecha.setDate(fecha.getDate() - dias);

    return fecha.toISOString().slice(0, 10);
}

export default function Pedidos({
    pedidos,
    filtros,
    estados,
    puedeExportar,
    puedeExportarLista,
}: {
    pedidos: Paginado<Pedido>;
    filtros: Filtros;
    estados: { pago: Opcion[]; envio: Opcion[] };
    puedeExportar: boolean;
    puedeExportarLista: boolean;
}) {
    const [valores, setValores] = useState<Filtros>(filtros);

    const aplicar = (cambios: Partial<Filtros> = {}) => {
        const nuevos = { ...valores, ...cambios };
        setValores(nuevos);
        router.get(
            index().url,
            Object.fromEntries(
                Object.entries(nuevos).filter(([, v]) => v !== ''),
            ),
            { preserveState: true, preserveScroll: true },
        );
    };

    const buscar = (evento: FormEvent) => {
        evento.preventDefault();
        aplicar();
    };

    const exportar = ventas({
        query: {
            desde: valores.desde || hace(30),
            hasta: valores.hasta || hace(0),
        },
    }).url;

    return (
        <>
            <Head title="Pedidos" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Pedidos"
                        description="Pedidos de la tienda, de la API nueva y los que captura el personal."
                    />
                    <div className="flex gap-2">
                        {puedeExportarLista && <BotonExportar />}
                        {puedeExportar && (
                            <Button variant="outline" asChild>
                                <a href={exportar}>
                                    <Download /> Reporte de ventas
                                </a>
                            </Button>
                        )}
                    </div>
                </div>

                <form onSubmit={buscar} className="flex flex-wrap gap-2">
                    <div className="relative min-w-64 flex-1">
                        <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                        <Input
                            value={valores.q}
                            onChange={(e) =>
                                setValores({ ...valores, q: e.target.value })
                            }
                            placeholder="Buscar por folio, cliente o correo"
                            className="pl-8"
                            aria-label="Buscar"
                        />
                    </div>
                    <FiltroSelect
                        etiqueta="Estado de pago"
                        todos="Todos los pagos"
                        valor={valores.estado_pago}
                        onCambio={(v) => aplicar({ estado_pago: v })}
                        opciones={estados.pago.map((e) => ({
                            valor: e.clave,
                            nombre: e.nombre,
                        }))}
                    />
                    <FiltroSelect
                        etiqueta="Estado de envío"
                        todos="Todos los envíos"
                        valor={valores.estado_envio}
                        onCambio={(v) => aplicar({ estado_envio: v })}
                        opciones={estados.envio.map((e) => ({
                            valor: e.clave,
                            nombre: e.nombre,
                        }))}
                    />
                    <FiltroSelect
                        etiqueta="Canal"
                        todos="Todos los canales"
                        valor={valores.canal}
                        onCambio={(v) => aplicar({ canal: v })}
                        opciones={CANALES}
                    />
                    <Input
                        type="date"
                        className="w-40"
                        value={valores.desde}
                        onChange={(e) => aplicar({ desde: e.target.value })}
                        aria-label="Desde"
                    />
                    <Input
                        type="date"
                        className="w-40"
                        value={valores.hasta}
                        onChange={(e) => aplicar({ hasta: e.target.value })}
                        aria-label="Hasta"
                    />
                    <Button variant="outline">Buscar</Button>
                </form>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Folio</TableHead>
                                <TableHead>Cliente</TableHead>
                                <TableHead>Sucursal</TableHead>
                                <TableHead className="text-right">
                                    Total
                                </TableHead>
                                <TableHead>Pago</TableHead>
                                <TableHead>Envío</TableHead>
                                <TableHead>Fecha</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {pedidos.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={7}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay pedidos con estos filtros.
                                    </TableCell>
                                </TableRow>
                            )}
                            {pedidos.data.map((pedido) => (
                                <TableRow key={pedido.id}>
                                    <TableCell className="font-medium">
                                        <Link
                                            href={show(pedido.id)}
                                            className="hover:underline"
                                        >
                                            {pedido.folio}
                                        </Link>
                                        <div className="text-xs text-muted-foreground">
                                            {pedido.entrega}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        {pedido.cliente}
                                        <div className="text-xs text-muted-foreground">
                                            {pedido.correo}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        {pedido.sucursal ?? '—'}
                                        {pedido.vendedor && (
                                            <div className="text-xs text-muted-foreground">
                                                Asistente: {pedido.vendedor}
                                            </div>
                                        )}
                                    </TableCell>
                                    <TableCell className="text-right font-medium tabular-nums">
                                        {pesos(pedido.total)}
                                        <div className="text-xs font-normal text-muted-foreground">
                                            {pedido.forma_pago ?? ''}
                                        </div>
                                    </TableCell>
                                    <TableCell>
                                        <Estado {...pedido.estado_pago} />
                                    </TableCell>
                                    <TableCell>
                                        <Estado {...pedido.estado_envio} />
                                    </TableCell>
                                    <TableCell className="text-sm whitespace-nowrap text-muted-foreground">
                                        {fechaHora(pedido.fecha)}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <Paginacion pagina={pedidos} />
            </div>
        </>
    );
}

Pedidos.layout = {
    breadcrumbs: [{ title: 'Pedidos', href: index() }],
};
