import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { BuscadorProducto } from '@/components/buscador-producto';
import type { ProductoElegido } from '@/components/buscador-producto';
import { CampoSelect, CampoTexto } from '@/components/campos';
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
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { entero, fecha } from '@/lib/formato';
import { index, mover, movimientos } from '@/routes/inventario';
import { buscar } from '@/routes/productos';
import { edit as editarProducto } from '@/routes/productos';
import type { Paginado } from '@/types';

type Fila = {
    producto_id: number;
    sucursal_id: number;
    sku: string;
    producto: string;
    sucursal: string;
    existencia: number;
    minima: number;
    caducidad: string | null;
};

type Alerta = 'sin_stock' | 'bajo' | 'por_caducar';
type Opcion = { valor: string; nombre: string };

const NOMBRES: Record<Alerta, string> = {
    sin_stock: 'Sin existencia',
    bajo: 'Existencia baja',
    por_caducar: 'Por caducar',
};

export default function Inventario({
    filas,
    alerta,
    q,
    conteos,
    diasCaducidad,
    tipos,
    sucursales,
    puedeMover,
}: {
    filas: Paginado<Fila>;
    alerta: Alerta;
    q: string;
    conteos: Record<Alerta, number>;
    diasCaducidad: number;
    tipos: Opcion[];
    sucursales: { id: number; nombre: string }[];
    puedeMover: boolean;
}) {
    const [busqueda, setBusqueda] = useState(q);
    const [producto, setProducto] = useState<ProductoElegido | null>(null);
    const form = useForm({
        producto_id: '',
        sucursal_id: String(sucursales[0]?.id ?? ''),
        tipo: 'entrada',
        cantidad: '',
        motivo: '',
    });

    const ir = (datos: Record<string, string>) =>
        router.get(index().url, datos, {
            preserveState: true,
            preserveScroll: true,
        });

    return (
        <>
            <Head title="Inventario" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-end justify-between gap-4">
                    <Heading
                        title="Inventario"
                        description={`Productos que se venden y necesitan atención. "Por caducar" son los que caducan en los próximos ${diasCaducidad} días.`}
                    />
                    <Button variant="outline" asChild>
                        <Link href={movimientos()}>Ver movimientos</Link>
                    </Button>
                </div>

                <div className="flex flex-wrap items-center gap-3">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={alerta}
                        onValueChange={(v) =>
                            v && ir({ alerta: v, q: busqueda })
                        }
                    >
                        {(Object.keys(NOMBRES) as Alerta[]).map((a) => (
                            <ToggleGroupItem key={a} value={a} className="px-3">
                                {NOMBRES[a]} ({entero(conteos[a])})
                            </ToggleGroupItem>
                        ))}
                    </ToggleGroup>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            ir({ alerta, q: busqueda });
                        }}
                    >
                        <Input
                            placeholder="Buscar producto o SKU"
                            value={busqueda}
                            onChange={(e) => setBusqueda(e.target.value)}
                            className="w-64"
                            aria-label="Buscar producto"
                        />
                    </form>
                </div>

                <div className="grid gap-6 xl:grid-cols-[1fr_22rem]">
                    <div className="space-y-4">
                        <div className="rounded-lg border">
                            <Table>
                                <TableHeader>
                                    <TableRow>
                                        <TableHead>Producto</TableHead>
                                        <TableHead>Sucursal</TableHead>
                                        <TableHead className="text-right">
                                            Existencia
                                        </TableHead>
                                        <TableHead className="text-right">
                                            Mínimo
                                        </TableHead>
                                        <TableHead>Caducidad</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    {filas.data.length === 0 && (
                                        <TableRow>
                                            <TableCell
                                                colSpan={5}
                                                className="py-8 text-center text-muted-foreground"
                                            >
                                                Nada que atender aquí.
                                            </TableCell>
                                        </TableRow>
                                    )}
                                    {filas.data.map((f) => (
                                        <TableRow
                                            key={`${f.producto_id}-${f.sucursal_id}`}
                                        >
                                            <TableCell>
                                                <Link
                                                    href={editarProducto(
                                                        f.producto_id,
                                                    )}
                                                    className="font-medium hover:underline"
                                                >
                                                    {f.producto}
                                                </Link>
                                                <span className="block text-xs text-muted-foreground">
                                                    {f.sku}
                                                </span>
                                            </TableCell>
                                            <TableCell>{f.sucursal}</TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {entero(f.existencia)}
                                            </TableCell>
                                            <TableCell className="text-right tabular-nums">
                                                {f.minima > 0
                                                    ? entero(f.minima)
                                                    : '—'}
                                            </TableCell>
                                            <TableCell>
                                                {fecha(f.caducidad)}
                                            </TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <Paginacion pagina={filas} />
                    </div>

                    {puedeMover && (
                        <Card className="h-fit">
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Registrar movimiento
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    className="space-y-3"
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        form.post(mover().url, {
                                            preserveScroll: true,
                                            onSuccess: () => {
                                                form.reset(
                                                    'cantidad',
                                                    'motivo',
                                                    'producto_id',
                                                );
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
                                    <CampoSelect
                                        id="sucursal_id"
                                        etiqueta="Sucursal"
                                        valor={form.data.sucursal_id}
                                        onCambio={(v) =>
                                            form.setData('sucursal_id', v)
                                        }
                                        opciones={sucursales.map((s) => ({
                                            valor: String(s.id),
                                            nombre: s.nombre,
                                        }))}
                                        error={form.errors.sucursal_id}
                                    />
                                    <CampoSelect
                                        id="tipo"
                                        etiqueta="Tipo"
                                        valor={form.data.tipo}
                                        onCambio={(v) =>
                                            form.setData('tipo', v)
                                        }
                                        opciones={tipos}
                                        ayuda="Entrada suma, salida resta y ajuste deja la existencia en la cantidad que escribas."
                                    />
                                    <CampoTexto
                                        id="cantidad"
                                        etiqueta="Cantidad"
                                        tipo="number"
                                        valor={form.data.cantidad}
                                        onCambio={(v) =>
                                            form.setData('cantidad', v)
                                        }
                                        error={form.errors.cantidad}
                                    />
                                    <CampoTexto
                                        id="motivo"
                                        etiqueta="Motivo"
                                        valor={form.data.motivo}
                                        onCambio={(v) =>
                                            form.setData('motivo', v)
                                        }
                                        error={form.errors.motivo}
                                    />
                                    <Button disabled={form.processing}>
                                        Registrar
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

Inventario.layout = {
    breadcrumbs: [{ title: 'Inventario', href: index() }],
};
