import { Head, Link, router } from '@inertiajs/react';
import { Plus, Search } from 'lucide-react';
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
import { entero, fecha, pesos } from '@/lib/formato';
import { create, edit, index } from '@/routes/productos';
import type { Paginado } from '@/types';

type Producto = {
    id: number;
    nombre: string;
    sku: string;
    imagen: string | null;
    laboratorio: string | null;
    activo: boolean;
    caducidad: string | null;
    precio: string | null;
    existencia: number;
    sucursales_con_precio: number;
};

type Opcion = { valor: string; nombre: string };

const VISTAS: Opcion[] = [
    { valor: 'sin_stock', nombre: 'Sin existencia' },
    { valor: 'sin_precio', nombre: 'Sin precio' },
    { valor: 'por_caducar', nombre: 'Caducan en 90 días' },
    { valor: 'inactivos', nombre: 'Inactivos' },
];

export default function Productos({
    productos,
    filtros,
    categorias,
    laboratorios,
    porSucursal,
    puedeCrear,
    puedeExportar,
}: {
    productos: Paginado<Producto>;
    filtros: {
        q: string;
        categoria: string;
        laboratorio: string;
        vista: string;
    };
    categorias: Opcion[];
    laboratorios: Opcion[];
    porSucursal: boolean;
    puedeCrear: boolean;
    puedeExportar: boolean;
}) {
    const [valores, setValores] = useState(filtros);

    const aplicar = (cambios: Partial<typeof filtros> = {}) => {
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

    return (
        <>
            <Head title="Productos" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Productos"
                        description={
                            porSucursal
                                ? 'Precio y existencia de la sucursal elegida arriba.'
                                : 'Existencia sumada de todas las sucursales. Elige una sucursal arriba para ver su precio.'
                        }
                    />
                    <div className="flex gap-2">
                        {puedeExportar && <BotonExportar />}
                        {puedeCrear && (
                            <Button asChild>
                                <Link href={create()}>
                                    <Plus /> Nuevo producto
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                <form
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        aplicar();
                    }}
                    className="flex flex-wrap gap-2"
                >
                    <div className="relative min-w-64 flex-1">
                        <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                        <Input
                            value={valores.q}
                            onChange={(e) =>
                                setValores({ ...valores, q: e.target.value })
                            }
                            placeholder="Buscar por nombre, SKU, código de barras o SAP"
                            className="pl-8"
                            aria-label="Buscar"
                        />
                    </div>
                    <FiltroSelect
                        etiqueta="Vista"
                        todos="Activos"
                        valor={valores.vista}
                        onCambio={(v) => aplicar({ vista: v })}
                        opciones={VISTAS}
                    />
                    <FiltroSelect
                        etiqueta="Categoría"
                        todos="Todas las categorías"
                        valor={valores.categoria}
                        onCambio={(v) => aplicar({ categoria: v })}
                        opciones={categorias}
                    />
                    <FiltroSelect
                        etiqueta="Laboratorio"
                        todos="Todos los laboratorios"
                        valor={valores.laboratorio}
                        onCambio={(v) => aplicar({ laboratorio: v })}
                        opciones={laboratorios}
                    />
                    <Button variant="outline">Buscar</Button>
                </form>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Producto</TableHead>
                                <TableHead>Laboratorio</TableHead>
                                {porSucursal && (
                                    <TableHead className="text-right">
                                        Precio
                                    </TableHead>
                                )}
                                <TableHead className="text-right">
                                    Existencia
                                </TableHead>
                                <TableHead>Estado</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {productos.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay productos con estos filtros.
                                    </TableCell>
                                </TableRow>
                            )}
                            {productos.data.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell>
                                        <Link
                                            href={edit(p.id)}
                                            className="flex items-center gap-3 hover:underline"
                                        >
                                            {p.imagen ? (
                                                <img
                                                    src={p.imagen}
                                                    alt=""
                                                    className="size-10 rounded border object-contain"
                                                />
                                            ) : (
                                                <span className="size-10 rounded border bg-muted" />
                                            )}
                                            <span>
                                                <span className="font-medium">
                                                    {p.nombre}
                                                </span>
                                                <span className="block text-xs text-muted-foreground">
                                                    {p.sku}
                                                    {p.caducidad &&
                                                        ` · caduca ${fecha(p.caducidad)}`}
                                                </span>
                                            </span>
                                        </Link>
                                    </TableCell>
                                    <TableCell>
                                        {p.laboratorio ?? '—'}
                                    </TableCell>
                                    {porSucursal && (
                                        <TableCell className="text-right tabular-nums">
                                            {p.precio === null ? (
                                                <span className="text-red-600">
                                                    Sin precio
                                                </span>
                                            ) : (
                                                pesos(p.precio)
                                            )}
                                        </TableCell>
                                    )}
                                    <TableCell
                                        className={`text-right tabular-nums ${p.existencia <= 0 ? 'text-red-600' : ''}`}
                                    >
                                        {entero(p.existencia)}
                                        {!porSucursal && (
                                            <span className="block text-xs text-muted-foreground">
                                                {p.sucursales_con_precio} con
                                                precio
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <Estado
                                            clave={
                                                p.activo ? 'activo' : 'inactivo'
                                            }
                                            nombre={
                                                p.activo ? 'Activo' : 'Inactivo'
                                            }
                                        />
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <Paginacion pagina={productos} />
            </div>
        </>
    );
}

Productos.layout = {
    breadcrumbs: [{ title: 'Productos', href: index() }],
};
