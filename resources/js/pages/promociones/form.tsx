import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import { BuscadorProducto } from '@/components/buscador-producto';
import type { ProductoElegido } from '@/components/buscador-producto';
import {
    Campo,
    CampoAreaTexto,
    CampoSelect,
    CampoTexto,
} from '@/components/campos';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { buscar } from '@/routes/productos';
import { index, store, update } from '@/routes/promociones';

type Promocion = {
    id: number;
    nombre: string;
    descripcion: string;
    tipo: 'normal' | 'volumen' | 'axb';
    producto: ProductoElegido | null;
    sucursal_id: string;
    descuento: string;
    cantidad_minima: string;
    piezas_lleva: string;
    piezas_paga: string;
    jerarquia: string;
    inicia_el: string;
    termina_el: string;
    origen: string;
};

function etiqueta(
    tipo: string,
    descuento: string,
    minima: string,
    lleva: string,
    paga: string,
): string {
    const porcentaje = Math.round(Number(descuento || 0));

    switch (tipo) {
        case 'volumen':
            return `Por ${minima || 'N'} Piezas ${porcentaje}% de Descuento`;
        case 'axb':
            return `Si compra ${lleva || 'X'} solo paga ${paga || 'Y'}`;
        default:
            return `${porcentaje}% de Descuento`;
    }
}

export default function FormularioPromocion({
    promocion,
    sucursales,
    puedeElegirTodas,
    editable,
}: {
    promocion: Promocion | null;
    sucursales: { id: number; nombre: string }[];
    puedeElegirTodas: boolean;
    editable: boolean;
}) {
    const hoy = new Date().toISOString().slice(0, 10);
    const form = useForm({
        nombre: promocion?.nombre ?? '',
        descripcion: promocion?.descripcion ?? '',
        tipo: promocion?.tipo ?? 'normal',
        producto: promocion?.producto ?? null,
        sucursal_id:
            promocion?.sucursal_id ??
            (puedeElegirTodas ? '' : String(sucursales[0]?.id ?? '')),
        descuento: promocion?.descuento ?? '',
        cantidad_minima: promocion?.cantidad_minima ?? '',
        piezas_lleva: promocion?.piezas_lleva ?? '',
        piezas_paga: promocion?.piezas_paga ?? '',
        jerarquia: promocion?.jerarquia ?? '1',
        inicia_el: promocion?.inicia_el ?? hoy,
        termina_el: promocion?.termina_el ?? hoy,
    });

    const enviar = (evento: FormEvent) => {
        evento.preventDefault();
        form.transform((d) => ({
            ...d,
            producto: undefined,
            producto_id: d.producto?.id ?? null,
            sucursal_id: d.sucursal_id || null,
        }));

        if (promocion) {
            form.put(update(promocion.id).url, { preserveScroll: true });
        } else {
            form.post(store().url, { preserveScroll: true });
        }
    };

    const campo = (nombre: Exclude<keyof typeof form.data, 'producto'>) => ({
        id: nombre,
        valor: String(form.data[nombre] ?? ''),
        onCambio: (v: string) => form.setData(nombre, v as never),
        error: form.errors[nombre],
    });

    const titulo = promocion ? `Editar ${promocion.nombre}` : 'Nueva promoción';

    return (
        <>
            <Head title={titulo} />
            <form onSubmit={enviar} className="max-w-3xl space-y-6 p-4">
                <div>
                    <Link
                        href={index()}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Promociones
                    </Link>
                    <Heading
                        title={titulo}
                        description={
                            promocion && promocion.origen !== 'manual'
                                ? 'Viene de SAP: la siguiente sincronización puede reemplazar tus cambios.'
                                : undefined
                        }
                    />
                </div>

                <div className="rounded-lg border bg-muted/40 p-3 text-sm">
                    El cliente verá:{' '}
                    <span className="font-semibold text-red-600">
                        {etiqueta(
                            form.data.tipo,
                            form.data.descuento,
                            form.data.cantidad_minima,
                            form.data.piezas_lleva,
                            form.data.piezas_paga,
                        )}
                    </span>
                </div>

                <fieldset
                    disabled={!editable}
                    className="grid gap-4 sm:grid-cols-2"
                >
                    <CampoTexto
                        etiqueta="Nombre *"
                        requerido
                        className="sm:col-span-2"
                        {...campo('nombre')}
                    />
                    <Campo
                        id="producto"
                        etiqueta="Producto *"
                        error={
                            (form.errors as Record<string, string | undefined>)
                                .producto_id
                        }
                        className="sm:col-span-2"
                    >
                        <BuscadorProducto
                            id="producto"
                            url={buscar().url}
                            valor={form.data.producto}
                            onCambio={(p) => form.setData('producto', p)}
                        />
                    </Campo>
                    <CampoSelect
                        etiqueta="Tipo"
                        opciones={[
                            { valor: 'normal', nombre: 'Descuento por pieza' },
                            {
                                valor: 'volumen',
                                nombre: 'Descuento por volumen',
                            },
                            { valor: 'axb', nombre: 'Lleva A, paga B' },
                        ]}
                        {...campo('tipo')}
                    />
                    <CampoSelect
                        etiqueta="Sucursal"
                        ninguno={
                            puedeElegirTodas
                                ? 'Todas las sucursales'
                                : undefined
                        }
                        opciones={sucursales.map((s) => ({
                            valor: String(s.id),
                            nombre: s.nombre,
                        }))}
                        {...campo('sucursal_id')}
                    />
                    {form.data.tipo !== 'axb' && (
                        <CampoTexto
                            etiqueta="Descuento (%) *"
                            tipo="number"
                            step="0.01"
                            min={0.01}
                            max={100}
                            {...campo('descuento')}
                        />
                    )}
                    {form.data.tipo === 'volumen' && (
                        <CampoTexto
                            etiqueta="Desde cuántas piezas *"
                            tipo="number"
                            min={1}
                            ayuda="Para escalones, crea una promoción por escalón con la misma jerarquía."
                            {...campo('cantidad_minima')}
                        />
                    )}
                    {form.data.tipo === 'axb' && (
                        <>
                            <CampoTexto
                                etiqueta="Lleva (piezas) *"
                                tipo="number"
                                min={2}
                                {...campo('piezas_lleva')}
                            />
                            <CampoTexto
                                etiqueta="Paga (piezas) *"
                                tipo="number"
                                min={1}
                                {...campo('piezas_paga')}
                            />
                        </>
                    )}
                    <CampoTexto
                        etiqueta="Jerarquía *"
                        tipo="number"
                        min={0}
                        ayuda="Si hay varias promociones del producto, gana la de número mayor."
                        {...campo('jerarquia')}
                    />
                    <div />
                    <CampoTexto
                        etiqueta="Desde *"
                        tipo="date"
                        {...campo('inicia_el')}
                    />
                    <CampoTexto
                        etiqueta="Hasta *"
                        tipo="date"
                        {...campo('termina_el')}
                    />
                    <CampoAreaTexto
                        etiqueta="Descripción"
                        className="sm:col-span-2"
                        {...campo('descripcion')}
                    />
                </fieldset>

                {editable && (
                    <div className="flex gap-2">
                        <Button disabled={form.processing}>Guardar</Button>
                        <Button variant="outline" asChild>
                            <Link href={index()}>Cancelar</Link>
                        </Button>
                    </div>
                )}
            </form>
        </>
    );
}

FormularioPromocion.layout = {
    breadcrumbs: [{ title: 'Promociones', href: index() }],
};
