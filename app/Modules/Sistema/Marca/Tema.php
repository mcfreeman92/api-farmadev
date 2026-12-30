<?php

namespace App\Modules\Sistema\Marca;

/**
 * Reparte los colores de la marca en todo el panel.
 *
 * Recibe de uno a ocho colores en el orden que elija el cliente. El primero
 * es el principal (botones, opción activa); el más oscuro da el menú; el
 * segundo, los resaltados; y todos entran en gráficas e indicadores. El
 * contraste se corrige solo, así que cualquier paleta queda legible en modo
 * claro y oscuro.
 */
final class Tema
{
    public const MAXIMO = 8;

    /** Paletas propuestas. La primera es la que trae una instalación nueva. */
    public const PALETAS = [
        'Salud' => ['#0f7c82', '#0b3442', '#f26b5e', '#f2b134', '#5b7fdb'],
        'Clínica' => ['#2563eb', '#13294b', '#14b8a6', '#f59e0b', '#8b5cf6'],
        'Botánica' => ['#2f855a', '#1c3d2e', '#d97745', '#e3b23c', '#4a90a4'],
        'Cereza' => ['#c2255c', '#3b1530', '#f08c5a', '#7c5cbf', '#2a9d8f'],
        'Cobalto' => ['#4338ca', '#1e1b4b', '#06b6d4', '#ec4899', '#84cc16'],
    ];

    /** @var non-empty-list<Color> */
    private readonly array $colores;

    /**
     * @param  list<string>  $hex  Vacía: la paleta de inicio.
     */
    public function __construct(array $hex)
    {
        $this->colores = array_map(Color::deHex(...), $hex === [] ? self::PALETAS['Salud'] : $hex);
    }

    public static function vigente(): self
    {
        /** @var list<string>|null $colores */
        $colores = config('farmadev.marca.colores');

        return new self($colores ?? []);
    }

    /**
     * Hoja de estilos para la cabecera de la página. Solo lleva colores
     * calculados aquí, nunca texto del usuario.
     */
    public function css(): string
    {
        $bloque = fn (array $variables): string => implode('', array_map(
            fn (string $nombre, string $valor) => "--{$nombre}:{$valor};",
            array_keys($variables),
            $variables,
        ));

        return ':root{'.$bloque($this->claro()).'}.dark{'.$bloque($this->oscuro()).'}';
    }

    /**
     * @return array<string, string>
     */
    public function claro(): array
    {
        $principal = $this->colores[0];
        $segundo = $this->segundo();
        $tarjeta = new Color(1, 0, 0);
        $texto = $principal->tinte(0.24, 0.025);

        return $this->hex([
            'background' => $principal->tinte(0.98, 0.006),
            'foreground' => $texto,
            'card' => $tarjeta,
            'card-foreground' => $texto,
            'popover' => $tarjeta,
            'popover-foreground' => $texto,
            'primary' => $principal,
            'primary-foreground' => $principal->texto(),
            'enlace' => $principal->legibleSobre($principal->tinte(0.98, 0.006), 4.5),
            'secondary' => $principal->tinte(0.945, 0.025),
            'secondary-foreground' => $principal->tinte(0.32, 0.06),
            'muted' => $principal->tinte(0.965, 0.01),
            'muted-foreground' => $principal->tinte(0.5, 0.02),
            'accent' => $segundo->tinte(0.945, 0.03),
            'accent-foreground' => $segundo->tinte(0.32, 0.07),
            'border' => $principal->tinte(0.905, 0.012),
            'input' => $principal->tinte(0.86, 0.016),
            'ring' => $principal->legibleSobre($tarjeta, 3),
            ...$this->menu(0.29, 0.06),
            ...$this->graficas($tarjeta),
        ]) + ['destructive' => '#d12d35', 'destructive-foreground' => '#d12d35'];
    }

