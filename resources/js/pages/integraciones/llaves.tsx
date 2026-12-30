import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { CampoCasilla, CampoTexto } from '@/components/campos';
import { Estado } from '@/components/estado';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useClipboard } from '@/hooks/use-clipboard';
import { fecha, fechaHora } from '@/lib/formato';
import { destroy, index, store } from '@/routes/integraciones/llaves';

type Llave = {
    id: number;
    nombre: string;
    identificador: string;
    permisos: string[];
    ips: string[];
    estado: 'activa' | 'vencida' | 'revocada';
    creador: string | null;
    vence_en: string | null;
    usada_en: string | null;
    ultima_ip: string | null;
};
type Recurso = { valor: string; nombre: string; acciones: string[] };

const ACCIONES: Record<string, string> = {
    leer: 'Leer',
    escribir: 'Crear y actualizar',
    eliminar: 'Eliminar',
};

function NuevaLlave({ recursos }: { recursos: Recurso[] }) {
    const [texto, setTexto] = useState<string | null>(null);
    const [copiado, copiar] = useClipboard();
    const form = useForm({
        nombre: '',
        permisos: [] as string[],
        ips: '',
        vence_en: '',
    });
    const errores = form.errors as Record<string, string | undefined>;
    const cambiar = (permiso: string, marcado: boolean) =>
        form.setData(
            'permisos',
            marcado
                ? [...form.data.permisos, permiso]
                : form.data.permisos.filter((p) => p !== permiso),
        );

    return (
        <Card>
            <CardHeader>
                <CardTitle>Nueva llave</CardTitle>
                <CardDescription>
                    Una por sistema, solo con los permisos que use. Así puedes
                    revocar una sin afectar a las demás.
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                {texto && (
                    <div className="space-y-2 rounded-lg border border-primary p-4">
                        <p className="text-sm font-medium">
                            Copia la llave ahora: no se vuelve a mostrar.
                        </p>
                        <code className="block text-sm break-all select-all">
                            {texto}
                        </code>
                        <div className="flex gap-2">
                            <Button
                                size="sm"
                                variant="outline"
                                onClick={() => copiar(texto)}
                            >
                                {copiado === texto ? 'Copiada' : 'Copiar'}
                            </Button>
                            <Button
                                size="sm"
                                variant="ghost"
                                onClick={() => setTexto(null)}
                            >
                                Ya la guardé
                            </Button>
                        </div>
                    </div>
                )}
                <form
                    className="space-y-4"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post(store().url, {
                            preserveScroll: true,
                            onSuccess: () => form.reset(),
                            onFlash: (flash) => {
                                const nueva = (flash as { llaveNueva?: string })
                                    .llaveNueva;

                                if (nueva) {
                                    setTexto(nueva);
                                }
                            },
                        });
                    }}
                >
                    <div className="grid gap-4 md:grid-cols-3">
                        <CampoTexto
                            id="nombre"
                            etiqueta="Nombre"
                            valor={form.data.nombre}
                            onCambio={(v) => form.setData('nombre', v)}
                            error={errores.nombre}
                            placeholder="Robot de inventario"
                            requerido
                        />
                        <CampoTexto
                            id="ips"
                            etiqueta="Direcciones IP permitidas (opcional)"
                            valor={form.data.ips}
                            onCambio={(v) => form.setData('ips', v)}
                            error={errores.ips}
                            ayuda="Separadas por comas. Vacío admite cualquiera."
                        />
                        <CampoTexto
                            id="vence_en"
                            etiqueta="Vence (opcional)"
                            tipo="date"
                            valor={form.data.vence_en}
                            onCambio={(v) => form.setData('vence_en', v)}
                            error={errores.vence_en}
                        />
                    </div>
                    <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                        {recursos.map((r) => (
                            <fieldset
                                key={r.valor}
                                className="space-y-2 rounded-lg border p-3"
                            >
                                <legend className="px-1 text-sm font-medium">
                                    {r.nombre}
                                </legend>
                                {r.acciones.length === 0 && (
                                    <p className="text-xs text-muted-foreground">
                                        Tu rol no puede dar estos permisos.
                                    </p>
                                )}
                                {r.acciones.map((a) => {
                                    const permiso = `${r.valor}:${a}`;

                                    return (
                                        <CampoCasilla
                                            key={a}
                                            id={permiso}
                                            etiqueta={ACCIONES[a]}
                                            marcado={form.data.permisos.includes(
                                                permiso,
                                            )}
                                            onCambio={(v) =>
                                                cambiar(permiso, v)
                                            }
                                        />
                                    );
                                })}
                            </fieldset>
                        ))}
                    </div>
                    <InputError message={errores.permisos} />
                    <Button disabled={form.processing}>Crear llave</Button>
                </form>
            </CardContent>
        </Card>
    );
}

