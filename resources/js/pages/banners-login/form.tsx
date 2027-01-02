import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    Campo,
    CampoAreaTexto,
    CampoCasilla,
    CampoSelect,
    CampoTexto,
} from '@/components/campos';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { index, store, update } from '@/routes/banners-login';

type Banner = {
    id: number | null;
    predeterminado: boolean;
    nombre_interno: string;
    titulo: string;
    descripcion: string;
    etiqueta: string;
    boton_texto: string;
    boton_enlace: string;
    posicion_texto: string;
    punto_focal: string;
    oscurecer: number;
    prioridad: number;
    activo: boolean;
    inicia_en: string;
    termina_en: string;
    imagen_escritorio: string | null;
    imagen_movil: string | null;
};

const FORMATOS = 'image/jpeg,image/png,image/webp,image/avif';

/** Muestra el archivo recién elegido o, si no hay, la imagen guardada. */
function useVista(archivo: File | null, guardada: string | null) {
    const [vista, setVista] = useState(guardada);

    useEffect(() => {
        if (!archivo) {
            setVista(guardada);

            return;
        }

        const url = URL.createObjectURL(archivo);
        setVista(url);

        return () => URL.revokeObjectURL(url);
    }, [archivo, guardada]);

    return vista;
}

export default function FormularioDeBanner({
    banner,
    posiciones,
    editable,
}: {
    banner: Banner;
    posiciones: { valor: string; nombre: string }[];
    editable: boolean;
}) {
    const form = useForm({
        nombre_interno: banner.nombre_interno,
        titulo: banner.titulo,
        descripcion: banner.descripcion,
        etiqueta: banner.etiqueta,
        boton_texto: banner.boton_texto,
        boton_enlace: banner.boton_enlace,
        posicion_texto: banner.posicion_texto,
        punto_focal: banner.punto_focal,
        oscurecer: String(banner.oscurecer),
        prioridad: String(banner.prioridad),
        activo: banner.activo,
        inicia_en: banner.inicia_en,
        termina_en: banner.termina_en,
        imagen_escritorio: null as File | null,
        imagen_movil: null as File | null,
        quitar_movil: false,
    });
    const vista = useVista(
        form.data.imagen_escritorio,
        banner.imagen_escritorio,
    );
    const titulo = banner.id
        ? banner.predeterminado
            ? 'Editar banner predeterminado'
            : 'Editar banner de acceso'
        : 'Nuevo banner de acceso';

    const campo = (
        nombre:
            | 'nombre_interno'
            | 'titulo'
            | 'descripcion'
            | 'etiqueta'
            | 'boton_texto'
            | 'boton_enlace'
            | 'posicion_texto'
            | 'punto_focal'
            | 'oscurecer'
            | 'prioridad'
            | 'inicia_en'
            | 'termina_en',
    ) => ({
        id: nombre,
        valor: form.data[nombre],
        onCambio: (v: string) => form.setData(nombre, v),
        error: form.errors[nombre],
    });

    return (
        <>
            <Head title={titulo} />
            <form
                className="grid gap-6 p-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(banner.id ? update(banner.id).url : store().url, {
                        forceFormData: true,
                        preserveScroll: true,
                    });
                }}
            >
                <div className="space-y-6">
                    <div>
                        <Link
                            href={index()}
                            className="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:underline"
                        >
                            <ArrowLeft className="size-4" /> Banners de acceso
                        </Link>
                        <Heading title={titulo} />
                    </div>
                    <fieldset
                        disabled={!editable}
                        className="grid gap-4 sm:grid-cols-2"
                    >
                        <CampoTexto
                            etiqueta="Nombre interno *"
                            requerido
                            ayuda="Solo se ve en el panel."
                            {...campo('nombre_interno')}
                        />
                        <CampoTexto
                            etiqueta="Etiqueta"
                            {...campo('etiqueta')}
                        />
                        <CampoTexto
                            etiqueta="Título *"
                            requerido
                            className="sm:col-span-2"
                            {...campo('titulo')}
                        />
                        <CampoAreaTexto
                            etiqueta="Descripción"
                            className="sm:col-span-2"
                            {...campo('descripcion')}
                        />
                        <Campo
                            id="imagen_escritorio"
                            etiqueta="Imagen de escritorio *"
                            ayuda="Al menos 1200×800 px, hasta 2 MB. JPG, PNG, WebP o AVIF."
                            error={form.errors.imagen_escritorio}
                        >
                            <Input
                                id="imagen_escritorio"
                                type="file"
                                accept={FORMATOS}
                                onChange={(e) =>
                                    form.setData(
                                        'imagen_escritorio',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </Campo>
                        <Campo
                            id="imagen_movil"
                            etiqueta="Imagen de celular"
                            ayuda="Al menos 600×600 px. Sin ella se usa la de escritorio."
                            error={form.errors.imagen_movil}
                        >
                            <Input
                                id="imagen_movil"
                                type="file"
                                accept={FORMATOS}
                                onChange={(e) =>
                                    form.setData(
                                        'imagen_movil',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                            />
                        </Campo>
                        {banner.imagen_movil && (
                            <div className="sm:col-span-2">
                                <CampoCasilla
                                    id="quitar_movil"
                                    etiqueta="Quitar la imagen de celular"
                                    marcado={form.data.quitar_movil}
                                    onCambio={(v) =>
                                        form.setData('quitar_movil', v)
                                    }
                                />
                            </div>
                        )}
                        <CampoTexto
                            etiqueta="Texto del botón"
                            {...campo('boton_texto')}
                        />
                        <CampoTexto
                            etiqueta="Enlace del botón"
                            ayuda="Dirección https:// o ruta de la tienda que empieza con /."
                            {...campo('boton_enlace')}
                        />
                        <CampoSelect
                            etiqueta="Posición del texto"
                            opciones={posiciones}
                            {...campo('posicion_texto')}
                        />
                        <CampoTexto
                            etiqueta="Enfoque de la imagen"
                            ayuda="Horizontal y vertical, por ejemplo 50% 50%."
                            {...campo('punto_focal')}
                        />
                        <CampoTexto
                            etiqueta="Oscurecer la imagen (0 a 100)"
                            tipo="number"
                            min={0}
                            max={100}
                            {...campo('oscurecer')}
                        />
                        <CampoTexto
                            etiqueta="Prioridad"
                            tipo="number"
                            min={0}
                            max={1000}
                            ayuda="El número mayor sale primero."
                            {...campo('prioridad')}
                        />
                        {!banner.predeterminado && (
                            <>
                                <CampoTexto
                                    etiqueta="Se muestra desde *"
                                    tipo="datetime-local"
                                    requerido
                                    {...campo('inicia_en')}
                                />
                                <CampoTexto
                                    etiqueta="Se muestra hasta *"
                                    tipo="datetime-local"
                                    requerido
                                    {...campo('termina_en')}
                                />
                                <div className="sm:col-span-2">
                                    <CampoCasilla
                                        id="activo"
                                        etiqueta="Activo"
                                        marcado={form.data.activo}
                                        onCambio={(v) =>
                                            form.setData('activo', v)
                                        }
                                    />
                                </div>
                            </>
                        )}
                    </fieldset>
                    {editable && (
                        <div className="flex gap-2">
                            <Button disabled={form.processing}>Guardar</Button>
                            <Button variant="outline" asChild>
                                <Link href={index()}>Cancelar</Link>
                            </Button>
                        </div>
                    )}
                </div>

                <div className="space-y-2">
                    <p className="text-sm font-medium">Vista previa</p>
                    <div className="relative aspect-3/2 overflow-hidden rounded-lg border bg-muted">
                        {vista && (
                            <img
                                src={vista}
                                alt=""
                                className="absolute inset-0 size-full object-cover"
                                style={{
                                    objectPosition: form.data.punto_focal,
                                }}
                            />
                        )}
                        <div
                            className="absolute inset-0 bg-black"
                            style={{
                                opacity: Number(form.data.oscurecer) / 100,
                            }}
                        />
                        <div
                            className={cn(
                                'absolute inset-0 flex flex-col items-start gap-2 p-6 text-white',
                                {
                                    'bottom-left': 'justify-end',
                                    'center-left': 'justify-center',
                                    'top-left': 'justify-start',
                                }[form.data.posicion_texto],
                            )}
                        >
                            {form.data.etiqueta && (
                                <span className="rounded-full bg-white/20 px-3 py-1 text-xs">
                                    {form.data.etiqueta}
                                </span>
                            )}
                            <p className="text-2xl font-semibold">
                                {form.data.titulo || 'Título del banner'}
                            </p>
                            <p className="max-w-md text-sm">
                                {form.data.descripcion}
                            </p>
                            {form.data.boton_texto && (
                                <span className="rounded-md bg-white px-4 py-2 text-sm font-medium text-black">
                                    {form.data.boton_texto}
                                </span>
                            )}
                        </div>
                    </div>
                    <p className="text-xs text-muted-foreground">
                        Es aproximada: la tienda decide los tamaños de letra.
                    </p>
                </div>
            </form>
        </>
    );
}

FormularioDeBanner.layout = {
    breadcrumbs: [{ title: 'Banners de acceso', href: index() }],
};
