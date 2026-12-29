import { Head, Link, router } from '@inertiajs/react';
import { Pencil, Plus, Search, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { FiltroSelect } from '@/components/filtro-select';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, fecha, pesos } from '@/lib/formato';
import { create, destroy, edit, index } from '@/routes/promociones';
import type { Paginado } from '@/types';

type Promocion = {
    id: number;
    nombre: string;
    etiqueta: string;
    tipo: string;
    producto: string | null;
    sku: string | null;
    sucursal: string;
    jerarquia: number;
    inicia_el: string;
    termina_el: string;
    origen: string;
    piezas: number;
    pedidos: number;
    ahorro: number;
    venta: number;
};

const TIPOS = [
    { valor: 'normal', nombre: 'Descuento' },
    { valor: 'volumen', nombre: 'Por volumen' },
    { valor: 'axb', nombre: 'Lleva A paga B' },
];

export default function Promociones({
    promociones,
    filtros,
    puedeCrear,
}: {
    promociones: Paginado<Promocion>;
    filtros: { q: string; estado: string; tipo: string };
    puedeCrear: boolean;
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
            <Head title="Promociones" />
            <div className="space-y-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <Heading
                        title="Promociones"
                        description="Si un producto tiene varias, gana la de mayor jerarquía; en volumen, el escalón más alto que alcanza la cantidad."
                    />
                    {puedeCrear && (
                        <Button asChild>
                            <Link href={create()}>
                                <Plus /> Nueva promoción
                            </Link>
                        </Button>
                    )}
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={valores.estado}
                        onValueChange={(v) => v && aplicar({ estado: v })}
                    >
                        <ToggleGroupItem value="vigentes">
                            Vigentes
                        </ToggleGroupItem>
                        <ToggleGroupItem value="futuras">
                            Próximas
                        </ToggleGroupItem>
                        <ToggleGroupItem value="vencidas">
                            Vencidas
                        </ToggleGroupItem>
                    </ToggleGroup>
                    <FiltroSelect
                        etiqueta="Tipo"
                        todos="Todos los tipos"
                        valor={valores.tipo}
                        onCambio={(v) => aplicar({ tipo: v })}
                        opciones={TIPOS}
                    />
                    <form
                        onSubmit={(e: FormEvent) => {
                            e.preventDefault();
                            aplicar();
                        }}
                        className="flex min-w-64 flex-1 gap-2"
                    >
                        <div className="relative flex-1">
                            <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                            <Input
                                value={valores.q}
                                onChange={(e) =>
                                    setValores({
                                        ...valores,
                                        q: e.target.value,
                                    })
                                }
                                placeholder="Buscar por nombre o producto"
                                className="pl-8"
                                aria-label="Buscar"
                            />
                        </div>
                        <Button variant="outline">Buscar</Button>
                    </form>
                </div>

                <div className="rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Promoción</TableHead>
                                <TableHead>Producto</TableHead>
                                <TableHead>Sucursal</TableHead>
                                <TableHead>Vigencia</TableHead>
                                <TableHead className="text-right">
                                    Rendimiento
                                </TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {promociones.data.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={6}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        No hay promociones con estos filtros.
                                    </TableCell>
                                </TableRow>
                            )}
                            {promociones.data.map((p) => (
                                <TableRow key={p.id}>
                                    <TableCell>
                                        <span className="font-medium">
                                            {p.nombre}
                                        </span>
                                        <span className="block text-xs font-medium text-red-600">
                                            {p.etiqueta}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            Jerarquía {p.jerarquia}
                                            {p.origen !== 'manual' &&
                                                ` · de ${p.origen.toUpperCase()}`}
                                        </span>
                                    </TableCell>
                                    <TableCell>
                                        {p.producto}
                                        <span className="block text-xs text-muted-foreground">
                                            {p.sku}
                                        </span>
                                    </TableCell>
                                    <TableCell>{p.sucursal}</TableCell>
                                    <TableCell className="text-sm whitespace-nowrap">
                                        {fecha(p.inicia_el)} –{' '}
                                        {fecha(p.termina_el)}
                                    </TableCell>
                                    <TableCell className="text-right text-sm tabular-nums">
                                        {entero(p.piezas)} pzas en{' '}
                                        {entero(p.pedidos)} pedidos
                                        <span className="block text-xs text-muted-foreground">
                                            Venta {pesos(p.venta)} · ahorro{' '}
                                            {pesos(p.ahorro)}
                                        </span>
                                    </TableCell>
                                    <TableCell className="text-right">
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                asChild
                                            >
                                                <Link
                                                    href={edit(p.id)}
                                                    aria-label="Editar"
                                                >
                                                    <Pencil />
                                                </Link>
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Eliminar"
                                                onClick={() => {
                                                    if (
                                                        window.confirm(
                                                            `¿Eliminar la promoción ${p.nombre}?`,
                                                        )
                                                    ) {
                                                        router.delete(
                                                            destroy(p.id).url,
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        );
                                                    }
                                                }}
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                <Paginacion pagina={promociones} />
            </div>
        </>
    );
}

Promociones.layout = {
    breadcrumbs: [{ title: 'Promociones', href: index() }],
};
