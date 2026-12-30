import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    Campo,
    CampoAreaTexto,
    CampoCasilla,
    CampoSelect,
    CampoTexto,
} from '@/components/campos';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    index,
    precios as rutaPrecios,
    store,
    update,
} from '@/routes/productos';

type Opcion = { valor: string; nombre: string };

type Producto = {
    id: number;
    sku: string;
    codigo_barras: string;
    codigo_sap: string | null;
    nombre: string;
    descripcion_corta: string;
    descripcion: string;
    imagen: string | null;
    laboratorio_id: string;
    departamento: string;
    presentacion: string;
    piezas_por_caja: string;
    iva_tasa: string;
    costo: string;
    venta_maxima_diaria: string;
    temporada: boolean;
    remate: boolean;
    caducidad: string;
    activo: boolean;
    categorias: string[];
    principios_activos: string[];
};

type FilaPrecio = {
    sucursal_id: number;
    sucursal: string;
    precio: string;
    existencia: string;
    existencia_minima: string;
};

function Varios({
    id,
    etiqueta,
    opciones,
    elegidos,
    onCambio,
    error,
}: {
    id: string;
    etiqueta: string;
    opciones: Opcion[];
    elegidos: string[];
    onCambio: (v: string[]) => void;
    error?: string;
}) {
    return (
        <Campo
            id={id}
            etiqueta={etiqueta}
            error={error}
            className="sm:col-span-2"
        >
            <div className="grid max-h-48 gap-2 overflow-y-auto rounded-md border p-3 sm:grid-cols-3">
                {opciones.length === 0 && (
                    <p className="text-sm text-muted-foreground">
                        No hay opciones todavía.
                    </p>
                )}
                {opciones.map((o) => (
                    <label
                        key={o.valor}
                        className="flex items-center gap-2 text-sm"
                    >
                        <Checkbox
                            checked={elegidos.includes(o.valor)}
                            onCheckedChange={(m) =>
                                onCambio(
                                    m === true
                                        ? [...elegidos, o.valor]
                                        : elegidos.filter((v) => v !== o.valor),
                                )
                            }
                        />
                        {o.nombre}
                    </label>
                ))}
            </div>
        </Campo>
    );
}

