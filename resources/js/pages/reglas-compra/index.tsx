import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { Estado } from '@/components/estado';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, fecha } from '@/lib/formato';
import { create, destroy, edit, index } from '@/routes/reglas-compra';
import type { Paginado } from '@/types';

type Regla = {
    id: number;
    nombre: string;
    resumen: string;
    productos: number;
    clientes: number;
    sucursal: string | null;
    inicia_el: string | null;
    termina_el: string | null;
    activa: boolean;
    editable: boolean;
};

function vigencia(r: Regla): string {
    if (!r.inicia_el && !r.termina_el) {
        return 'Siempre';
    }

    return [
        r.inicia_el && `desde ${fecha(r.inicia_el)}`,
        r.termina_el && `hasta ${fecha(r.termina_el)}`,
    ]
        .filter(Boolean)
        .join(' ');
}

export default function ReglasDeCompra({
    reglas,
    puedeCrear,
    puedeEditar,
    puedeEliminar,
}: {
    reglas: Paginado<Regla>;
    puedeCrear: boolean;
    puedeEditar: boolean;
    puedeEliminar: boolean;
}) {
    const eliminar = (r: Regla) => {
        if (window.confirm(`¿Eliminar la regla ${r.nombre}?`)) {
            router.delete(destroy(r.id).url, { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="Reglas de compra" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Reglas de compra"
                        description="Límites y mínimos que se revisan en el carrito y al hacer el pedido. Si varias tocan un producto, manda la más estricta."
                    />
                    {puedeCrear && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus /> Nueva regla
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="overflow-hidden rounded-lg border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Regla</TableHead>
                                <TableHead>Productos</TableHead>
                                <TableHead>Clientes</TableHead>
                                <TableHead>Vigencia</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {reglas.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Aún no hay reglas de compra.
                                    </TableCell>
                                </TableRow>
                            )}
                            {reglas.data.map((r) => (
                                <TableRow key={r.id}>
                                    <TableCell className="whitespace-normal">
                                        <span className="font-medium">
                                            {r.nombre}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {r.resumen}
                                            {r.sucursal && ` · ${r.sucursal}`}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        {r.productos === 0
                                            ? 'Todos'
                                            : entero(r.productos)}
                                    </TableCell>
                                    <TableCell>
                                        {r.clientes === 0
                                            ? 'Todos'
                                            : entero(r.clientes)}
                                    </TableCell>
                                    <TableCell>{vigencia(r)}</TableCell>
                                    <TableCell>
                                        <Estado
                                            clave={r.activa ? 'activo' : null}
                                            nombre={
                                                r.activa ? 'Activa' : 'Apagada'
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            asChild
                                        >
                                            <Link
                                                href={edit(r.id)}
                                                aria-label={
                                                    puedeEditar && r.editable
                                                        ? 'Editar'
                                                        : 'Ver'
                                                }
                                            >
                                                <Pencil />
                                            </Link>
                                        </Button>
                                        {puedeEliminar && r.editable && (
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Eliminar"
                                                onClick={() => eliminar(r)}
                                            >
                                                <Trash2 />
                                            </Button>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <Paginacion pagina={reglas} />
            </div>
        </>
    );
}

ReglasDeCompra.layout = {
    breadcrumbs: [{ title: 'Reglas de compra', href: index() }],
};
