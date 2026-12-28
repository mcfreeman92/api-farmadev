import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { BuscadorProducto } from '@/components/buscador-producto';
import type { ProductoElegido } from '@/components/buscador-producto';
import { CampoTexto } from '@/components/campos';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { pesos } from '@/lib/formato';
import { guardar, quitar, show } from '@/routes/listas-precios';
import { buscar } from '@/routes/productos';
import { index as recursos } from '@/routes/recursos';
import type { Paginado } from '@/types';

type Fila = {
    id: number;
    producto_id: number;
    sku: string;
    producto: string;
    precio: string;
};

export default function ListaPrecios({
    lista,
    productos,
    q,
    asignada,
    puedeEditar,
}: {
    lista: { id: number; nombre: string; activa: boolean };
    productos: Paginado<Fila>;
    q: string;
    asignada: { clientes: number; rutas: string[]; sucursales: string[] };
    puedeEditar: boolean;
}) {
    const [busqueda, setBusqueda] = useState(q);
    const [producto, setProducto] = useState<ProductoElegido | null>(null);
    const form = useForm({ producto_id: '', precio: '' });
    const usos = [
        asignada.clientes > 0
            ? `${asignada.clientes} cliente${asignada.clientes > 1 ? 's' : ''}`
            : null,
        asignada.rutas.length > 0 ? `rutas ${asignada.rutas.join(', ')}` : null,
        asignada.sucursales.length > 0
            ? `sucursales ${asignada.sucursales.join(', ')}`
            : null,
    ].filter(Boolean);

    return (
        <>
            <Head title={lista.nombre} />
            <div className="space-y-6 p-4">
                <div>
                    <Link
                        href={recursos('listas-precios')}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Listas de precios
                    </Link>
                    <Heading
                        title={
                            lista.nombre + (lista.activa ? '' : ' (inactiva)')
                        }
                        description={
                            (usos.length > 0
                                ? `Se usa en ${usos.join('; ')}. `
                                : 'Aún no está asignada. ') +
                            'Precio con o sin IVA igual que en las sucursales. Los productos que no estén aquí usan su precio normal.'
                        }
                    />
                </div>
                <div className="grid gap-6 xl:grid-cols-[1fr_22rem]">
                    <div className="space-y-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                router.get(
                                    show(lista.id).url,
                                    { q: busqueda },
                                    { preserveState: true },
                                );
                            }}
                        >
                            <Input
                                placeholder="Buscar en la lista"
                                value={busqueda}
                                onChange={(e) => setBusqueda(e.target.value)}
                                className="w-64"
                                aria-label="Buscar en la lista"
                            />
                        </form>
                        <div className="rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Producto</TableHead>
                                        <TableHead className="text-right">
                                            Precio de lista
                                        </TableHead>
                                        <TableHead className="w-12" />
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {productos.data.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={3}
                                                className="py-8 text-center text-muted-foreground"
                                            >
                                                La lista no tiene productos.
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {productos.data.map((f) => (
                                        <TableRow key={f.id}>
                                            <TableCell>
                                                {f.producto}
                                                <span className="block text-xs text-muted-foreground">
                                                    {f.sku}
                                                </span>
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {pesos(f.precio)}
                                            </TableCell>
                                            <TableCell>
                                                {puedeEditar && (
                                                    <Button
                                                        variant="ghost"
                                                        size="icon"
                                                        aria-label={`Quitar ${f.producto}`}
                                                        onClick={() =>
                                                            router.delete(
                                                                quitar({
                                                                    lista: lista.id,
                                                                    fila: f.id,
                                                                }).url,
                                                                {
                                                                    preserveScroll: true,
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <Trash2 className="size-4" />
                                                    </Button>
                                                )}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Paginacion pagina={productos} />
                    </div>
                    {puedeEditar && (
                        <Card className="h-fit">
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Agregar o cambiar un precio
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        form.put(guardar(lista.id).url, {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                form.reset();
                                                setProducto(null);
                                            },
                                        });
                                    }}
                                >
                                    <div className="space-y-2">
                                        <Label htmlFor="producto">
                                            Producto
                                        </Label>
                                        <BuscadorProducto
                                            id="producto"
                                            url={buscar().url}
                                            valor={producto}
                                            onCambio={(p) => {
                                                setProducto(p);
                                                form.setData(
                                                    'producto_id',
                                                    p ? String(p.id) : '',
                                                );
                                            }}
                                        />
                                        {form.errors.producto_id && (
                                            <p className="text-sm text-red-600">
                                                {form.errors.producto_id}
                                            </p>
                                        )}
                                    </div>
                                    <CampoTexto
                                        id="precio"
                                        etiqueta="Precio"
                                        tipo="number"
                                        step="0.01"
                                        valor={form.data.precio}
                                        onCambio={(v) =>
                                            form.setData('precio', v)
                                        }
                                        error={form.errors.precio}
                                    />
                                    <Button disabled={form.processing}>
                                        Guardar
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </>
    );
}