    /**
     * @return array<string, string>
     */
    public function oscuro(): array
    {
        $principal = $this->colores[0];
        $segundo = $this->segundo();
        $tarjeta = $principal->tinte(0.235, 0.016);
        $texto = $principal->tinte(0.95, 0.008);
        $vivo = $principal->con(l: max($principal->l, 0.66));

        return $this->hex([
            'background' => $principal->tinte(0.185, 0.014),
            'foreground' => $texto,
            'card' => $tarjeta,
            'card-foreground' => $texto,
            'popover' => $principal->tinte(0.26, 0.018),
            'popover-foreground' => $texto,
            'primary' => $vivo,
            'primary-foreground' => $vivo->texto(),
            'enlace' => $vivo->legibleSobre($tarjeta, 4.5),
            'secondary' => $principal->tinte(0.31, 0.03),
            'secondary-foreground' => $texto,
            'muted' => $principal->tinte(0.28, 0.018),
            'muted-foreground' => $principal->tinte(0.73, 0.018),
            'accent' => $segundo->tinte(0.32, 0.045),
            'accent-foreground' => $segundo->tinte(0.94, 0.03),
            'border' => $principal->tinte(0.33, 0.018),
            'input' => $principal->tinte(0.4, 0.02),
            'ring' => $vivo,
            ...$this->menu(0.155, 0.03),
            ...$this->graficas($tarjeta),
        ]) + ['destructive' => '#b3262e', 'destructive-foreground' => '#ff8a87'];
    }

    /**
     * El menú usa el color más oscuro de la paleta o, si no hay uno
     * oscuro, el principal muy oscurecido.
     *
     * @return array<string, Color>
     */
    private function menu(float $luminosidad, float $saturacion): array
    {
        $masOscuro = array_reduce($this->colores, fn (Color $a, Color $b) => $b->l < $a->l ? $b : $a, $this->colores[0]);
        $base = $masOscuro->l <= 0.42 ? $masOscuro : $this->colores[0];
        $fondo = $base->tinte(max(0.15, min($base->l, $luminosidad)), max($saturacion, $masOscuro === $base ? min($base->c, 0.09) : 0));
        $activo = $this->colores[0]->legibleSobre($fondo, 2.6);

        return [
            'sidebar' => $fondo,
            'sidebar-foreground' => $fondo->tinte(0.93, 0.012),
            'sidebar-primary' => $activo,
            'sidebar-primary-foreground' => $activo->texto(),
            'sidebar-accent' => $fondo->con(l: $fondo->l + 0.07),
            'sidebar-accent-foreground' => $fondo->tinte(0.98, 0.006),
            'sidebar-border' => $fondo->con(l: $fondo->l + 0.09),
            'sidebar-ring' => $activo,
        ];
    }

    /**
     * Cinco colores para gráficas e indicadores: los de la marca y, si
     * faltan, tonos derivados del principal.
     *
     * @return array<string, Color>
     */
    private function graficas(Color $tarjeta): array
    {
        $claro = $tarjeta->l > 0.5;
        // Un gris o un color casi negro no se distingue en una gráfica.
        $vivos = array_values(array_filter($this->colores, fn (Color $c) => $c->c >= 0.05 && $c->l >= 0.38 && $c->l <= 0.93));
        $base = $vivos[0] ?? new Color(0.6, 0.12, $this->colores[0]->h);

        foreach ([150, 60, 210, 285, 30] as $giro) {
            $vivos[] = $base->girar($giro)->con(c: max($base->c, 0.1));
        }

        $graficas = [];

        foreach (array_slice($vivos, 0, 5) as $i => $color) {
            $ajustado = $color->con(l: $claro ? min($color->l, 0.76) : max(0.62, min($color->l, 0.8)));
            $graficas['chart-'.($i + 1)] = $ajustado;
            // Fondo suave y texto legible para fichas de ese color.
            $suave = $ajustado->tinte($claro ? 0.945 : 0.32, $claro ? 0.04 : 0.06);
            $graficas['chart-'.($i + 1).'-suave'] = $suave;
            $graficas['chart-'.($i + 1).'-texto'] = $ajustado->legibleSobre($suave, 4.5);
        }

        return $graficas;
    }

    private function segundo(): Color
    {
        foreach (array_slice($this->colores, 1) as $color) {
            if ($color->c >= 0.05 && $color->l > 0.42) {
                return $color;
            }
        }

        return $this->colores[0];
    }

    /**
     * @param  array<string, Color>  $colores
     * @return array<string, string>
     */
    private function hex(array $colores): array
    {
        return array_map(fn (Color $color) => $color->hex(), $colores);
    }
}
