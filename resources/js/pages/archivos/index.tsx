import { Head, router, useForm } from '@inertiajs/react';
import { FileText, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';
import Heading from '@/components/heading';
import Paginacion from '@/components/paginacion';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { fechaHora } from '@/lib/formato';
import { destroy, index, store } from '@/routes/archivos';
import type { Paginado } from '@/types';

type Archivo = {
    ruta: string;
    url: string | null;
    tamano: number;
    fecha: string;
    imagen: boolean;
    en_uso: boolean;
};

const kb = (bytes: number) =>
    bytes < 1024 * 1024
        ? `${Math.max(1, Math.round(bytes / 1024))} KB`
        : `${(bytes / 1024 / 1024).toFixed(1)} MB`;

export default function Archivos({
    archivos,
    q,
    puedeEditar,
}: {
    archivos: Paginado<Archivo>;
    q: string;
    puedeEditar: boolean;
}) {
    const [busqueda, setBusqueda] = useState(q);
    const form = useForm<{ archivo: File | null }>({ archivo: null });

    return (
        <>
            <Head title="Archivos" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Archivos"
                    description="Imágenes y documentos públicos de la tienda. Los que están en uso no se pueden borrar."
                />
                <div className="flex flex-wrap items-center gap-3">
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            router.get(
                                index().url,
                                { q: busqueda },
                                { preserveState: true },
                            );
                        }}
                    >
                        <Input
                            placeholder="Buscar por nombre o carpeta"
                            value={busqueda}
                            onChange={(e) => setBusqueda(e.target.value)}
                            className="w-64"
                            aria-label="Buscar archivo"
                        />
                    </form>
                    {puedeEditar && (
                        <form
                            className="flex items-center gap-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.post(store().url, {
                                    forceFormData: true,
                                    preserveScroll: true,
                                    onSuccess: () => form.reset(),
                                });
                            }}
                        >
                            <Input
                                type="file"
                                accept="image/jpeg,image/png,image/webp,application/pdf"
                                onChange={(e) =>
                                    form.setData(
                                        'archivo',
                                        e.target.files?.[0] ?? null,
                                    )
                                }
                                aria-label="Archivo"
                                className="w-64"
                            />
                            <Button
                                variant="outline"
                                disabled={form.processing || !form.data.archivo}
                            >
                                <Upload className="size-4" /> Subir
                            </Button>
                            {form.errors.archivo && (
                                <span className="text-sm text-red-600">
                                    {form.errors.archivo}
                                </span>
                            )}
                        </form>
                    )}
                </div>
                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6">
                    {archivos.data.length === 0 && (
                        <p className="col-span-full py-8 text-center text-muted-foreground">
                            No hay archivos.
                        </p>
                    )}
                    {archivos.data.map((a) => (
                        <Card
                            key={a.ruta}
                            className="gap-2 overflow-hidden py-0"
                        >
                            <a
                                href={a.url ?? '#'}
                                target="_blank"
                                rel="noreferrer"
                                className="flex aspect-square items-center justify-center bg-muted"
                            >
                                {a.imagen && a.url ? (
                                    <img
                                        src={a.url}
                                        alt={a.ruta}
                                        className="size-full object-contain"
                                        loading="lazy"
                                    />
                                ) : (
                                    <FileText className="size-10 text-muted-foreground" />
                                )}
                            </a>
                            <CardContent className="space-y-1 px-2 pb-2 text-xs">
                                <p
                                    className="truncate font-medium"
                                    title={a.ruta}
                                >
                                    {a.ruta}
                                </p>
                                <p className="text-muted-foreground">
                                    {kb(a.tamano)} · {fechaHora(a.fecha)}
                                </p>
                                <div className="flex items-center justify-between">
                                    <span
                                        className={
                                            a.en_uso
                                                ? 'text-emerald-600'
                                                : 'text-muted-foreground'
                                        }
                                    >
                                        {a.en_uso ? 'En uso' : 'Sin usar'}
                                    </span>
                                    {puedeEditar && !a.en_uso && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            className="size-7"
                                            aria-label={`Borrar ${a.ruta}`}
                                            onClick={() =>
                                                window.confirm(
                                                    `¿Borrar ${a.ruta}?`,
                                                ) &&
                                                router.delete(destroy().url, {
                                                    data: { ruta: a.ruta },
                                                    preserveScroll: true,
                                                })
                                            }
                                        >
                                            <Trash2 className="size-4" />
                                        </Button>
                                    )}
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>
                <Paginacion pagina={archivos} />
            </div>
        </>
    );
}

Archivos.layout = {
    breadcrumbs: [{ title: 'Archivos', href: index() }],
};
