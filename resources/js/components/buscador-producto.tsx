import { X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

export type ProductoElegido = { id: number; nombre: string; sku: string };

/**
 * Campo para elegir un producto buscándolo por nombre o SKU.
 */
export function BuscadorProducto({
    url,
    valor,
    onCambio,
    id,
}: {
    url: string;
    valor: ProductoElegido | null;
    onCambio: (producto: ProductoElegido | null) => void;
    id: string;
}) {
    const [texto, setTexto] = useState('');
    const [resultados, setResultados] = useState<ProductoElegido[]>([]);

    useEffect(() => {
        if (texto.trim().length < 2) {
            return;
        }

        const control = new AbortController();
        const espera = window.setTimeout(async () => {
            try {
                const respuesta = await fetch(
                    `${url}?q=${encodeURIComponent(texto)}`,
                    {
                        headers: { Accept: 'application/json' },
                        signal: control.signal,
                    },
                );

                if (respuesta.ok) {
                    setResultados(
                        (await respuesta.json()) as ProductoElegido[],
                    );
                }
            } catch {
                // Búsqueda cancelada por otra más nueva.
            }
        }, 250);

        return () => {
            window.clearTimeout(espera);
            control.abort();
        };
    }, [texto, url]);

    if (valor) {
        return (
            <div className="flex items-center justify-between gap-2 rounded-md border px-3 py-2 text-sm">
                <span>
                    {valor.nombre}
                    <span className="block text-xs text-muted-foreground">
                        {valor.sku}
                    </span>
                </span>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    onClick={() => onCambio(null)}
                    aria-label="Quitar producto"
                >
                    <X />
                </Button>
            </div>
        );
    }

    return (
        <div className="relative">
            <Input
                id={id}
                value={texto}
                onChange={(e) => setTexto(e.target.value)}
                placeholder="Escribe el nombre o el SKU"
                autoComplete="off"
            />
            {texto.trim().length >= 2 && resultados.length > 0 && (
                <ul className="absolute z-10 mt-1 max-h-64 w-full overflow-y-auto rounded-md border bg-popover shadow-md">
                    {resultados.map((p) => (
                        <li key={p.id}>
                            <button
                                type="button"
                                className="w-full px-3 py-2 text-left text-sm hover:bg-accent"
                                onClick={() => {
                                    onCambio(p);
                                    setTexto('');
                                    setResultados([]);
                                }}
                            >
                                {p.nombre}
                                <span className="block text-xs text-muted-foreground">
                                    {p.sku}
                                </span>
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}