export default function Llaves({
    llaves,
    recursos,
    direccion,
    puedeCrear,
    puedeRevocar,
}: {
    llaves: Llave[];
    recursos: Recurso[];
    direccion: string;
    puedeCrear: boolean;
    puedeRevocar: boolean;
}) {
    const revocar = (l: Llave) => {
        if (
            window.confirm(
                `¿Revocar la llave ${l.nombre}? El sistema que la usa deja de entrar y no se puede deshacer.`,
            )
        ) {
            router.delete(destroy(l.id).url, { preserveScroll: true });
        }
    };

    return (
        <>
            <Head title="API de integración" />
            <div className="space-y-6 p-4">
                <Heading
                    title="API de integración"
                    description="Para que un robot u otro sistema cree, actualice y elimine productos, sucursales y lo demás del catálogo, sin usuario del panel."
                />
                <p className="text-sm">
                    Dirección:{' '}
                    <code className="break-all select-all">{direccion}</code>
                </p>
                {puedeCrear && <NuevaLlave recursos={recursos} />}
                <div className="overflow-hidden rounded-lg border bg-card">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Llave</TableHead>
                                <TableHead>Permisos</TableHead>
                                <TableHead>Último uso</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead className="text-right">
                                    Acciones
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {llaves.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={5}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Aún no hay llaves.
                                    </TableCell>
                                </TableRow>
                            )}
                            {llaves.map((l) => (
                                <TableRow key={l.id}>
                                    <TableCell>
                                        <span className="font-medium">
                                            {l.nombre}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {l.identificador}
                                        </span>
                                        {l.creador && (
                                            <span className="block text-xs text-muted-foreground">
                                                Creada por {l.creador}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell className="max-w-sm text-xs whitespace-normal">
                                        {recursos
                                            .map((r) => {
                                                const suyas = Object.keys(
                                                    ACCIONES,
                                                ).filter((a) =>
                                                    l.permisos.includes(
                                                        `${r.valor}:${a}`,
                                                    ),
                                                );

                                                return suyas.length > 0
                                                    ? `${r.nombre}: ${suyas.map((a) => ACCIONES[a].toLowerCase()).join(', ')}`
                                                    : null;
                                            })
                                            .filter(Boolean)
                                            .join('. ')}
                                        {l.ips.length > 0 && (
                                            <span className="block text-muted-foreground">
                                                Solo desde {l.ips.join(', ')}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        {l.usada_en
                                            ? fechaHora(l.usada_en)
                                            : 'Nunca'}
                                        {l.ultima_ip && (
                                            <span className="block text-xs text-muted-foreground">
                                                {l.ultima_ip}
                                            </span>
                                        )}
                                    </TableCell>
                                    <TableCell>
                                        <Estado
                                            clave={
                                                l.estado === 'activa'
                                                    ? 'activo'
                                                    : 'inactivo'
                                            }
                                            nombre={
                                                {
                                                    activa: 'Activa',
                                                    vencida: 'Vencida',
                                                    revocada: 'Revocada',
                                                }[l.estado]
                                            }
                                        />
                                        {l.estado === 'activa' &&
                                            l.vence_en && (
                                                <span className="block text-xs text-muted-foreground">
                                                    Vence {fecha(l.vence_en)}
                                                </span>
                                            )}
                                    </TableCell>
                                    <TableCell className="text-right">
                                        {puedeRevocar &&
                                            l.estado !== 'revocada' && (
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() => revocar(l)}
                                                >
                                                    Revocar
                                                </Button>
                                            )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </div>
        </>
    );
}

Llaves.layout = {
    breadcrumbs: [{ title: 'API de integración', href: index() }],
};
