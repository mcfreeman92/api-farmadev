import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CampoCasilla, CampoSelect, CampoTexto } from '@/components/campos';
import { Estado } from '@/components/estado';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { destroy, index, probar, update } from '@/routes/pagos';

type CampoPago = {
    clave: string;
    etiqueta: string;
    ayuda: string | null;
    secreto: boolean;
    obligatorio: boolean;
    opciones: { valor: string; nombre: string }[];
    guardado: boolean;
    valor: string;
};

type Pasarela = {
    valor: string;
    etiqueta: string;
    descripcion: string;
    activa: boolean;
    ilegible: boolean;
    configurada: boolean;
    url_avisos: string | null;
    se_puede_probar: boolean;
    campos: CampoPago[];
};

function BorrarCredenciales({ pasarela }: { pasarela: Pasarela }) {
    const [abierto, setAbierto] = useState(false);

    return (
        <Dialog open={abierto} onOpenChange={setAbierto}>
            <DialogTrigger asChild>
                <Button type="button" variant="ghost">
                    Borrar credenciales
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogTitle>
                    ¿Borrar las credenciales de {pasarela.etiqueta}?
                </DialogTitle>
                <DialogDescription>
                    La tienda deja de ofrecer esta forma de pago. Los pedidos ya
                    pagados no cambian.
                </DialogDescription>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button variant="secondary">Cancelar</Button>
                    </DialogClose>
                    <Button
                        variant="destructive"
                        onClick={() =>
                            router.delete(destroy(pasarela.valor).url, {
                                preserveScroll: true,
                                onSuccess: () => setAbierto(false),
                            })
                        }
                    >
                        Borrar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

function FormaDePago({
    pasarela,
    puedeEditar,
}: {
    pasarela: Pasarela;
    puedeEditar: boolean;
}) {
    const form = useForm<{ activa: boolean; campos: Record<string, string> }>({
        activa: pasarela.activa,
        campos: Object.fromEntries(
            pasarela.campos.map((c) => [c.clave, c.valor]),
        ),
    });
    const errores = form.errors as Record<string, string | undefined>;
    const cambiar = (clave: string, valor: string) =>
        form.setData('campos', { ...form.data.campos, [clave]: valor });
    const id = (clave: string) => `${pasarela.valor}-${clave}`;

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center justify-between gap-2">
                    {pasarela.etiqueta}
                    <Estado
                        clave={pasarela.activa ? 'activo' : null}
                        nombre={pasarela.activa ? 'Se ofrece' : 'Apagada'}
                    />
                </CardTitle>
                <CardDescription>{pasarela.descripcion}</CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(update(pasarela.valor).url, {
                            preserveScroll: true,
                        });
                    }}
                >
                    <fieldset disabled={!puedeEditar} className="space-y-4">
                        {pasarela.ilegible && (
                            <p className="text-sm text-destructive">
                                Las credenciales se guardaron con otra llave de
                                la aplicación y no se pueden leer. Vuelve a
                                cargarlas.
                            </p>
                        )}
                        {pasarela.campos.map((campo) =>
                            campo.opciones.length > 0 ? (
                                <CampoSelect
                                    key={campo.clave}
                                    id={id(campo.clave)}
                                    etiqueta={campo.etiqueta}
                                    valor={form.data.campos[campo.clave]}
                                    onCambio={(v) => cambiar(campo.clave, v)}
                                    opciones={campo.opciones}
                                    error={errores[`campos.${campo.clave}`]}
                                />
                            ) : (
                                <CampoTexto
                                    key={campo.clave}
                                    id={id(campo.clave)}
                                    etiqueta={
                                        campo.obligatorio
                                            ? campo.etiqueta
                                            : `${campo.etiqueta} (opcional)`
                                    }
                                    tipo={campo.secreto ? 'password' : 'text'}
                                    valor={form.data.campos[campo.clave]}
                                    onCambio={(v) => cambiar(campo.clave, v)}
                                    error={errores[`campos.${campo.clave}`]}
                                    placeholder={
                                        campo.secreto && campo.guardado
                                            ? 'Guardada. Escribe otra para cambiarla'
                                            : undefined
                                    }
                                    ayuda={campo.ayuda ?? undefined}
                                />
                            ),
                        )}
                        {pasarela.url_avisos && (
                            <p className="text-xs text-muted-foreground">
                                Dirección para el webhook:{' '}
                                <code className="break-all select-all">
                                    {pasarela.url_avisos}
                                </code>
                            </p>
                        )}
                        <CampoCasilla
                            id={id('activa')}
                            etiqueta="Ofrecer en la tienda"
                            marcado={form.data.activa}
                            onCambio={(v) => form.setData('activa', v)}
                        />
                        {puedeEditar && (
                            <div className="flex flex-wrap gap-2">
                                <Button disabled={form.processing}>
                                    Guardar
                                </Button>
                                {pasarela.se_puede_probar &&
                                    pasarela.configurada && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={form.isDirty}
                                            onClick={() =>
                                                router.post(
                                                    probar(pasarela.valor).url,
                                                    {},
                                                    { preserveScroll: true },
                                                )
                                            }
                                        >
                                            Probar conexión
                                        </Button>
                                    )}
                                {pasarela.configurada && (
                                    <BorrarCredenciales pasarela={pasarela} />
                                )}
                            </div>
                        )}
                    </fieldset>
                </form>
            </CardContent>
        </Card>
    );
}

export default function Pagos({
    pasarelas,
    puedeEditar,
}: {
    pasarelas: Pasarela[];
    puedeEditar: boolean;
}) {
    return (
        <>
            <Head title="Pagos" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Pagos"
                    description="Formas de pago de la tienda. Las llaves se guardan cifradas y no se vuelven a mostrar."
                />
                <div className="grid items-start gap-6 lg:grid-cols-2 2xl:grid-cols-3">
                    {pasarelas.map((p) => (
                        <FormaDePago
                            // Al guardar o borrar, el formulario vuelve a leer lo guardado.
                            key={`${p.valor}-${JSON.stringify(p.campos)}-${p.activa}`}
                            pasarela={p}
                            puedeEditar={puedeEditar}
                        />
                    ))}
                </div>
            </div>
        </>
    );
}

Pagos.layout = {
    breadcrumbs: [{ title: 'Pagos', href: index() }],
};
