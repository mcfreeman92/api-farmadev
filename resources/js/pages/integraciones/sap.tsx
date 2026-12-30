import { Head, router, useForm, usePoll } from '@inertiajs/react';
import { useState } from 'react';
import {
    CampoAreaTexto,
    CampoCasilla,
    CampoSelect,
    CampoTexto,
} from '@/components/campos';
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
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { entero, fechaHora, pesos } from '@/lib/formato';
import { borrar } from '@/routes/integraciones/sap/conexion';
import {
    conexion as guardarConexion,
    importar,
    index,
    leer,
    mapeo as guardarMapeo,
    vistaPrevia,
} from '@/routes/integraciones/sap';

type Conexion = {
    url: string;
    base_datos: string;
    usuario: string;
    contrasena_guardada: boolean;
    ca_guardada: boolean;
    ilegible: boolean;
    lista: boolean;
};

type Estructura = {
    leida_el: string;
    campos: { campo: string; ejemplo: string }[];
    almacenes: { codigo: string; nombre: string; direccion: string }[];
    grupos: { codigo: string; nombre: string }[];
    listas: { codigo: string; nombre: string }[];
};

type Mapeo = {
    campos: Record<string, { campo: string; solo_vacio: boolean }>;
    lista: number;
    listas: Record<string, number>;
    precios: boolean;
    existencias: boolean;
    restar_comprometido: boolean;
    crear_productos: boolean;
    solo_grupos_ligados: boolean;
    apagar_ausentes: boolean;
    fabricantes: boolean;
    promociones: boolean;
};

type Sucursal = { id: number; nombre: string; codigo_almacen: string | null };
type Categoria = { id: number; nombre: string; codigo_externo: string | null };

type Importacion = {
    id: number;
    estado: string;
    estado_nombre: string;
    corriendo: boolean;
    quien: string;
    cuenta: Record<string, number> | null;
    errores: { codigo: string; mensaje: string }[];
    mensaje: string | null;
    inicio: string | null;
    fin: string | null;
};

type Previa = {
    codigo: string;
    activo: boolean;
    iva_tasa: number | null;
    campos: Record<string, string | number>;
    categoria: string | null;
    sucursales: { nombre: string; precio: number | null; existencia: number }[];
};

type Props = {
    conexion: Conexion;
    estructura: Estructura | null;
    mapeo: Mapeo;
    cadaMinutos: number;
    frecuencias: number[];
    destinos: { valor: string; nombre: string }[];
    sucursales: Sucursal[];
    categorias: Categoria[];
    importaciones: Importacion[];
    puedeEditar: boolean;
};

const CUENTAS: Record<string, string> = {
    articulos: 'artículos',
    nuevos: 'nuevos',
    omitidos: 'omitidos',
    precios: 'precios por sucursal',
    laboratorios: 'laboratorios nuevos',
    apagados: 'apagados',
    promociones: 'promociones',
};

function frecuencia(minutos: number): string {
    if (minutos === 0) {
        return 'Solo cuando yo la pida';
    }

    if (minutos === 1440) {
        return 'Una vez al día (3:00)';
    }

    return minutos < 60
        ? `Cada ${minutos} minutos`
        : minutos === 60
          ? 'Cada hora'
          : `Cada ${minutos / 60} horas`;
}

