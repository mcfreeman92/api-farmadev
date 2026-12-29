import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { Paginado } from '@/types';

export default function Paginacion<T>({ pagina }: { pagina: Paginado<T> }) {
    if (pagina.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-between gap-4 text-sm text-muted-foreground">
            <span>
                {pagina.from}–{pagina.to} de {pagina.total}
            </span>
            <div className="flex gap-2">
                <Button
                    variant="outline"
                    size="sm"
                    asChild={pagina.prev_page_url !== null}
                    disabled={pagina.prev_page_url === null}
                >
                    {pagina.prev_page_url ? (
                        <Link href={pagina.prev_page_url} preserveScroll>
                            Anterior
                        </Link>
                    ) : (
                        <span>Anterior</span>
                    )}
                </Button>
                <Button
                    variant="outline"
                    size="sm"
                    asChild={pagina.next_page_url !== null}
                    disabled={pagina.next_page_url === null}
                >
                    {pagina.next_page_url ? (
                        <Link href={pagina.next_page_url} preserveScroll>
                            Siguiente
                        </Link>
                    ) : (
                        <span>Siguiente</span>
                    )}
                </Button>
            </div>
        </div>
    );
}
