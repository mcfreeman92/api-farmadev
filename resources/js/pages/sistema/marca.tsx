import { Head, useForm, useHttp, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    ClipboardList,
    LayoutGrid,
    Package,
    Plus,
    Sparkles,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import type { CSSProperties } from 'react';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Logotipo } from '@/components/logotipo';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { coloresDelLogo } from '@/lib/colores-del-logo';
import { cn } from '@/lib/utils';
import { edit, update, vista } from '@/routes/sistema/marca';

type Variables = Record<string, string>;
type Reparto = { claro: Variables; oscuro: Variables };
type Propuesta = { nombre: string; colores: string[] };

const HEX = /^#[0-9a-f]{6}$/i;

function Muestras({ colores }: { colores: string[] }) {
    return (
        <span className="flex h-6 overflow-hidden rounded-md">
            {colores.map((c, i) => (
                <span
                    key={i}
                    className="w-6 flex-1"
                    style={{ backgroundColor: c }}
                />
            ))}
        </span>
    );
}

/**
 * Un panel en miniatura con los colores que devolvió el servidor.
 */
function VistaPrevia({
    variables,
    oscuro,
    logo,
}: {
    variables: Variables;
    oscuro: boolean;
    logo: string | null;
}) {
    const { name } = usePage().props;
    const estilo = Object.fromEntries(
        Object.entries(variables).map(([k, v]) => [`--${k}`, v]),
    ) as CSSProperties;

    return (
        <div
            style={estilo}
            className={cn(
                'flex overflow-hidden rounded-xl border bg-background text-foreground',
                oscuro && 'dark',
            )}
            aria-hidden
        >
            <div className="w-40 shrink-0 space-y-1 bg-sidebar p-3 text-sidebar-foreground">
                <div className="mb-4 flex items-center gap-2 text-sm font-semibold">
                    <Logotipo className="size-8" src={logo} />
                    <span className="truncate">{name}</span>
                </div>
                {[
                    { texto: 'Dashboard', Icono: LayoutGrid, activo: true },
                    { texto: 'Pedidos', Icono: ClipboardList, activo: false },
                    { texto: 'Productos', Icono: Package, activo: false },
                    { texto: 'Clientes', Icono: Users, activo: false },
                ].map(({ texto, Icono, activo }) => (
                    <div
                        key={texto}
                        className={cn(
                            'flex items-center gap-2 rounded-md px-2 py-1.5 text-xs',
                            activo &&
                                'bg-sidebar-primary text-sidebar-primary-foreground',
                        )}
                    >
                        <Icono className="size-3.5" />
                        {texto}
                    </div>
                ))}
            </div>
            <div className="min-w-0 flex-1 space-y-3 p-4">
                <div className="flex items-center justify-between gap-2">
                    <span className="text-sm font-semibold">Hola</span>
                    <span className="rounded-md bg-primary px-3 py-1.5 text-xs font-medium text-primary-foreground">
                        Guardar
                    </span>
                </div>
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    {['Ventas', 'Pedidos', 'Ticket', 'Ganancia'].map((t, i) => (
                        <div
                            key={t}
                            className="space-y-1 rounded-lg border bg-card p-2 text-xs"
                        >
                            <span
                                className="inline-block rounded px-1.5 py-0.5 font-medium"
                                style={{
                                    backgroundColor: `var(--chart-${i + 1}-suave)`,
                                    color: `var(--chart-${i + 1}-texto)`,
                                }}
                            >
                                {t}
                            </span>
                            <div className="text-sm font-semibold">$1,240</div>
                        </div>
                    ))}
                </div>
                <div className="flex h-24 items-end gap-1.5 rounded-lg border bg-card p-3">
                    {[45, 70, 55, 90, 62, 80, 50, 96, 74, 60].map((alto, i) => (
                        <div
                            key={i}
                            className="flex-1 rounded-t"
                            style={{
                                height: `${alto}%`,
                                backgroundColor: `var(--chart-${(i % 5) + 1})`,
                            }}
                        />
                    ))}
                </div>
                <div className="flex flex-wrap gap-2 text-xs">
                    <span className="rounded-md bg-accent px-2 py-1 text-accent-foreground">
                        Resaltado
                    </span>
                    <span className="rounded-md bg-secondary px-2 py-1 text-secondary-foreground">
                        Secundario
                    </span>
                    <span className="px-2 py-1 text-enlace underline">
                        Enlace
                    </span>
                    <span className="px-2 py-1 text-muted-foreground">
                        Texto de apoyo
                    </span>
                </div>
            </div>
        </div>
    );
}