export default function FormularioProducto({
    producto,
    precios,
    categorias,
    laboratorios,
    principiosActivos,
    preciosConIva,
    puede,
}: {
    producto: Producto | null;
    precios: FilaPrecio[];
    categorias: Opcion[];
    laboratorios: Opcion[];
    principiosActivos: Opcion[];
    preciosConIva: boolean;
    puede: { editar: boolean; precios: boolean; costo: boolean };
}) {
    const form = useForm({
        sku: producto?.sku ?? '',
        codigo_barras: producto?.codigo_barras ?? '',
        nombre: producto?.nombre ?? '',
        descripcion_corta: producto?.descripcion_corta ?? '',
        descripcion: producto?.descripcion ?? '',
        imagen: null as File | null,
        laboratorio_id: producto?.laboratorio_id ?? '',
        departamento: producto?.departamento ?? '',
        presentacion: producto?.presentacion ?? '',
        piezas_por_caja: producto?.piezas_por_caja ?? '',
        iva_tasa: producto?.iva_tasa ?? '0',
        costo: producto?.costo ?? '',
        venta_maxima_diaria: producto?.venta_maxima_diaria ?? '0',
        temporada: producto?.temporada ?? false,
        remate: producto?.remate ?? false,
        caducidad: producto?.caducidad ?? '',
        activo: producto?.activo ?? true,
        categorias: producto?.categorias ?? [],
        principios_activos: producto?.principios_activos ?? [],
    });
    const formPrecios = useForm({ precios });

    const guardar = (evento: FormEvent) => {
        evento.preventDefault();
        form.post(producto ? update(producto.id).url : store().url, {
            forceFormData: true,
            preserveScroll: true,
        });
    };

    const texto = (nombre: keyof typeof form.data) => ({
        id: nombre,
        valor: ((v) =>
            typeof v === 'string' || typeof v === 'number' ? String(v) : '')(
            form.data[nombre],
        ),
        onCambio: (v: string) => form.setData(nombre, v as never),
        error: form.errors[nombre],
    });

    const cambiarPrecio = (
        indice: number,
        campo: 'precio' | 'existencia' | 'existencia_minima',
        valor: string,
    ) => {
        formPrecios.setData(
            'precios',
            formPrecios.data.precios.map((f, i) =>
                i === indice ? { ...f, [campo]: valor } : f,
            ),
        );
    };

    const titulo = producto ? producto.nombre : 'Nuevo producto';

    return (
        <>
            <Head title={titulo} />
            <div className="space-y-6 p-4">
                <div>
                    <Link
                        href={index()}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Productos
                    </Link>
                    <Heading
                        title={titulo}
                        description={
                            producto?.codigo_sap
                                ? `Viene de SAP (${producto.codigo_sap}): el nombre, el IVA, los precios y la existencia se actualizan solos.`
                                : undefined
                        }
                    />
                </div>

                <div className="grid grid-cols-1 gap-4 xl:grid-cols-3">
                    <Card className="xl:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base">
                                Datos del producto
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={guardar} className="space-y-4">
                                <fieldset
                                    disabled={!puede.editar}
                                    className="grid gap-4 sm:grid-cols-2"
                                >
                                    <CampoTexto
                                        etiqueta="Nombre *"
                                        requerido
                                        className="sm:col-span-2"
                                        {...texto('nombre')}
                                    />
                                    <CampoTexto
                                        etiqueta="SKU *"
                                        requerido
                                        {...texto('sku')}
                                    />
                                    <CampoTexto
                                        etiqueta="Código de barras"
                                        {...texto('codigo_barras')}
                                    />
                                    <CampoSelect
                                        etiqueta="Laboratorio"
                                        ninguno="Sin laboratorio"
                                        opciones={laboratorios}
                                        {...texto('laboratorio_id')}
                                    />
                                    <CampoSelect
                                        etiqueta="IVA"
                                        opciones={[
                                            { valor: '0.00', nombre: '0 %' },
                                            { valor: '8.00', nombre: '8 %' },
                                            { valor: '16.00', nombre: '16 %' },
                                        ]}
                                        {...texto('iva_tasa')}
                                        valor={Number(
                                            form.data.iva_tasa,
                                        ).toFixed(2)}
                                    />
                                    <CampoTexto
                                        etiqueta="Presentación"
                                        {...texto('presentacion')}
                                    />
                                    <CampoTexto
                                        etiqueta="Departamento"
                                        {...texto('departamento')}
                                    />
                                    <CampoTexto
                                        etiqueta="Piezas por caja"
                                        tipo="number"
                                        min={1}
                                        {...texto('piezas_por_caja')}
                                    />
                                    <CampoTexto
                                        etiqueta="Venta máxima por día"
                                        tipo="number"
                                        min={0}
                                        ayuda="Piezas que un cliente puede comprar al día. 0 es sin límite."
                                        {...texto('venta_maxima_diaria')}
                                    />
                                    <CampoTexto
                                        etiqueta="Caducidad"
                                        tipo="date"
                                        {...texto('caducidad')}
                                    />
                                    {puede.costo && (
                                        <CampoTexto
                                            etiqueta="Costo"
                                            tipo="number"
                                            step="0.01"
                                            min={0}
                                            ayuda="Solo se usa para calcular ganancias; el cliente nunca lo ve."
                                            {...texto('costo')}
                                        />
                                    )}
                                    <CampoTexto
                                        etiqueta="Descripción corta"
                                        className="sm:col-span-2"
                                        {...texto('descripcion_corta')}
                                    />
                                    <CampoAreaTexto
                                        etiqueta="Descripción"
                                        className="sm:col-span-2"
                                        filas={6}
                                        {...texto('descripcion')}
                                    />
                                    <Campo
                                        id="imagen"
                                        etiqueta="Imagen principal"
                                        error={form.errors.imagen}
                                        ayuda="JPG, PNG o WebP de hasta 2 MB."
                                    >
                                        {producto?.imagen && (
                                            <img
                                                src={producto.imagen}
                                                alt=""
                                                className="mb-2 h-28 w-auto rounded border object-contain"
                                            />
                                        )}
                                        <Input
                                            id="imagen"
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            onChange={(e) =>
                                                form.setData(
                                                    'imagen',
                                                    e.target.files?.[0] ?? null,
                                                )
                                            }
                                        />
                                    </Campo>
                                    <div className="space-y-3">
                                        <CampoCasilla
                                            id="activo"
                                            etiqueta="Activo"
                                            ayuda="Inactivo no se ve ni se vende en la tienda."
                                            marcado={form.data.activo}
                                            onCambio={(v) =>
                                                form.setData('activo', v)
                                            }
                                        />
                                        <CampoCasilla
                                            id="temporada"
                                            etiqueta="De temporada"
                                            marcado={form.data.temporada}
                                            onCambio={(v) =>
                                                form.setData('temporada', v)
                                            }
                                        />
                                        <CampoCasilla
                                            id="remate"
                                            etiqueta="De remate"
                                            marcado={form.data.remate}
                                            onCambio={(v) =>
                                                form.setData('remate', v)
                                            }
                                        />
                                    </div>
                                    <Varios
                                        id="categorias"
                                        etiqueta="Categorías"
                                        opciones={categorias}
                                        elegidos={form.data.categorias}
                                        onCambio={(v) =>
                                            form.setData('categorias', v)
                                        }
                                        error={form.errors.categorias}
                                    />
                                    <Varios
                                        id="principios_activos"
                                        etiqueta="Principios activos"
                                        opciones={principiosActivos}
                                        elegidos={form.data.principios_activos}
                                        onCambio={(v) =>
                                            form.setData(
                                                'principios_activos',
                                                v,
                                            )
                                        }
                                        error={form.errors.principios_activos}
                                    />
                                </fieldset>
                                {puede.editar && (
                                    <Button disabled={form.processing}>
                                        {producto
                                            ? 'Guardar'
                                            : 'Crear producto'}
                                    </Button>
                                )}
                            </form>
                        </CardContent>
                    </Card>

                    {producto && (
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">
                                    Precio y existencia por sucursal
                                </CardTitle>
                                <p className="text-sm text-muted-foreground">
                                    Precio {preciosConIva ? 'con' : 'sin'} IVA.
                                    Sin precio, el producto no se vende en esa
                                    sucursal.
                                </p>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        formPrecios.put(
                                            rutaPrecios(producto.id).url,
                                            { preserveScroll: true },
                                        );
                                    }}
                                    className="space-y-3"
                                >
                                    <fieldset
                                        disabled={!puede.precios}
                                        className="min-w-0"
                                    >
                                        <Table className="[&_td]:px-1.5 [&_th]:px-1.5">
                                            <TableHeader>
                                                <TableRow>
                                                    <TableHead>
                                                        Sucursal
                                                    </TableHead>
                                                    <TableHead>
                                                        Precio
                                                    </TableHead>
                                                    <TableHead>
                                                        Existencia
                                                    </TableHead>
                                                    <TableHead title="Abajo de este número sale la alerta de existencia baja">
                                                        Mínimo
                                                    </TableHead>
                                                </TableRow>
                                            </TableHeader>
                                            <TableBody>
                                                {formPrecios.data.precios.map(
                                                    (fila, i) => (
                                                        <TableRow
                                                            key={
                                                                fila.sucursal_id
                                                            }
                                                        >
                                                            <TableCell className="text-sm whitespace-normal">
                                                                {fila.sucursal}
                                                            </TableCell>
                                                            <TableCell>
                                                                <Input
                                                                    type="number"
                                                                    step="0.01"
                                                                    min={0}
                                                                    value={
                                                                        fila.precio
                                                                    }
                                                                    placeholder="Sin precio"
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        cambiarPrecio(
                                                                            i,
                                                                            'precio',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    aria-label={`Precio en ${fila.sucursal}`}
                                                                    className="w-full min-w-28 md:min-w-24"
                                                                />
                                                            </TableCell>
                                                            <TableCell>
                                                                <Input
                                                                    type="number"
                                                                    min={0}
                                                                    value={
                                                                        fila.existencia
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        cambiarPrecio(
                                                                            i,
                                                                            'existencia',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    aria-label={`Existencia en ${fila.sucursal}`}
                                                                    className="w-full min-w-24 md:min-w-22"
                                                                />
                                                            </TableCell>
                                                            <TableCell>
                                                                <Input
                                                                    type="number"
                                                                    min={0}
                                                                    value={
                                                                        fila.existencia_minima
                                                                    }
                                                                    onChange={(
                                                                        e,
                                                                    ) =>
                                                                        cambiarPrecio(
                                                                            i,
                                                                            'existencia_minima',
                                                                            e
                                                                                .target
                                                                                .value,
                                                                        )
                                                                    }
                                                                    aria-label={`Existencia mínima en ${fila.sucursal}`}
                                                                    className="w-full min-w-20"
                                                                />
                                                            </TableCell>
                                                        </TableRow>
                                                    ),
                                                )}
                                            </TableBody>
                                        </Table>
                                    </fieldset>
                                    {Object.values(formPrecios.errors).length >
                                        0 && (
                                        <p className="text-sm text-red-600">
                                            Revisa los precios y existencias.
                                        </p>
                                    )}
                                    {puede.precios && (
                                        <Button
                                            disabled={formPrecios.processing}
                                        >
                                            Guardar precios
                                        </Button>
                                    )}
                                </form>
                            </CardContent>
                        </Card>
                    )}
                </div>
            </div>
        </>
    );
}

FormularioProducto.layout = {
    breadcrumbs: [{ title: 'Productos', href: index() }],
};
