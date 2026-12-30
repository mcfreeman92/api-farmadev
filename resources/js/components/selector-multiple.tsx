import { useHttp } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Input } from '@/components/ui/input';

export type Elegido = { id: number; nombre: string; detalle?: string };
type Resultado = Elegido & { sku?: string };

/**
 * Elige varios elementos buscándolos en el servidor.
 */
export function SelectorMultiple({
    id,
    url,
    valor,
    onCambio,
    placeholder,
}: {
    id: string;
    url: string;
    valor: Elegido[];
    onCambio: (elegidos: Elegido[]) => void;
    placeholder: string;
}) {
    const [texto, setTexto] = useState('');
    const [resultados, setResultados] = useState<Resultado[]>([]);
    const { get } = useHttp<Record<string, never>, Resultado[]>({});
    const busqueda = texto.trim();

    useEffect(() => {
        if (busqueda.length < 2) {
            return;
        }

        let vigente = true;
        const espera = setTimeout(() => {
            get(`${url}?q=${encodeURIComponent(busqueda)}`)
                .then((r) => vigente && setResultados(r))
                .catch(() => vigente && setResultados([]));
        }, 250);

        return () => {
            vigente = false;
            clearTimeout(espera);
        };
        // get cambia en cada render; solo importa lo que se busca.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [busqueda, url]);

    const libres = resultados.filter((r) => !valor.some((v) => v.id === r.id));

    return (
        <div className="space-y-2">
            <div className="relative">
                <Input
                    id={id}
                    value={texto}
                    onChange={(e) => setTexto(e.target.value)}
                    onKeyDown={(e) => e.key === 'Enter' && e.preventDefault()}
                    placeholder={placeholder}
                    autoComplete="off"
                />
                {busqueda.length >= 2 && libres.length > 0 && (
                    <ul className="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-md border bg-popover shadow-md">
                        {libres.map((r) => (
                            <li key={r.id}>
                                <button
                                    type="button"
                                    className="w-full px-3 py-2 text-left text-sm hover:bg-accent"
                                    onClick={() => {
                                        onCambio([
                                            ...valor,
                                            {
                                                id: r.id,
                                                nombre: r.nombre,
                                                detalle: r.detalle ?? r.sku,
                                            },
                                        ]);
                                        setTexto('');
                                    }}
                                >
                                    {r.nombre}
                                    <span className="block text-xs text-muted-foreground">
                                        {r.detalle ?? r.sku}
                                    </span>
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            {valor.length > 0 && (
                <ul className="flex flex-wrap gap-1.5">
                    {valor.map((v) => (
                        <li
                            key={v.id}
                            title={v.detalle}
                            className="flex items-center gap-1 rounded-full bg-secondary py-1 pr-1 pl-3 text-xs text-secondary-foreground"
                        >
                            {v.nombre}
                            <button
                                type="button"
                                aria-label={`Quitar ${v.nombre}`}
                                className="rounded-full p-0.5 hover:bg-background"
                                onClick={() =>
                                    onCambio(valor.filter((x) => x.id !== v.id))
                                }
                            >
                                <X className="size-3.5" />
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