function TarjetaConexion({
    conexion,
    leida,
    puedeEditar,
}: {
    conexion: Conexion;
    leida: string | null;
    puedeEditar: boolean;
}) {
    const [conCa, setConCa] = useState(false);
    const [leyendo, setLeyendo] = useState(false);
    const form = useForm({
        url: conexion.url,
        base_datos: conexion.base_datos,
        usuario: conexion.usuario,
        contrasena: '',
        ca: '',
        quitar_ca: false,
    });

    return (
        <Card>
            <CardHeader>
                <CardTitle className="flex items-center justify-between gap-2">
                    1. Conexión
                    <Estado
                        clave={conexion.lista ? 'activo' : null}
                        nombre={conexion.lista ? 'Guardada' : 'Sin configurar'}
                    />
                </CardTitle>
                <CardDescription>
                    Service Layer de SAP Business One. Solo se lee: la tienda
                    nunca escribe en SAP.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(guardarConexion().url, {
                            preserveScroll: true,
                        });
                    }}
                >
                    <fieldset disabled={!puedeEditar} className="space-y-4">
                        {conexion.ilegible && (
                            <p className="text-sm text-destructive">
                                La conexión se guardó con otra llave de la
                                aplicación y no se puede leer. Vuelve a
                                cargarla.
                            </p>
                        )}
                        <div className="grid gap-4 md:grid-cols-2">
                            <CampoTexto
                                id="url"
                                etiqueta="Dirección"
                                valor={form.data.url}
                                onCambio={(v) => form.setData('url', v)}
                                error={form.errors.url}
                                placeholder="https://servidor:50000/b1s/v1"
                                requerido
                            />
                            <CampoTexto
                                id="base_datos"
                                etiqueta="Base de datos"
                                valor={form.data.base_datos}
                                onCambio={(v) => form.setData('base_datos', v)}
                                error={form.errors.base_datos}
                                requerido
                            />
                            <CampoTexto
                                id="usuario"
                                etiqueta="Usuario"
                                valor={form.data.usuario}
                                onCambio={(v) => form.setData('usuario', v)}
                                error={form.errors.usuario}
                                ayuda="Conviene uno propio para la tienda, con permiso de solo lectura."
                                requerido
                            />
                            <CampoTexto
                                id="contrasena"
                                etiqueta="Contraseña"
                                tipo="password"
                                valor={form.data.contrasena}
                                onCambio={(v) => form.setData('contrasena', v)}
                                error={form.errors.contrasena}
                                placeholder={
                                    conexion.contrasena_guardada
                                        ? 'Guardada. Escribe otra para cambiarla'
                                        : undefined
                                }
                            />
                        </div>
                        {conexion.ca_guardada && (
                            <CampoCasilla
                                id="quitar_ca"
                                etiqueta="Quitar el certificado propio guardado"
                                marcado={form.data.quitar_ca}
                                onCambio={(v) => form.setData('quitar_ca', v)}
                            />
                        )}
                        {conCa ? (
                            <CampoAreaTexto
                                id="ca"
                                etiqueta="Certificado del servidor (PEM)"
                                valor={form.data.ca}
                                onCambio={(v) => form.setData('ca', v)}
                                error={form.errors.ca}
                            />
                        ) : (
                            <Button
                                type="button"
                                variant="link"
                                className="h-auto p-0"
                                onClick={() => setConCa(true)}
                            >
                                {conexion.ca_guardada
                                    ? 'Cambiar el certificado propio'
                                    : 'Mi servidor usa un certificado propio'}
                            </Button>
                        )}
                        {puedeEditar && (
                            <div className="flex flex-wrap items-center gap-2">
                                <Button disabled={form.processing}>
                                    Guardar conexión
                                </Button>
                                {conexion.lista && (
                                    <>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={form.isDirty || leyendo}
                                            onClick={() =>
                                                router.post(
                                                    leer().url,
                                                    {},
                                                    {
                                                        preserveScroll: true,
                                                        onStart: () =>
                                                            setLeyendo(true),
                                                        onFinish: () =>
                                                            setLeyendo(false),
                                                    },
                                                )
                                            }
                                        >
                                            {leyendo
                                                ? 'Leyendo…'
                                                : 'Probar y leer datos de SAP'}
                                        </Button>
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            onClick={() => {
                                                if (
                                                    window.confirm(
                                                        '¿Borrar la conexión con SAP? El catálogo se queda como está.',
                                                    )
                                                ) {
                                                    router.delete(
                                                        borrar().url,
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }
                                            }}
                                        >
                                            Borrar conexión
                                        </Button>
                                    </>
                                )}
                                {leida && (
                                    <span className="text-xs text-muted-foreground">
                                        Datos leídos: {fechaHora(leida)}
                                    </span>
                                )}
                            </div>
                        )}
                    </fieldset>
                </form>
            </CardContent>
        </Card>
    );
}

