import { Head, useForm, useHttp } from '@inertiajs/react';
import { Bot, Send } from 'lucide-react';
import { useState } from 'react';
import {
    CampoAreaTexto,
    CampoCasilla,
    CampoSelect,
    CampoTexto,
} from '@/components/campos';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { configurar, index, preguntar } from '@/routes/asistente';

type Mensaje = { rol: 'usuario' | 'asistente'; texto: string };
type Configuracion = {
    proveedor: string;
    modelo: string;
    tiene_llave: boolean;
    en_panel: boolean;
    en_tienda: boolean;
    instrucciones: string;
};

const EJEMPLOS = [
    '¿Cuánto vendimos esta semana?',
    '¿Cuáles fueron los 5 productos más vendidos del mes?',
    '¿Cómo vamos contra el mes pasado?',
];

function Chat() {
    const [historial, setHistorial] = useState<Mensaje[]>([]);
    const [error, setError] = useState<string | null>(null);
    const http = useHttp<
        { mensaje: string; historial: Mensaje[] },
        { respuesta: string }
    >({ mensaje: '', historial: [] });

    const enviar = async (texto: string) => {
        const mensaje = texto.trim();

        if (mensaje === '' || http.processing) {
            return;
        }

        setError(null);
        http.transform(() => ({ mensaje, historial }));

        try {
            const { respuesta } = await http.post(preguntar().url);
            setHistorial((h) =>
                [
                    ...h,
                    { rol: 'usuario' as const, texto: mensaje },
                    { rol: 'asistente' as const, texto: respuesta },
                ].slice(-20),
            );
            http.setData('mensaje', '');
        } catch {
            setError(
                'El asistente no pudo responder. Intenta de nuevo en un momento.',
            );
        }
    };

    return (
        <Card>
            <CardContent className="space-y-4">
                <div className="max-h-[28rem] min-h-48 space-y-3 overflow-y-auto">
                    {historial.length === 0 && (
                        <div className="space-y-2 text-sm text-muted-foreground">
                            <p>
                                Pregunta por ventas, ganancias, productos o
                                existencias. El asistente solo consulta y ve lo
                                mismo que tú.
                            </p>
                            <div className="flex flex-wrap gap-2">
                                {EJEMPLOS.map((e) => (
                                    <Button
                                        key={e}
                                        variant="outline"
                                        size="sm"
                                        onClick={() => enviar(e)}
                                    >
                                        {e}
                                    </Button>
                                ))}
                            </div>
                        </div>
                    )}
                    {historial.map((m, i) => (
                        <div
                            key={i}
                            className={
                                m.rol === 'usuario'
                                    ? 'ml-auto max-w-[80%] rounded-lg bg-primary px-3 py-2 text-sm text-primary-foreground'
                                    : 'max-w-[90%] rounded-lg bg-muted px-3 py-2 text-sm whitespace-pre-wrap'
                            }
                        >
                            {m.texto}
                        </div>
                    ))}
                    {http.processing && (
                        <p className="text-sm text-muted-foreground">
                            Pensando…
                        </p>
                    )}
                    {error && <p className="text-sm text-red-600">{error}</p>}
                </div>
                <form
                    className="flex gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void enviar(http.data.mensaje);
                    }}
                >
                    <Input
                        value={http.data.mensaje}
                        onChange={(e) =>
                            http.setData('mensaje', e.target.value)
                        }
                        placeholder="Escribe tu pregunta"
                        aria-label="Pregunta"
                        maxLength={2000}
                    />
                    <Button disabled={http.processing} aria-label="Enviar">
                        <Send className="size-4" />
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

