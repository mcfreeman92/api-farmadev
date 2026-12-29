import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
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
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { index, store, update } from '@/routes/sistema/roles';

type Permiso = { permiso: string; etiqueta: string };

type Props = {
    rol: {
        id: number;
        name: string;
        alcance: string;
        permisos: string[];
    } | null;
    catalogo: {
        acceso: Permiso[];
        modulos: {
            clave: string;
            etiqueta: string;
            sistema: boolean;
            acciones: Permiso[];
        }[];
    };
    alcances: { valor: string; etiqueta: string }[];
};

export default function FormularioRol({ rol, catalogo, alcances }: Props) {
    const form = useForm({
        name: rol?.name ?? '',
        alcance: rol?.alcance ?? 'global',
        permisos: rol?.permisos ?? [],
    });

    const alternar = (permiso: string, marcado: boolean) => {
        form.setData(
            'permisos',
            marcado
                ? [...form.data.permisos, permiso]
                : form.data.permisos.filter((p) => p !== permiso),
        );
    };

    const alternarModulo = (permisos: Permiso[], marcado: boolean) => {
        const nombres = permisos.map((p) => p.permiso);
        const resto = form.data.permisos.filter((p) => !nombres.includes(p));

        form.setData('permisos', marcado ? [...resto, ...nombres] : resto);
    };

    const enviar = (evento: FormEvent) => {
        evento.preventDefault();

        if (rol) {
            form.put(update(rol.id).url);
        } else {
            form.post(store().url);
        }
    };

    const titulo = rol ? `Editar rol ${rol.name}` : 'Nuevo rol';

    return (
        <>
            <Head title={titulo} />
            <form onSubmit={enviar} className="max-w-4xl space-y-6 p-4">
                <Heading
                    title={titulo}
                    description="Marca lo que este rol puede hacer en cada módulo."
                />

                <div className="grid gap-4 sm:grid-cols-2">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Nombre</Label>
                        <Input
                            id="name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            required
                            maxLength={60}
                            placeholder="Por ejemplo, Gerente de sucursal"
                        />
                        <InputError message={form.errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="alcance">Alcance</Label>
                        <Select
                            value={form.data.alcance}
                            onValueChange={(valor) =>
                                form.setData('alcance', valor)
                            }
                        >
                            <SelectTrigger id="alcance">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {alcances.map((alcance) => (
                                    <SelectItem
                                        key={alcance.valor}
                                        value={alcance.valor}
                                    >
                                        {alcance.etiqueta}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <InputError message={form.errors.alcance} />
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle>Acceso</CardTitle>
                        <CardDescription>
                            Un rol puede entrar al panel, al ecommerce o a ambos
                            (por ejemplo, un vendedor que compra a nombre de sus
                            clientes).
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="flex flex-wrap gap-6">
                        {catalogo.acceso.map((p) => (
                            <label
                                key={p.permiso}
                                className="flex items-center gap-2 text-sm"
                            >
                                <Checkbox
                                    checked={form.data.permisos.includes(
                                        p.permiso,
                                    )}
                                    onCheckedChange={(v) =>
                                        alternar(p.permiso, v === true)
                                    }
                                />
                                {p.etiqueta}
                            </label>
                        ))}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>Permisos por módulo</CardTitle>
                        <CardDescription>
                            Solo aparecen los módulos encendidos en esta
                            instalación.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="divide-y">
                        {catalogo.modulos.map((modulo) => {
                            const todos = modulo.acciones.every((a) =>
                                form.data.permisos.includes(a.permiso),
                            );

                            return (
                                <div
                                    key={modulo.clave}
                                    className="grid gap-3 py-3 sm:grid-cols-[14rem_1fr]"
                                >
                                    <label className="flex items-center gap-2 text-sm font-medium">
                                        <Checkbox
                                            checked={todos}
                                            onCheckedChange={(v) =>
                                                alternarModulo(
                                                    modulo.acciones,
                                                    v === true,
                                                )
                                            }
                                            aria-label={`Todo ${modulo.etiqueta}`}
                                        />
                                        {modulo.etiqueta}
                                    </label>
                                    <div className="flex flex-wrap gap-4">
                                        {modulo.acciones.map((a) => (
                                            <label
                                                key={a.permiso}
                                                className="flex items-center gap-2 text-sm"
                                            >
                                                <Checkbox
                                                    checked={form.data.permisos.includes(
                                                        a.permiso,
                                                    )}
                                                    onCheckedChange={(v) =>
                                                        alternar(
                                                            a.permiso,
                                                            v === true,
                                                        )
                                                    }
                                                />
                                                {a.etiqueta}
                                            </label>
                                        ))}
                                    </div>
                                </div>
                            );
                        })}
                    </CardContent>
                </Card>
                <InputError message={form.errors.permisos} />

                <div className="flex gap-2">
                    <Button disabled={form.processing}>Guardar</Button>
                    <Button variant="outline" asChild>
                        <Link href={index()}>Cancelar</Link>
                    </Button>
                </div>
            </form>
        </>
    );
}

FormularioRol.layout = {
    breadcrumbs: [{ title: 'Roles y permisos', href: index() }],
};
