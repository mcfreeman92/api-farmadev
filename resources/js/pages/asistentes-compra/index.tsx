import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { Estado } from '@/components/estado';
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
import { entero, pesos } from '@/lib/formato';
import { create, edit, estado, index, show } from '@/routes/asistentes-compra';

type Asistente = {
    id: number;
    nombre: string;
    correo: string;
    sucursal: string | null;
    activo: boolean;
    gestionable: boolean;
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

export default function AsistentesCompra({
    periodo,
    asistentes,
    puede,
}: {
    periodo: string;
    asistentes: Asistente[];
    puede: { crear: boolean; editar: boolean; eliminar: boolean };
}) {
    const alternar = (a: Asistente) => {
        if (
            window.confirm(
                `¿${a.activo ? 'Desactivar' : 'Activar'} a ${a.nombre}?`,
            )
        ) {
            router.patch(estado(a.id).url, {}, { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="Asistentes de compra" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title="Asistentes de compra"
                        description="Atienden a los clientes que les asignas: entran a la tienda solo a nombre de ellos y en el panel solo ven sus datos."
                    />
                    <div className="flex flex-wrap gap-2">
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
                        {puede.crear && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus /> Nuevo asistente
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Asistente</TableHead>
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
                                <TableHead>Estado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {asistentes.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={8}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay asistentes de compra.
                                    </TableCell>
                                </TableRow>
                            )}
                            {asistentes.map((v) => (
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
                                        <span className="block text-xs text-muted-foreground">
                                            {[v.correo, v.sucursal]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </span>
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
                                    <TableCell>
                                        <Estado
                                            clave={
                                                v.activo ? 'activo' : 'inactivo'
                                            }
                                            nombre={
                                                v.activo ? 'Activo' : 'Inactivo'
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {v.gestionable ? (
                                            <div className="flex justify-end gap-1">
                                                {puede.editar && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        asChild
                                                    >
                                                        <Link
                                                            href={edit(v.id)}
                                                            aria-label={`Editar ${v.nombre}`}
                                                        >
                                                            <Pencil />
                                                        </Link>
                                                    </Button>
                                                )}
                                                {puede.eliminar && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        onClick={() =>
                                                            alternar(v)
                                                        }
                                                    >
                                                        {v.activo
                                                            ? 'Desactivar'
                                                            : 'Activar'}
                                                    </Button>
                                                )}
                                            </div>
                                        ) : (
                                            <span className="text-xs text-muted-foreground">
                                                Usuario interno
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

AsistentesCompra.layout = {
    breadcrumbs: [{ title: 'Asistentes de compra', href: index() }],
};