function Ajustes({
    configuracion,
    proveedores,
}: {
    configuracion: Configuracion;
    proveedores: { valor: string; nombre: string }[];
}) {
    const form = useForm({
        ...configuracion,
        api_key: '',
        quitar_llave: false,
    });

    return (
        <Card className="h-fit">
            <CardHeader>
                <CardTitle className="text-base">Configuración</CardTitle>
            </CardHeader>
            <CardContent>
                <form
                    className="space-y-3"
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(configurar().url, {
                            preserveScroll: true,
                            onSuccess: () =>
                                form.reset('api_key', 'quitar_llave'),
                        });
                    }}
                >
                    <CampoSelect
                        id="proveedor"
                        etiqueta="Proveedor"
                        ninguno="Sin proveedor"
                        valor={form.data.proveedor}
                        onCambio={(v) => form.setData('proveedor', v)}
                        opciones={proveedores}
                        error={form.errors.proveedor}
                    />
                    <CampoTexto
                        id="modelo"
                        etiqueta="Modelo (opcional)"
                        valor={form.data.modelo}
                        onCambio={(v) => form.setData('modelo', v)}
                        error={form.errors.modelo}
                        ayuda="Vacío usa el modelo por omisión del proveedor."
                    />
                    <CampoTexto
                        id="api_key"
                        etiqueta="Llave de la API"
                        tipo="password"
                        valor={form.data.api_key}
                        onCambio={(v) => form.setData('api_key', v)}
                        error={form.errors.api_key}
                        ayuda={
                            configuracion.tiene_llave
                                ? 'Hay una llave guardada (cifrada). Escribe otra solo para cambiarla.'
                                : 'Se guarda cifrada y nunca se vuelve a mostrar.'
                        }
                    />
                    {configuracion.tiene_llave && (
                        <CampoCasilla
                            id="quitar_llave"
                            etiqueta="Borrar la llave guardada"
                            marcado={form.data.quitar_llave}
                            onCambio={(v) => form.setData('quitar_llave', v)}
                        />
                    )}
                    <CampoCasilla
                        id="en_panel"
                        etiqueta="Usar en el panel"
                        marcado={form.data.en_panel}
                        onCambio={(v) => form.setData('en_panel', v)}
                    />
                    <CampoCasilla
                        id="en_tienda"
                        etiqueta="Usar en la tienda (API v2)"
                        marcado={form.data.en_tienda}
                        onCambio={(v) => form.setData('en_tienda', v)}
                    />
                    <CampoAreaTexto
                        id="instrucciones"
                        etiqueta="Indicaciones extra (opcional)"
                        valor={form.data.instrucciones}
                        onCambio={(v) => form.setData('instrucciones', v)}
                        error={form.errors.instrucciones}
                        filas={3}
                    />
                    <p className="text-xs text-muted-foreground">
                        Cada pregunta se cobra en tu cuenta del proveedor. Para
                        guardar te pedimos de nuevo tu contraseña.
                    </p>
                    <Button disabled={form.processing}>Guardar</Button>
                </form>
            </CardContent>
        </Card>
    );
}

export default function Asistente({
    disponible,
    configuracion,
    proveedores,
}: {
    disponible: boolean;
    configuracion: Configuracion | null;
    proveedores: { valor: string; nombre: string }[];
}) {
    return (
        <>
            <Head title="Asistente IA" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Asistente IA"
                    description="Pregunta en lenguaje normal por ventas, ganancias y productos."
                />
                <div className="grid gap-6 xl:grid-cols-[1fr_22rem]">
                    {disponible ? (
                        <Chat />
                    ) : (
                        <Card>
                            <CardContent className="flex items-center gap-3 text-sm text-muted-foreground">
                                <Bot className="size-5" />
                                {configuracion
                                    ? 'Elige un proveedor, carga la llave y enciende el asistente para el panel.'
                                    : 'El asistente aún no está encendido. Pídele a un administrador que lo configure.'}
                            </CardContent>
                        </Card>
                    )}
                    {configuracion && (
                        <Ajustes
                            configuracion={configuracion}
                            proveedores={proveedores}
                        />
                    )}
                </div>
            </div>
        </>
    );
}

Asistente.layout = {
    breadcrumbs: [{ title: 'Asistente IA', href: index() }],
};