function TarjetaMapeo({
    estructura,
    mapeo,
    cadaMinutos,
    frecuencias,
    destinos,
    sucursales,
    categorias,
    puedeEditar,
}: Omit<Props, 'conexion' | 'importaciones'>) {
    // Lo ya ligado se muestra aunque no se haya leído SAP en esta instalación.
    const almacenes = [
        ...(estructura?.almacenes ?? []),
        ...sucursales
            .filter(
                (s) =>
                    s.codigo_almacen &&
                    !estructura?.almacenes.some(
                        (a) => a.codigo === s.codigo_almacen,
                    ),
            )
            .map((s) => ({
                codigo: s.codigo_almacen ?? '',
                nombre: s.nombre,
                direccion: '',
            })),
    ];
    const grupos = [
        ...(estructura?.grupos ?? []),
        ...categorias
            .filter(
                (c) =>
                    c.codigo_externo &&
                    !estructura?.grupos.some(
                        (g) => g.codigo === c.codigo_externo,
                    ),
            )
            .map((c) => ({ codigo: c.codigo_externo ?? '', nombre: c.nombre })),
    ];
    const form = useForm({
        ...mapeo,
        campos: Object.fromEntries(
            destinos.map((d) => [
                d.valor,
                mapeo.campos[d.valor] ?? { campo: '', solo_vacio: false },
            ]),
        ),
        lista: String(mapeo.lista),
        cada_minutos: String(cadaMinutos),
        almacenes: almacenes.map((a) => ({
            codigo: a.codigo,
            destino: String(
                sucursales.find((s) => s.codigo_almacen === a.codigo)?.id ?? '',
            ),
            lista: String(mapeo.listas[a.codigo] ?? ''),
        })),
        grupos: grupos.map((g) => ({
            codigo: g.codigo,
            destino: String(
                categorias.find((c) => c.codigo_externo === g.codigo)?.id ?? '',
            ),
        })),
    });
    const errores = form.errors as Record<string, string | undefined>;
    const listas = (estructura?.listas ?? []).map((l) => ({
        valor: l.codigo,
        nombre: `${l.codigo}. ${l.nombre}`,
    }));
    const opcionesSucursal = [
        { valor: 'crear', nombre: 'Crear sucursal nueva' },
        ...sucursales.map((s) => ({ valor: String(s.id), nombre: s.nombre })),
    ];
    const opcionesCategoria = [
        { valor: 'crear', nombre: 'Crear categoría nueva' },
        ...categorias.map((c) => ({ valor: String(c.id), nombre: c.nombre })),
    ];
    const cambiarCampo = (
        destino: string,
        parte: Partial<{ campo: string; solo_vacio: boolean }>,
    ) =>
        form.setData('campos', {
            ...form.data.campos,
            [destino]: { ...form.data.campos[destino], ...parte },
        });
    const cambiarAlmacen = (
        i: number,
        parte: Partial<{ destino: string; lista: string }>,
    ) =>
        form.setData(
            'almacenes',
            form.data.almacenes.map((a, j) =>
                j === i ? { ...a, ...parte } : a,
            ),
        );
    const cambiarGrupo = (i: number, destino: string) =>
        form.setData(
            'grupos',
            form.data.grupos.map((g, j) => (j === i ? { ...g, destino } : g)),
        );
    const casilla = (
        clave:
            | 'precios'
            | 'existencias'
            | 'restar_comprometido'
            | 'crear_productos'
            | 'solo_grupos_ligados'
            | 'apagar_ausentes'
            | 'fabricantes'
            | 'promociones',
        etiqueta: string,
        ayuda?: string,
    ) => (
        <CampoCasilla
            id={clave}
            etiqueta={etiqueta}
            ayuda={ayuda}
            marcado={form.data[clave]}
            onCambio={(v) => form.setData(clave, v)}
        />
    );

    return (
        <Card>
            <CardHeader>
                <CardTitle>2. Equivalencias</CardTitle>
                <CardDescription>
                    Qué dato de SAP llena cada dato de la tienda. Lo que dejes
                    vacío no se importa y se sigue manejando en el panel.
                </CardDescription>
            </CardHeader>
            <CardContent>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.put(guardarMapeo().url, { preserveScroll: true });
                    }}
                >
                    <fieldset disabled={!puedeEditar} className="space-y-8">
                        <section className="space-y-3">
                            <h3 className="font-medium">Datos del producto</h3>
                            <datalist id="campos-sap">
                                {estructura?.campos.map((c) => (
                                    <option key={c.campo} value={c.campo}>
                                        {c.ejemplo}
                                    </option>
                                ))}
                            </datalist>
                            <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                                {destinos.map((d) => {
                                    const actual = form.data.campos[d.valor];
                                    const ejemplo = estructura?.campos.find(
                                        (c) => c.campo === actual.campo,
                                    )?.ejemplo;

                                    return (
                                        <div
                                            key={d.valor}
                                            className="space-y-2 rounded-lg border p-3"
                                        >
                                            <CampoTexto
                                                id={`campo-${d.valor}`}
                                                etiqueta={d.nombre}
                                                valor={actual.campo}
                                                onCambio={(campo) =>
                                                    cambiarCampo(d.valor, {
                                                        campo,
                                                    })
                                                }
                                                list="campos-sap"
                                                placeholder="No importar"
                                                ayuda={
                                                    ejemplo
                                                        ? `Ejemplo: ${ejemplo}`
                                                        : undefined
                                                }
                                                error={
                                                    errores[
                                                        `campos.${d.valor}.campo`
                                                    ]
                                                }
                                            />
                                            {actual.campo && (
                                                <CampoCasilla
                                                    id={`vacio-${d.valor}`}
                                                    etiqueta="Solo si está vacío en la tienda"
                                                    marcado={actual.solo_vacio}
                                                    onCambio={(solo_vacio) =>
                                                        cambiarCampo(d.valor, {
                                                            solo_vacio,
                                                        })
                                                    }
                                                />
                                            )}
                                        </div>
                                    );
                                })}
                            </div>
                        </section>

                        <section className="space-y-3">
                            <h3 className="font-medium">
                                Almacenes, sucursales y precios
                            </h3>
                            {listas.length > 0 ? (
                                <CampoSelect
                                    id="lista"
                                    etiqueta="Lista de precios general"
                                    valor={form.data.lista}
                                    onCambio={(v) => form.setData('lista', v)}
                                    opciones={listas}
                                    error={errores.lista}
                                    className="max-w-sm"
                                />
                            ) : (
                                <CampoTexto
                                    id="lista"
                                    etiqueta="Número de la lista de precios general"
                                    tipo="number"
                                    min={1}
                                    valor={form.data.lista}
                                    onCambio={(v) => form.setData('lista', v)}
                                    error={errores.lista}
                                    className="max-w-sm"
                                />
                            )}
                            {almacenes.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Lee los datos de SAP para ver sus almacenes.
                                </p>
                            ) : (
                                <div className="overflow-hidden rounded-lg border">
                                    <Table>
                                        <TableHeader>
                                            <TableRow>
                                                <TableHead>
                                                    Almacén en SAP
                                                </TableHead>
                                                <TableHead>Sucursal</TableHead>
                                                <TableHead>
                                                    Lista de precios
                                                </TableHead>
                                            </TableRow>
                                        </TableHeader>
                                        <TableBody>
                                            {almacenes.map((a, i) => (
                                                <TableRow key={a.codigo}>
                                                    <TableCell className="whitespace-normal">
                                                        <span className="font-medium">
                                                            {a.codigo}
                                                        </span>{' '}
                                                        {a.nombre}
                                                    </TableCell>
                                                    <TableCell>
                                                        <CampoSelect
                                                            id={`almacen-${i}`}
                                                            etiqueta=""
                                                            valor={
                                                                form.data
                                                                    .almacenes[
                                                                    i
                                                                ].destino
                                                            }
                                                            onCambio={(
                                                                destino,
                                                            ) =>
                                                                cambiarAlmacen(
                                                                    i,
                                                                    { destino },
                                                                )
                                                            }
                                                            opciones={
                                                                opcionesSucursal
                                                            }
                                                            ninguno="No importar"
                                                            error={
                                                                errores[
                                                                    `almacenes.${i}.destino`
                                                                ]
                                                            }
                                                        />
                                                    </TableCell>
                                                    <TableCell>
                                                        <CampoSelect
                                                            id={`lista-${i}`}
                                                            etiqueta=""
                                                            valor={
                                                                form.data
                                                                    .almacenes[
                                                                    i
                                                                ].lista
                                                            }
                                                            onCambio={(lista) =>
                                                                cambiarAlmacen(
                                                                    i,
                                                                    { lista },
                                                                )
                                                            }
                                                            opciones={listas}
                                                            ninguno="La general"
                                                        />
                                                    </TableCell>
                                                </TableRow>
                                            ))}
                                        </TableBody>
                                    </Table>
                                </div>
                            )}
                        </section>

                        <section className="space-y-3">
                            <h3 className="font-medium">
                                Grupos de artículos y categorías
                            </h3>
                            {grupos.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    Lee los datos de SAP para ver sus grupos.
                                </p>
                            ) : (
                                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                                    {grupos.map((g, i) => (
                                        <CampoSelect
                                            key={g.codigo}
                                            id={`grupo-${i}`}
                                            etiqueta={`${g.codigo}. ${g.nombre}`}
                                            valor={form.data.grupos[i].destino}
                                            onCambio={(v) => cambiarGrupo(i, v)}
                                            opciones={opcionesCategoria}
                                            ninguno="Sin categoría"
                                            error={
                                                errores[`grupos.${i}.destino`]
                                            }
                                        />
                                    ))}
                                </div>
                            )}
                        </section>

                        <section className="space-y-3">
                            <h3 className="font-medium">Qué se importa</h3>
                            <div className="grid gap-3 md:grid-cols-2">
                                {casilla('precios', 'Precios')}
                                {casilla('existencias', 'Existencias')}
                                {casilla(
                                    'restar_comprometido',
                                    'Restar lo comprometido en SAP',
                                    'Las piezas apartadas en pedidos de SAP no se ofrecen.',
                                )}
                                {casilla(
                                    'crear_productos',
                                    'Dar de alta los productos nuevos',
                                    'Sin esto, solo se actualizan los que ya están en la tienda.',
                                )}
                                {casilla(
                                    'solo_grupos_ligados',
                                    'Solo los grupos ligados a una categoría',
                                )}
                                {casilla(
                                    'fabricantes',
                                    'Fabricantes como laboratorios',
                                    'Da de alta los que falten y conserva nombres y logos.',
                                )}
                                {casilla(
                                    'apagar_ausentes',
                                    'Apagar lo que ya no venga de SAP',
                                    'Se apagan, no se borran. Los creados a mano no se tocan.',
                                )}
                                {casilla(
                                    'promociones',
                                    'Promociones del complemento SO1',
                                    'Solo si tu SAP tiene las tablas U_SO1. Las creadas en el panel no se tocan.',
                                )}
                            </div>
                        </section>

                        <CampoSelect
                            id="cada_minutos"
                            etiqueta="Frecuencia"
                            valor={form.data.cada_minutos}
                            onCambio={(v) => form.setData('cada_minutos', v)}
                            opciones={frecuencias.map((f) => ({
                                valor: String(f),
                                nombre: frecuencia(f),
                            }))}
                            error={errores.cada_minutos}
                            className="max-w-sm"
                        />
                        {form.hasErrors && (
                            <p className="text-sm text-destructive">
                                Hay datos por corregir antes de guardar.
                            </p>
                        )}
                        {puedeEditar && (
                            <Button disabled={form.processing}>
                                Guardar equivalencias
                            </Button>
                        )}
                    </fieldset>
                </form>
            </CardContent>
        </Card>
    );
}

