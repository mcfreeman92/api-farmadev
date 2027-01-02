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
import { SelectorMultiple } from '@/components/selector-multiple';
import type { Elegido } from '@/components/selector-multiple';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { index, store, update } from '@/routes/recursos';
import type { DescripcionRecurso } from './index';

type DefinicionCampo = {
    nombre: string;
    etiqueta: string;
    tipo:
        | 'texto'
        | 'area'
        | 'numero'
        | 'decimal'
        | 'casilla'
        | 'fecha'
        | 'fechahora'
        | 'imagen'
        | 'select'
        | 'varios'
        | 'buscador';
    requerido: boolean;
    ayuda: string | null;
    opciones: { valor: string; nombre: string }[];
    ninguno: string | null;
    url: string | null;
};

type Valor = string | boolean | string[] | Elegido[] | File | null;

export default function FormularioDeRecurso({
    recurso,
    campos,
    id,
    valores,
    editable,
}: {
    recurso: DescripcionRecurso;
    campos: DefinicionCampo[];
    id: number | null;
    valores: Record<string, Valor>;
    editable: boolean;
}) {
    const inicial: Record<string, Valor> = { ...valores };

    for (const campo of campos) {
        if (campo.tipo === 'imagen') {
            inicial[campo.nombre] = null;
        }
    }

    const form = useForm<Record<string, Valor>>(inicial);
    const titulo = id
        ? `Editar ${recurso.singular.toLowerCase()}`
        : `Nuevo: ${recurso.singular.toLowerCase()}`;

    const enviar = (evento: FormEvent) => {
        evento.preventDefault();
        form.transform((datos) => {
            const enviados = { ...datos };

            for (const campo of campos) {
                if (campo.tipo === 'buscador') {
                    enviados[campo.nombre] = (
                        datos[campo.nombre] as Elegido[]
                    ).map((e) => String(e.id));
                }
            }

            return enviados;
        });
        form.post(
            id ? update([recurso.clave, id]).url : store(recurso.clave).url,
            {
                forceFormData: true,
                preserveScroll: true,
            },
        );
    };

    const texto = (nombre: string) => {
        const valor = form.data[nombre];

        return typeof valor === 'string' || typeof valor === 'number'
            ? String(valor)
            : '';
    };

    return (
        <>
            <Head title={titulo} />
            <form onSubmit={enviar} className="max-w-3xl space-y-6 p-4">
                <div>
                    <Link
                        href={index(recurso.clave)}
                        className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                    >
                        <ArrowLeft className="size-4" /> {recurso.plural}
                    </Link>
                    <Heading title={titulo} description={recurso.descripcion} />
                </div>

                <fieldset
                    disabled={!editable}
                    className="grid gap-4 sm:grid-cols-2"
                >
                    {campos.map((campo) => {
                        const comun = {
                            id: campo.nombre,
                            etiqueta:
                                campo.etiqueta + (campo.requerido ? ' *' : ''),
                            error: form.errors[campo.nombre],
                        };
                        const ancho = ['area', 'varios', 'buscador'].includes(
                            campo.tipo,
                        )
                            ? 'sm:col-span-2'
                            : undefined;

                        switch (campo.tipo) {
                            case 'area':
                                return (
                                    <CampoAreaTexto
                                        key={campo.nombre}
                                        {...comun}
                                        className={ancho}
                                        valor={texto(campo.nombre)}
                                        onCambio={(v) =>
                                            form.setData(campo.nombre, v)
                                        }
                                    />
                                );
                            case 'casilla':
                                return (
                                    <div
                                        key={campo.nombre}
                                        className="sm:col-span-2"
                                    >
                                        <CampoCasilla
                                            id={campo.nombre}
                                            etiqueta={campo.etiqueta}
                                            ayuda={campo.ayuda ?? undefined}
                                            marcado={
                                                form.data[campo.nombre] === true
                                            }
                                            onCambio={(v) =>
                                                form.setData(campo.nombre, v)
                                            }
                                        />
                                    </div>
                                );
                            case 'select':
                                return (
                                    <CampoSelect
                                        key={campo.nombre}
                                        {...comun}
                                        ayuda={campo.ayuda ?? undefined}
                                        valor={texto(campo.nombre)}
                                        onCambio={(v) =>
                                            form.setData(campo.nombre, v)
                                        }
                                        opciones={campo.opciones}
                                        ninguno={campo.ninguno ?? undefined}
                                    />
                                );
                            case 'varios': {
                                const elegidos =
                                    (form.data[campo.nombre] as string[]) ?? [];

                                return (
                                    <Campo
                                        key={campo.nombre}
                                        {...comun}
                                        className={ancho}
                                    >
                                        <div className="grid max-h-56 gap-2 overflow-y-auto rounded-md border p-3 sm:grid-cols-2">
                                            {campo.opciones.length === 0 && (
                                                <p className="text-sm text-muted-foreground">
                                                    No hay opciones.
                                                </p>
                                            )}
                                            {campo.opciones.map((o) => (
                                                <label
                                                    key={o.valor}
                                                    className="flex items-center gap-2 text-sm"
                                                >
                                                    <Checkbox
                                                        checked={elegidos.includes(
                                                            o.valor,
                                                        )}
                                                        onCheckedChange={(m) =>
                                                            form.setData(
                                                                campo.nombre,
                                                                m === true
                                                                    ? [
                                                                          ...elegidos,
                                                                          o.valor,
                                                                      ]
                                                                    : elegidos.filter(
                                                                          (v) =>
                                                                              v !==
                                                                              o.valor,
                                                                      ),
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
                            case 'buscador':
                                return (
                                    <Campo
                                        key={campo.nombre}
                                        {...comun}
                                        className={ancho}
                                    >
                                        <SelectorMultiple
                                            id={campo.nombre}
                                            url={campo.url ?? ''}
                                            valor={
                                                form.data[
                                                    campo.nombre
                                                ] as Elegido[]
                                            }
                                            onCambio={(v) =>
                                                form.setData(campo.nombre, v)
                                            }
                                            placeholder="Escribe al menos 2 letras para buscar"
                                        />
                                    </Campo>
                                );
                            case 'imagen': {
                                const actual = valores[campo.nombre];

                                return (
                                    <Campo
                                        key={campo.nombre}
                                        {...comun}
                                        ayuda="JPG, PNG o WebP de hasta 2 MB."
                                    >
                                        {typeof actual === 'string' &&
                                            actual !== '' && (
                                                <img
                                                    src={actual}
                                                    alt=""
                                                    className="mb-2 h-24 w-auto rounded border object-contain"
                                                />
                                            )}
                                        <Input
                                            id={campo.nombre}
                                            type="file"
                                            accept="image/jpeg,image/png,image/webp"
                                            onChange={(e) =>
                                                form.setData(
                                                    campo.nombre,
                                                    e.target.files?.[0] ?? null,
                                                )
                                            }
                                        />
                                    </Campo>
                                );
                            }
                            default:
                                return (
                                    <CampoTexto
                                        key={campo.nombre}
                                        {...comun}
                                        ayuda={campo.ayuda ?? undefined}
                                        tipo={
                                            {
                                                numero: 'number',
                                                decimal: 'number',
                                                fecha: 'date',
                                                fechahora: 'datetime-local',
                                            }[campo.tipo as string] ?? 'text'
                                        }
                                        step={
                                            campo.tipo === 'decimal'
                                                ? '0.01'
                                                : undefined
                                        }
                                        requerido={campo.requerido}
                                        valor={texto(campo.nombre)}
                                        onCambio={(v) =>
                                            form.setData(campo.nombre, v)
                                        }
                                    />
                                );
                        }
                    })}
                </fieldset>

                {editable && (
                    <div className="flex gap-2">
                        <Button disabled={form.processing}>Guardar</Button>
                        <Button variant="outline" asChild>
                            <Link href={index(recurso.clave)}>Cancelar</Link>
                        </Button>
                    </div>
                )}
            </form>
        </>
    );
}
