/**
 * Propone una paleta con los colores que más se ven en un logotipo. Corre en
 * el navegador, así que sirve antes de subir el archivo.
 */
export async function coloresDelLogo(
    src: string,
    maximo = 5,
): Promise<string[]> {
    const imagen = new Image();
    imagen.crossOrigin = 'anonymous';
    imagen.src = src;
    await imagen.decode();

    const lado = 120;
    const escala = lado / Math.max(imagen.width, imagen.height, 1);
    const lienzo = document.createElement('canvas');
    lienzo.width = Math.max(1, Math.round(imagen.width * escala));
    lienzo.height = Math.max(1, Math.round(imagen.height * escala));
    const contexto = lienzo.getContext('2d', { willReadFrequently: true });

    if (!contexto) {
        return [];
    }

    contexto.drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
    const { data } = contexto.getImageData(0, 0, lienzo.width, lienzo.height);

    return agruparColores(data, maximo);
}

type Grupo = { r: number; g: number; b: number; pixeles: number };

/**
 * Recibe píxeles RGBA y devuelve los colores dominantes en hexadecimal. El
 * fondo blanco y lo transparente no cuentan.
 */
export function agruparColores(
    pixeles: Uint8ClampedArray,
    maximo: number,
): string[] {
    const cubos = new Map<number, Grupo>();

    for (let i = 0; i < pixeles.length; i += 4) {
        const [r, g, b, a] = [
            pixeles[i],
            pixeles[i + 1],
            pixeles[i + 2],
            pixeles[i + 3],
        ];

        if (a < 200 || Math.min(r, g, b) > 235) {
            continue;
        }

        const clave = ((r >> 4) << 8) | ((g >> 4) << 4) | (b >> 4);
        const cubo = cubos.get(clave) ?? { r: 0, g: 0, b: 0, pixeles: 0 };
        cubo.r += r;
        cubo.g += g;
        cubo.b += b;
        cubo.pixeles++;
        cubos.set(clave, cubo);
    }

    const total = [...cubos.values()].reduce((s, c) => s + c.pixeles, 0);
    const elegidos: Grupo[] = [];

    for (const cubo of [...cubos.values()].sort(
        (a, b) => b.pixeles - a.pixeles,
    )) {
        const color = {
            r: cubo.r / cubo.pixeles,
            g: cubo.g / cubo.pixeles,
            b: cubo.b / cubo.pixeles,
            pixeles: cubo.pixeles,
        };
        const parecido = elegidos.find((e) => distancia(e, color) < 70);

        // Los bordes suavizados de un color suman al color, no crean otro.
        if (parecido) {
            parecido.pixeles += color.pixeles;
        } else if (color.pixeles > total * 0.01) {
            elegidos.push(color);
        }
    }

    // El principal es el color con más presencia que no sea gris ni negro.
    return elegidos
        .sort((a, b) => peso(b) - peso(a))
        .slice(0, maximo)
        .map(aHex);
}

function peso(c: Grupo): number {
    const viveza = Math.max(c.r, c.g, c.b) - Math.min(c.r, c.g, c.b);

    return c.pixeles * (viveza < 30 ? 0.05 : 1);
}

function distancia(a: Grupo, b: Grupo): number {
    return Math.hypot(a.r - b.r, a.g - b.g, a.b - b.b);
}

function aHex({ r, g, b }: Grupo): string {
    return `#${[r, g, b]
        .map((v) => Math.round(v).toString(16).padStart(2, '0'))
        .join('')}`;
}