function TablaPrevia({
    filas,
    destinos,
}: {
    filas: Previa[];
    destinos: Props['destinos'];
}) {
    const columnas = destinos.filter((d) =>
        filas.some((f) => f.campos[d.valor] !== undefined),
    );

    return (
        <div className="overflow-hidden rounded-lg border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>Código</TableHead>
                        {columnas.map((c) => (
                            <TableHead key={c.valor}>{c.nombre}</TableHead>
                        ))}
                        <TableHead>IVA</TableHead>
                        <TableHead>Categoría</TableHead>
                        <TableHead>Precio y existencia</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {filas.map((f) => (
                        <TableRow key={f.codigo}>
                            <TableCell>
                                {f.codigo}
                                {!f.activo && (
                                    <span className="block text-xs text-muted-foreground">
                                        Inactivo
                                    </span>
                                )}
                            </TableCell>
                            {columnas.map((c) => (
                                <TableCell
                                    key={c.valor}
                                    className="max-w-64 whitespace-normal"
                                >
                                    {f.campos[c.valor] ?? ''}
                                </TableCell>
                            ))}
                            <TableCell>
                                {f.iva_tasa === null ? '' : `${f.iva_tasa}%`}
                            </TableCell>
                            <TableCell>{f.categoria}</TableCell>
                            <TableCell>
                                {f.sucursales.map((s) => (
                                    <span key={s.nombre} className="block">
                                        {s.nombre}:{' '}
                                        {s.precio === null
                                            ? 'sin precio'
                                            : pesos(s.precio)}
                                        , {entero(s.existencia)} pzas
                                    </span>
                                ))}
                            </TableCell>
                        </TableRow>
                    ))}
                </TableBody>
            </Table>
        </div>
    );
}