export default function Marca({
    colores,
    propuestas,
    maximo,
    puedeEditar,
}: {
    colores: string[];
    propuestas: Propuesta[];
    maximo: number;
    puedeEditar: boolean;
}) {
    const { logo } = usePage().props;
    const form = useForm<{
        colores: string[];
        logo: File | null;
        quitar_logo: boolean;
    }>({ colores, logo: null, quitar_logo: false });
    const [reparto, setReparto] = useState<Reparto | null>(null);
    const [oscuro, setOscuro] = useState(false);
    const [delLogo, setDelLogo] = useState<string[]>([]);
    const { get } = useHttp<Record<string, never>, Reparto>({});
    const errores = form.errors as Record<string, string | undefined>;
    const elegidos = form.data.colores;
    const validos = elegidos.every((c) => HEX.test(c));
    const clave = elegidos.join(',');

    const archivo = form.data.logo;
    const local = useMemo(
        () => (archivo ? URL.createObjectURL(archivo) : null),
        [archivo],
    );
    const visible = local ?? (form.data.quitar_logo ? null : logo);

    useEffect(
        () => () => {
            if (local) {
                URL.revokeObjectURL(local);
            }
        },
        [local],
    );

    useEffect(() => {
        if (!visible) {
            return;
        }

        let vigente = true;
        coloresDelLogo(visible)
            .then((c) => vigente && setDelLogo(c))
            // Un logotipo de otro sitio puede no dejar leer sus colores.
            .catch(() => vigente && setDelLogo([]));

        return () => {
            vigente = false;
        };
    }, [visible]);

    useEffect(() => {
        if (!validos) {
            return;
        }

        const espera = setTimeout(() => {
            get(vista({ query: { colores: clave.split(',') } }).url)
                .then(setReparto)
                .catch(() => undefined);
        }, 200);

        return () => clearTimeout(espera);
        // get cambia en cada render; solo importa la paleta.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [clave, validos]);

    const poner = (nuevos: string[]) => form.setData('colores', nuevos);
    const cambiar = (i: number, valor: string) =>
        poner(elegidos.map((c, j) => (j === i ? valor : c)));
    const opciones: Propuesta[] = [
        ...(visible && delLogo.length > 0
            ? [{ nombre: 'De tu logotipo', colores: delLogo }]
            : []),
        ...propuestas,
    ];

    return (
        <>
            <Head title="Marca y colores" />
            <form
                className="space-y-6 p-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post(update().url, { forceFormData: true });
                }}
            >
                <Heading
                    title="Marca y colores"
                    description="Sube el logotipo de la farmacia y elige los colores. El panel los reparte y cuida que todo se lea bien."
                />
                <div className="grid items-start gap-6 xl:grid-cols-[1fr_1.2fr]">
                    <fieldset disabled={!puedeEditar} className="space-y-6">
                        <Card>
                            <CardHeader>
                                <CardTitle>Logotipo</CardTitle>
                                <CardDescription>
                                    PNG, JPG o WebP de hasta 2 MB. De
                                    preferencia con fondo transparente.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="flex flex-wrap items-center gap-4">
                                <Logotipo
                                    className="h-20 w-auto max-w-48 min-w-20 border p-2"
                                    src={visible}
                                />
                                <div className="min-w-0 flex-1 space-y-2">
                                    <Label htmlFor="logo">Elegir archivo</Label>
                                    <Input
                                        id="logo"
                                        type="file"
                                        accept="image/png,image/jpeg,image/webp"
                                        onChange={(e) =>
                                            form.setData({
                                                ...form.data,
                                                logo:
                                                    e.target.files?.[0] ?? null,
                                                quitar_logo: false,
                                            })
                                        }
                                    />
                                    <InputError message={errores.logo} />
                                    {logo && !archivo && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="ghost"
                                            onClick={() =>
                                                form.setData(
                                                    'quitar_logo',
                                                    !form.data.quitar_logo,
                                                )
                                            }
                                        >
                                            {form.data.quitar_logo ? (
                                                <>
                                                    <ArrowLeft /> Conservar
                                                </>
                                            ) : (
                                                'Quitar logotipo'
                                            )}
                                        </Button>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Paletas propuestas</CardTitle>
                                <CardDescription>
                                    Elige una como punto de partida. Con
                                    logotipo, la primera sale de sus colores.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-2 sm:grid-cols-2">
                                {opciones.map((p, i) => (
                                    <button
                                        key={p.nombre}
                                        type="button"
                                        onClick={() => poner(p.colores)}
                                        aria-pressed={
                                            p.colores.join(',') === clave
                                        }
                                        className="space-y-2 rounded-lg border p-3 text-left text-sm hover:border-primary aria-pressed:border-primary aria-pressed:ring-2 aria-pressed:ring-primary/30"
                                    >
                                        <span className="flex items-center gap-1.5 font-medium">
                                            {i === 0 && delLogo.length > 0 && (
                                                <Sparkles className="size-3.5" />
                                            )}
                                            {p.nombre}
                                        </span>
                                        <Muestras colores={p.colores} />
                                    </button>
                                ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Tus colores</CardTitle>
                                <CardDescription>
                                    De 1 a {maximo}. El primero es el principal:
                                    botones y opción activa. El más oscuro da
                                    color al menú y todos entran en las
                                    gráficas.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3">
                                {elegidos.map((color, i) => (
                                    <div
                                        key={i}
                                        className="flex items-center gap-2"
                                    >
                                        <input
                                            type="color"
                                            aria-label={`Color ${i + 1}`}
                                            value={
                                                HEX.test(color)
                                                    ? color
                                                    : '#000000'
                                            }
                                            onChange={(e) =>
                                                cambiar(i, e.target.value)
                                            }
                                            className="h-9 w-12 cursor-pointer rounded-md border bg-transparent p-1"
                                        />
                                        <Input
                                            aria-label={`Código del color ${i + 1}`}
                                            value={color}
                                            maxLength={7}
                                            onChange={(e) =>
                                                cambiar(i, e.target.value)
                                            }
                                            aria-invalid={!HEX.test(color)}
                                            className="w-28 font-mono"
                                        />
                                        {i === 0 ? (
                                            <span className="text-xs text-muted-foreground">
                                                Principal
                                            </span>
                                        ) : (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    poner([
                                                        color,
                                                        ...elegidos.filter(
                                                            (_, j) => j !== i,
                                                        ),
                                                    ])
                                                }
                                            >
                                                Hacer principal
                                            </Button>
                                        )}
                                        {elegidos.length > 1 && (
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="ml-auto"
                                                aria-label={`Quitar color ${i + 1}`}
                                                onClick={() =>
                                                    poner(
                                                        elegidos.filter(
                                                            (_, j) => j !== i,
                                                        ),
                                                    )
                                                }
                                            >
                                                <X />
                                            </Button>
                                        )}
                                    </div>
                                ))}
                                {!validos && (
                                    <InputError message="Escribe cada color como #0f7c82." />
                                )}
                                <InputError message={errores.colores} />
                                {elegidos.length < maximo && (
                                    <Button
                                        type="button"
                                        variant="outline"
                                        size="sm"
                                        onClick={() =>
                                            poner([...elegidos, '#64748b'])
                                        }
                                    >
                                        <Plus /> Agregar color
                                    </Button>
                                )}
                            </CardContent>
                        </Card>

                        {puedeEditar && (
                            <Button disabled={form.processing || !validos}>
                                Guardar marca
                            </Button>
                        )}
                    </fieldset>

                    <Card className="xl:sticky xl:top-4">
                        <CardHeader className="flex-row items-center justify-between">
                            <CardTitle>Vista previa</CardTitle>
                            <ToggleGroup
                                type="single"
                                variant="outline"
                                value={oscuro ? 'oscuro' : 'claro'}
                                onValueChange={(v) =>
                                    v && setOscuro(v === 'oscuro')
                                }
                            >
                                <ToggleGroupItem value="claro" className="px-3">
                                    Claro
                                </ToggleGroupItem>
                                <ToggleGroupItem
                                    value="oscuro"
                                    className="px-3"
                                >
                                    Oscuro
                                </ToggleGroupItem>
                            </ToggleGroup>
                        </CardHeader>
                        <CardContent>
                            {reparto && (
                                <VistaPrevia
                                    variables={
                                        oscuro ? reparto.oscuro : reparto.claro
                                    }
                                    oscuro={oscuro}
                                    logo={visible}
                                />
                            )}
                        </CardContent>
                    </Card>
                </div>
            </form>
        </>
    );
}

Marca.layout = {
    breadcrumbs: [{ title: 'Marca y colores', href: edit() }],
};
