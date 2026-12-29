import { usePage } from '@inertiajs/react';
import { FileSpreadsheet } from 'lucide-react';
import { Button } from '@/components/ui/button';

/**
 * Descarga el listado actual, con sus filtros, en un archivo que abre Excel.
 */
export function BotonExportar() {
    const { url } = usePage();
    const destino = `${url}${url.includes('?') ? '&' : '?'}exportar=1`;

    return (
        <Button variant="outline" asChild>
            <a href={destino}>
                <FileSpreadsheet className="size-4" /> Exportar Excel
            </a>
        </Button>
    );
}
