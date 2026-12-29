import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { Estado } from '@/components/estado';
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
import { fecha, fechaHora } from '@/lib/formato';
import { create, destroy, edit, index } from '@/routes/recursos';
import type { Paginado } from '@/types';

export type DescripcionRecurso = {
    clave: string;
    acciones: { etiqueta: string; ruta: string }[];
    singular: string;
    plural: string;
    descripcion: string;
};

type Columna = { nombre: string; etiqueta: string; tipo: string };

type Fila = { id: number; valores: Record<string, string | boolean | null> };

function Valor({
    columna,
    valor,
}: {
    columna: Columna;
    valor: Fila['valores'][string];
}) {
    if (columna.tipo === 'casilla') {
        return valor ? (
            <Estado clave="activo" nombre="Sí" />
        ) : (
            <Estado clave="inactivo" nombre="No" />
        );
    }

    if (valor === null || valor === '') {
        return <span className="text-muted-foreground">—</span>;
    }

    if (columna.tipo === 'imagen') {
        return (
            <img
                src={String(valor)}
                alt=""
                className="h-10 w-16 rounded object-cover"
            />
        );
    }

    if (columna.tipo === 'fecha') {
        return <>{fecha(String(valor))}</>;
    }

    if (columna.tipo === 'fechahora') {
        return <>{fechaHora(String(valor))}</>;
    }

    return <span className="line-clamp-2">{String(valor)}</span>;
}

export default function ListadoDeRecurso({
    recurso,
    columnas,
    filas,
    filtros,
    puede,
}: {
    recurso: DescripcionRecurso;
    columnas: Columna[];
    filas: Paginado<Fila>;
    filtros: { q: string };
    puede: {
        crear: boolean;
        editar: boolean;
        eliminar: boolean;
        exportar: boolean;
    };
}) {
    const [q, setQ] = useState(filtros.q);

    const buscar = (evento: FormEvent) => {
        evento.preventDefault();
        router.get(index(recurso.clave).url, q ? { q } : {}, {
            preserveState: true,
        });
    };

    const eliminar = (fila: Fila) => {
        if (window.confirm(`¿Eliminar este registro de ${recurso.plural}?`)) {
            router.delete(destroy([recurso.clave, fila.id]).url, {
                preserveScroll: true,
            });
        }
    };

    return (
        <>
            <Head title={recurso.plural} />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title={recurso.plural}
                        description={recurso.descripcion}
                    />
                    <div className="flex gap-2">
                        {puede.exportar && <BotonExportar />}
                        {puede.crear && (
                            <Button asChild>
                                <Link href={create(recurso.clave)}>
                                    <Plus /> Nuevo
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <form onSubmit={buscar} className="flex max-w-md gap-2">
                    <div className="relative flex-1">
                        <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Buscar"
                            className="pl-8"
                            aria-label="Buscar"
                        />
                    </div>
                    <Button variant="outline">Buscar</Button>
                </form>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                {columnas.map((c) => (
                                    <TableHead key={c.nombre}>
                                        {c.etiqueta}
                                    </TableHead>
                                ))}
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {filas.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={columnas.length + 1}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Todavía no hay registros.
                                    </TableCell>
                                </TableRow>
                            )}
                            {filas.data.map((fila) => (
                                <TableRow key={fila.id}>
                                    {columnas.map((c) => (
                                        <TableCell key={c.nombre}>
                                            <Valor
                                                columna={c}
                                                valor={fila.valores[c.nombre]}
                                            />
                                        </TableCell>
                                    ))}
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            {recurso.acciones.map((a) => (
                                                <Button
                                                    key={a.ruta}
                                                    variant="outline"
                                                    size="sm"
                                                    asChild
                                                >
                                                    <Link
                                                        href={a.ruta.replace(
                                                            '{id}',
                                                            String(fila.id),
                                                        )}
                                                    >
                                                        {a.etiqueta}
                                                    </Link>
                                                </Button>
                                            ))}
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={edit([
                                                        recurso.clave,
                                                        fila.id,
                                                    ])}
                                                    aria-label={
                                                        puede.editar
                                                            ? 'Editar'
                                                            : 'Ver'
                                                    }
                                                >
                                                    <Pencil />
                                                </Link>
                                            </Button>
                                            {puede.eliminar && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() =>
                                                        eliminar(fila)
                                                    }
                                                    aria-label="Eliminar"
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <Paginacion pagina={filas} />
            </div>
        </>
    );
}
