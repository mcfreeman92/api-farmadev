import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { Estado } from '@/components/estado';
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
import { fechaHora } from '@/lib/formato';
import { create, edit, estado, index } from '@/routes/consultores';
import type { Paginado } from '@/types';

type Consultor = {
    id: number;
    nombre: string;
    correo: string;
    sucursal: string | null;
    activo: boolean;
    ultimo_uso: string | null;
};

export default function Consultores({
    consultores,
    filtros,
    puede,
}: {
    consultores: Paginado<Consultor>;
    filtros: { q: string };
    puede: { crear: boolean; editar: boolean; eliminar: boolean };
}) {
    const [q, setQ] = useState(filtros.q);

    const alternar = (c: Consultor) => {
        if (
            window.confirm(
                `¿${c.activo ? 'Desactivar' : 'Activar'} a ${c.nombre}?`,
            )
        ) {
            router.patch(estado(c.id).url, {}, { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="Consultores" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Consultores"
                        description="Entran solo a la tienda para ver productos y precios. No pueden hacer pedidos ni entrar al panel."
                    />
                    {puede.crear && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus /> Nuevo consultor
                            </Link>
                        </Button>
                    )}
                </div>
                <form
                    className="flex max-w-md gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        router.get(index().url, q ? { q } : {}, {
                            preserveState: true,
                        });
                    }}
                >
                    <Input
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        placeholder="Buscar por nombre o correo"
                        aria-label="Buscar"
                    />
                    <Button variant="outline">Buscar</Button>
                </form>
                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Consultor</TableHead>
                                <TableHead>Sucursal</TableHead>
                                <TableHead>Último uso</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {consultores.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay consultores.
                                    </TableCell>
                                </TableRow>
                            )}
                            {consultores.data.map((c) => (
                                <TableRow key={c.id}>
                                    <TableCell className="font-medium">
                                        {c.nombre}
                                        <span className="block text-xs font-normal text-muted-foreground">
                                            {c.correo}
                                        </span>
                                    </TableCell>
                                    <TableCell>{c.sucursal ?? '—'}</TableCell>
                                    <TableCell>
                                        {fechaHora(c.ultimo_uso)}
                                    </TableCell>
                                    <TableCell>
                                        <Estado
                                            clave={
                                                c.activo ? 'activo' : 'inactivo'
                                            }
                                            nombre={
                                                c.activo ? 'Activo' : 'Inactivo'
                                            }
                                        />
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            {puede.editar && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    asChild
                                                >
                                                    <Link
                                                        href={edit(c.id)}
                                                        aria-label={`Editar ${c.nombre}`}
                                                    >
                                                        <Pencil />
                                                    </Link>
                                                </Button>
                                            )}
                                            {puede.eliminar && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => alternar(c)}
                                                >
                                                    {c.activo
                                                        ? 'Desactivar'
                                                        : 'Activar'}
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
                <Paginacion pagina={consultores} />
            </div>
        </>
    );
}

Consultores.layout = {
    breadcrumbs: [{ title: 'Consultores', href: index() }],
};
