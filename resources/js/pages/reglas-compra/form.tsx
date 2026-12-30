import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { FormEvent } from 'react';
import {
    Campo,
    CampoCasilla,
    CampoSelect,
    CampoTexto,
} from '@/components/campos';
import Heading from '@/components/heading';
import { SelectorMultiple } from '@/components/selector-multiple';
import type { Elegido } from '@/components/selector-multiple';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { buscar } from '@/routes/productos';
import { clientes, index, store, update } from '@/routes/reglas-compra';

type Opcion = { valor: string; nombre: string };
type Tipo = Opcion & {
    ayuda: string;
    admite_productos: boolean;
    periodos: Opcion[];
};
type Datos = {
    nombre: string;
    tipo: string;
    valor: string;
    periodo: string;
    sumar_productos: boolean;
    sucursal_id: string;
    inicia_el: string;
    termina_el: string;
    mensaje: string;
    activa: boolean;
    productos: Elegido[];
    clientes: Elegido[];
};

export default function FormularioRegla({
    regla,
    tipos,
    sucursales,
    puedeElegirTodas,
    editable,
}: {
    regla: (Datos & { id: number }) | null;
    tipos: Tipo[];
    sucursales: { id: number; nombre: string }[];
    puedeElegirTodas: boolean;
    editable: boolean;
}) {
    const form = useForm<Datos>({
        nombre: regla?.nombre ?? '',
        tipo: regla?.tipo ?? 'max_piezas',
        valor: regla?.valor ?? '',
        periodo: regla?.periodo ?? 'dia',
        sumar_productos: regla?.sumar_productos ?? false,
        sucursal_id:
            regla?.sucursal_id ??
            (puedeElegirTodas ? '' : String(sucursales[0]?.id ?? '')),
        inicia_el: regla?.inicia_el ?? '',
        termina_el: regla?.termina_el ?? '',
        mensaje: regla?.mensaje ?? '',
        activa: regla?.activa ?? true,
        productos: regla?.productos ?? [],
        clientes: regla?.clientes ?? [],
    });
    const errores = form.errors as Record<string, string | undefined>;
    const tipo = tipos.find((t) => t.valor === form.data.tipo) ?? tipos[0];
    const enPesos = tipo.valor === 'min_monto';
    const titulo = regla ? `Editar ${regla.nombre}` : 'Nueva regla de compra';

    const enviar = (evento: FormEvent) => {
        evento.preventDefault();
        form.transform((d) => ({
            ...d,
            sucursal_id: d.sucursal_id || null,
            productos: d.productos.map((p) => p.id),
            clientes: d.clientes.map((c) => c.id),
        }));

        if (regla) {
            form.put(update(regla.id).url, { preserveScroll: true });
        } else {
            form.post(store().url, { preserveScroll: true });
        }
    };

    const cambiarTipo = (valor: string) => {
        const periodos = tipos.find((t) => t.valor === valor)?.periodos ?? [];
        const sirve = periodos.some((p) => p.valor === form.data.periodo);
        form.setData({
            ...form.data,
            tipo: valor,
            periodo: sirve
                ? form.data.periodo
                : (periodos[0]?.valor ?? 'pedido'),
        });
    };

    const campo = (
        nombre:
            | 'nombre'
            | 'valor'
            | 'periodo'
            | 'sucursal_id'
            | 'inicia_el'
            | 'termina_el'
            | 'mensaje',
    ) => ({
        id: nombre,
        valor: form.data[nombre],
        onCambio: (v: string) => form.setData(nombre, v),
        error: errores[nombre],
    });

    return (
        <>
            <Head title={titulo} />
            <form onSubmit={enviar} className="max-w-3xl space-y-6 p-4">
                <div>
                    <Link
                        href={index()}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> Reglas de compra
                    </Link>
                    <Heading title={titulo} />
                </div>

                <fieldset disabled={!editable} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Qué se permite</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <CampoTexto
                                etiqueta="Nombre *"
                                requerido
                                className="sm:col-span-2"
                                placeholder="Máximo 5 cajas al mes"
                                {...campo('nombre')}
                            />
                            <CampoSelect
                                id="tipo"
                                etiqueta="Tipo de regla"
                                className="sm:col-span-2"
                                opciones={tipos}
                                valor={form.data.tipo}
                                onCambio={cambiarTipo}
                                ayuda={tipo.ayuda}
                                error={errores.tipo}
                            />
                            <CampoTexto
                                etiqueta={
                                    enPesos
                                        ? 'Monto en pesos, con IVA *'
                                        : tipo.valor === 'max_compras'
                                          ? 'Número de compras *'
                                          : 'Piezas *'
                                }
                                tipo="number"
                                min={enPesos ? 0.01 : 1}
                                step={enPesos ? 0.01 : 1}
                                requerido
                                {...campo('valor')}
                            />
                            <CampoSelect
                                etiqueta="Periodo"
                                opciones={tipo.periodos}
                                {...campo('periodo')}
                            />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>A qué y a quién aplica</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {tipo.admite_productos && (
                                <>
                                    <Campo
                                        id="productos"
                                        etiqueta="Productos"
                                        ayuda="Sin elegir ninguno, aplica a todos."
                                        error={errores.productos}
                                    >
                                        <SelectorMultiple
                                            id="productos"
                                            url={buscar().url}
                                            valor={form.data.productos}
                                            onCambio={(v) =>
                                                form.setData('productos', v)
                                            }
                                            placeholder="Busca por nombre o SKU"
                                        />
                                    </Campo>
                                    <CampoCasilla
                                        id="sumar_productos"
                                        etiqueta="Contar todos los productos juntos"
                                        ayuda="Encendido, el límite se reparte entre todos. Apagado, cada producto tiene el suyo."
                                        marcado={form.data.sumar_productos}
                                        onCambio={(v) =>
                                            form.setData('sumar_productos', v)
                                        }
                                    />
                                </>
                            )}
                            <Campo
                                id="clientes"
                                etiqueta="Clientes"
                                ayuda="Sin elegir ninguno, aplica a cada cliente por su cuenta."
                                error={errores.clientes}
                            >
                                <SelectorMultiple
                                    id="clientes"
                                    url={clientes().url}
                                    valor={form.data.clientes}
                                    onCambio={(v) =>
                                        form.setData('clientes', v)
                                    }
                                    placeholder="Busca por nombre o correo"
                                />
                            </Campo>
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
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Vigencia y aviso</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <CampoTexto
                                etiqueta="Desde (opcional)"
                                tipo="date"
                                {...campo('inicia_el')}
                            />
                            <CampoTexto
                                etiqueta="Hasta (opcional)"
                                tipo="date"
                                {...campo('termina_el')}
                            />
                            <CampoTexto
                                etiqueta="Mensaje para el cliente (opcional)"
                                className="sm:col-span-2"
                                ayuda="Vacío, la tienda explica el límite con un texto automático."
                                {...campo('mensaje')}
                            />
                            <CampoCasilla
                                id="activa"
                                etiqueta="Regla activa"
                                marcado={form.data.activa}
                                onCambio={(v) => form.setData('activa', v)}
                            />
                        </CardContent>
                    </Card>

                    {editable && (
                        <div className="flex gap-2">
                            <Button disabled={form.processing}>Guardar</Button>
                            <Button variant="outline" asChild>
                                <Link href={index()}>Cancelar</Link>
                            </Button>
                        </div>
                    )}
                </fieldset>
            </form>
        </>
    );
}

FormularioRegla.layout = {
    breadcrumbs: [{ title: 'Reglas de compra', href: index() }],
};