function TarjetaImportar({
    lista,
    importaciones,
    destinos,
    puedeEditar,
}: {
    lista: boolean;
    importaciones: Importacion[];
    destinos: Props['destinos'];
    puedeEditar: boolean;
}) {
    const [previa, setPrevia] = useState<Previa[] | null>(null);
    const [ocupado, setOcupado] = useState(false);
    usePoll(5000, { only: ['importaciones'] });

    return (
        <Card>
            <CardHeader>
                <CardTitle>3. Importar</CardTitle>
                <CardDescription>
                    La vista previa muestra cómo quedarían diez artículos con
                    las equivalencias guardadas, sin cambiar nada.
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
                {puedeEditar && (
                    <div className="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            disabled={!lista || ocupado}
                            onClick={() =>
                                router.post(
                                    vistaPrevia().url,
                                    {},
                                    {
                                        preserveScroll: true,
                                        onStart: () => setOcupado(true),
                                        onFinish: () => setOcupado(false),
                                        onFlash: (flash) => {
                                            const filas = (
                                                flash as {
                                                    vistaPrevia?: Previa[];
                                                }
                                            ).vistaPrevia;

                                            if (filas) {
                                                setPrevia(filas);
                                            }
                                        },
                                    },
                                )
                            }
                        >
                            {ocupado ? 'Leyendo…' : 'Vista previa'}
                        </Button>
                        <Button
                            disabled={
                                !lista || importaciones.some((i) => i.corriendo)
                            }
                            onClick={() =>
                                router.post(
                                    importar().url,
                                    {},
                                    { preserveScroll: true },
                                )
                            }
                        >
                            Importar ahora
                        </Button>
                    </div>
                )}
                {previa &&
                    (previa.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            SAP no devolvió artículos con esas condiciones.
                        </p>
                    ) : (
                        <TablaPrevia filas={previa} destinos={destinos} />
                    ))}
                <div className="overflow-hidden rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Inicio</TableHead>
                                <TableHead>Quién</TableHead>
                                <TableHead>Estado</TableHead>
                                <TableHead>Resultado</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {importaciones.length === 0 && (
                                <TableRow>
                                    <TableCell
                                        colSpan={4}
                                        className="py-8 text-center text-muted-foreground"
                                    >
                                        Aún no hay importaciones.
                                    </TableCell>
                                </TableRow>
                            )}
                            {importaciones.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell>{fechaHora(i.inicio)}</TableCell>
                                    <TableCell>{i.quien}</TableCell>
                                    <TableCell>
                                        <Estado
                                            clave={i.estado}
                                            nombre={i.estado_nombre}
                                        />
                                    </TableCell>
                                    <TableCell className="whitespace-normal">
                                        {i.cuenta &&
                                            Object.entries(CUENTAS)
                                                .filter(([c]) => i.cuenta?.[c])
                                                .map(
                                                    ([c, nombre]) =>
                                                        `${entero(i.cuenta?.[c])} ${nombre}`,
                                                )
                                                .join(', ')}
                                        {i.mensaje && (
                                            <span className="block text-muted-foreground">
                                                {i.mensaje}
                                            </span>
                                        )}
                                        {i.errores.length > 0 && (
                                            <details className="mt-1 text-xs">
                                                <summary className="cursor-pointer">
                                                    Ver errores
                                                </summary>
                                                <ul className="mt-1 space-y-0.5">
                                                    {i.errores.map((e) => (
                                                        <li key={e.codigo}>
                                                            {e.codigo}:{' '}
                                                            {e.mensaje}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </details>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>
    );
}

export default function ImportarDeSap({
    conexion,
    importaciones,
    ...resto
}: Props) {
    return (
        <>
            <Head title="Importar de SAP" />
            <div className="space-y-6 p-4">
                <Heading
                    title="Importar de SAP"
                    description="Trae productos, precios y existencias de SAP Business One con las equivalencias que tú definas."
                />
                <TarjetaConexion
                    // Al guardar, el formulario vuelve a leer lo guardado.
                    key={`c-${JSON.stringify(conexion)}`}
                    conexion={conexion}
                    leida={resto.estructura?.leida_el ?? null}
                    puedeEditar={resto.puedeEditar}
                />
                <TarjetaMapeo
                    key={`m-${resto.estructura?.leida_el}-${JSON.stringify([resto.mapeo, resto.sucursales, resto.categorias])}`}
                    {...resto}
                />
                <TarjetaImportar
                    lista={conexion.lista}
                    importaciones={importaciones}
                    destinos={resto.destinos}
                    puedeEditar={resto.puedeEditar}
                />
            </div>
        </>
    );
}

ImportarDeSap.layout = {
    breadcrumbs: [{ title: 'Importar de SAP', href: index() }],
};
