import { Head, useForm } from '@inertiajs/react';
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
import { edit, update } from '@/routes/sistema/configuraciones';

type Opcion = { valor: string; etiqueta: string };

type Props = {
    ajustes: {
        marca_nombre: string;
        marca_correo_contacto: string | null;
        marca_telefono: string | null;
        marca_whatsapp: string | null;
        marca_direccion: string | null;
        zona_horaria: string;
        correo_remitente_direccion: string;
        correo_remitente_nombre: string;
        modulos: string[];
        pasarelas: string[];
        precios_incluyen_iva: boolean;
        pedido_monto_minimo: number;
        api_legado_variante: string;
    };
    opciones: {
        modulos: Opcion[];
        pasarelas: Opcion[];
        zonasHorarias: string[];
    };
    puedeEditar: boolean;
};

export default function Configuraciones({
    ajustes,
    opciones,
    puedeEditar,
}: Props) {
    const form = useForm({
        ...ajustes,
        marca_correo_contacto: ajustes.marca_correo_contacto ?? '',
        marca_telefono: ajustes.marca_telefono ?? '',
        marca_whatsapp: ajustes.marca_whatsapp ?? '',
        marca_direccion: ajustes.marca_direccion ?? '',
    });

    const campoTexto = (
        campo: 'marca_telefono' | 'marca_whatsapp' | 'marca_direccion',
        etiqueta: string,
    ) => (
        <div className="grid gap-2">
            <Label htmlFor={campo}>{etiqueta}</Label>
            <Input
                id={campo}
                value={form.data[campo]}
                onChange={(e) => form.setData(campo, e.target.value)}
            />
            <InputError message={form.errors[campo]} />
        </div>
    );

    const alternar = (
        campo: 'modulos' | 'pasarelas',
        valor: string,
        marcado: boolean,
    ) => {
        form.setData(
            campo,
            marcado
                ? [...form.data[campo], valor]
                : form.data[campo].filter((v) => v !== valor),
        );
    };

    const enviar = (evento: FormEvent) => {
        evento.preventDefault();
        form.put(update().url, { preserveScroll: true });
    };

    return (
        <>
            <Head title="Configuraciones" />
            <form onSubmit={enviar} className="max-w-3xl space-y-6 p-4">
                <Heading
                    title="Configuraciones"
                    description="Lo que se cambia aquí aplica solo a esta instalación. Las llaves de pasarelas y servicios se cargan en el servidor, nunca aquí."
                />

                <fieldset disabled={!puedeEditar} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle>Marca y región</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="marca_nombre">
                                    Nombre del negocio
                                </Label>
                                <Input
                                    id="marca_nombre"
                                    value={form.data.marca_nombre}
                                    onChange={(e) =>
                                        form.setData(
                                            'marca_nombre',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={form.errors.marca_nombre}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="marca_correo_contacto">
                                    Correo de contacto
                                </Label>
                                <Input
                                    id="marca_correo_contacto"
                                    type="email"
                                    value={form.data.marca_correo_contacto}
                                    onChange={(e) =>
                                        form.setData(
                                            'marca_correo_contacto',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.marca_correo_contacto}
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="zona_horaria">
                                    Zona horaria
                                </Label>
                                <Input
                                    id="zona_horaria"
                                    list="zonas-horarias"
                                    value={form.data.zona_horaria}
                                    onChange={(e) =>
                                        form.setData(
                                            'zona_horaria',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <datalist id="zonas-horarias">
                                    {opciones.zonasHorarias.map((zona) => (
                                        <option key={zona} value={zona} />
                                    ))}
                                </datalist>
                                <InputError
                                    message={form.errors.zona_horaria}
                                />
                            </div>
                            {campoTexto('marca_telefono', 'Teléfono')}
                            {campoTexto('marca_whatsapp', 'WhatsApp')}
                            {campoTexto('marca_direccion', 'Dirección')}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Correos</CardTitle>
                            <CardDescription>
                                Remitente de los correos que salen del sistema.
                                El servidor de correo se configura en el
                                servidor.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="correo_remitente_nombre">
                                    Nombre del remitente
                                </Label>
                                <Input
                                    id="correo_remitente_nombre"
                                    value={form.data.correo_remitente_nombre}
                                    onChange={(e) =>
                                        form.setData(
                                            'correo_remitente_nombre',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={
                                        form.errors.correo_remitente_nombre
                                    }
                                />
                            </div>
                            <div className="grid gap-2">
                                <Label htmlFor="correo_remitente_direccion">
                                    Correo del remitente
                                </Label>
                                <Input
                                    id="correo_remitente_direccion"
                                    type="email"
                                    value={form.data.correo_remitente_direccion}
                                    onChange={(e) =>
                                        form.setData(
                                            'correo_remitente_direccion',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={
                                        form.errors.correo_remitente_direccion
                                    }
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Módulos activos</CardTitle>
                            <CardDescription>
                                Un módulo apagado desaparece del menú y del
                                editor de roles.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3 sm:grid-cols-2">
                            {opciones.modulos.map((modulo) => (
                                <label
                                    key={modulo.valor}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <Checkbox
                                        checked={form.data.modulos.includes(
                                            modulo.valor,
                                        )}
                                        onCheckedChange={(v) =>
                                            alternar(
                                                'modulos',
                                                modulo.valor,
                                                v === true,
                                            )
                                        }
                                    />
                                    {modulo.etiqueta}
                                </label>
                            ))}
                            <InputError message={form.errors.modulos} />
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Pagos y precios</CardTitle>
                        </CardHeader>
                        <CardContent className="grid gap-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                {opciones.pasarelas.map((pasarela) => (
                                    <label
                                        key={pasarela.valor}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={form.data.pasarelas.includes(
                                                pasarela.valor,
                                            )}
                                            onCheckedChange={(v) =>
                                                alternar(
                                                    'pasarelas',
                                                    pasarela.valor,
                                                    v === true,
                                                )
                                            }
                                        />
                                        {pasarela.etiqueta}
                                    </label>
                                ))}
                            </div>
                            <InputError message={form.errors.pasarelas} />
                            <label className="flex items-center gap-2 text-sm">
                                <Checkbox
                                    checked={form.data.precios_incluyen_iva}
                                    onCheckedChange={(v) =>
                                        form.setData(
                                            'precios_incluyen_iva',
                                            v === true,
                                        )
                                    }
                                />
                                Los precios cargados ya incluyen IVA
                            </label>
                            <div className="grid gap-2 sm:max-w-xs">
                                <Label htmlFor="pedido_monto_minimo">
                                    Compra mínima con IVA (0 = sin mínimo)
                                </Label>
                                <Input
                                    id="pedido_monto_minimo"
                                    type="number"
                                    min={0}
                                    step="0.01"
                                    value={form.data.pedido_monto_minimo}
                                    onChange={(e) =>
                                        form.setData(
                                            'pedido_monto_minimo',
                                            Number(e.target.value),
                                        )
                                    }
                                />
                                <InputError
                                    message={form.errors.pedido_monto_minimo}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle>Fronts actuales</CardTitle>
                            <CardDescription>
                                La API legado responde igual que el backend
                                anterior. Elige con cuál es compatible el front
                                de esta instalación.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-3">
                            {[
                                {
                                    valor: 'estandar',
                                    etiqueta:
                                        'La Farmacia Central, Luin o FarmadistOTC',
                                },
                                { valor: 'dimefa', etiqueta: 'Dimefa' },
                            ].map((opcion) => (
                                <label
                                    key={opcion.valor}
                                    className="flex items-center gap-2 text-sm"
                                >
                                    <input
                                        type="radio"
                                        name="api_legado_variante"
                                        value={opcion.valor}
                                        checked={
                                            form.data.api_legado_variante ===
                                            opcion.valor
                                        }
                                        onChange={() =>
                                            form.setData(
                                                'api_legado_variante',
                                                opcion.valor,
                                            )
                                        }
                                    />
                                    {opcion.etiqueta}
                                </label>
                            ))}
                            <InputError
                                message={form.errors.api_legado_variante}
                            />
                        </CardContent>
                    </Card>

                    {puedeEditar && (
                        <Button disabled={form.processing}>Guardar</Button>
                    )}
                </fieldset>
            </form>
        </>
    );
}

Configuraciones.layout = {
    breadcrumbs: [{ title: 'Configuraciones', href: edit() }],
};
