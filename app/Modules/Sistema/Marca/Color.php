<?php

namespace App\Modules\Sistema\Marca;

/**
 * Un color en OKLCH, donde la luminosidad se ve pareja entre tonos. Sirve
 * para derivar tintes y revisar contraste a partir de los colores que elige
 * el cliente.
 */
final readonly class Color
{
    public function __construct(public float $l, public float $c, public float $h) {}

    public static function deHex(string $hex): self
    {
        [$r, $g, $b] = array_map(
            fn (string $par) => self::aLineal(hexdec($par) / 255),
            str_split(ltrim($hex, '#'), 2),
        );

        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);

        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $b = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return new self(
            0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s,
            hypot($a, $b),
            fmod(rad2deg(atan2($b, $a)) + 360, 360),
        );
    }

    /**
     * Si el color no existe en pantalla, baja la saturación hasta que quepa.
     */
    public function hex(): string
    {
        $c = $this->c;

        while ($c > 0 && ! $this->cabe($this->rgb($c))) {
            $c -= 0.002;
        }

        return '#'.implode('', array_map(
            fn (float $canal) => str_pad(dechex((int) round(self::aGamma(min(1, max(0, $canal))) * 255)), 2, '0', STR_PAD_LEFT),
            $this->rgb(max(0, $c)),
        ));
    }

    public function con(?float $l = null, ?float $c = null): self
    {
        return new self($l ?? $this->l, $c ?? $this->c, $this->h);
    }

    /**
     * Mismo tono, con la saturación limitada.
     */
    public function tinte(float $l, float $cMaxima): self
    {
        return new self($l, min($this->c, $cMaxima), $this->h);
    }

    public function girar(float $grados): self
    {
        return new self($this->l, $this->c, fmod($this->h + $grados + 360, 360));
    }

    /**
     * Relación de contraste de WCAG (1 a 21).
     */
    public function contraste(self $otro): float
    {
        $a = $this->luminancia();
        $b = $otro->luminancia();

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /**
     * El mismo color, más claro o más oscuro solo lo necesario para que se
     * lea sobre un fondo.
     */
    public function legibleSobre(self $fondo, float $minimo): self
    {
        $color = $this;
        $paso = $fondo->luminancia() > 0.18 ? -0.01 : 0.01;

        while ($color->contraste($fondo) < $minimo && ($paso < 0 ? $color->l > 0.05 : $color->l < 0.98)) {
            $color = $color->con(l: $color->l + $paso);
        }

        return $color;
    }

    /**
     * Texto que va encima de este color.
     */
    public function texto(): self
    {
        $claro = new self(0.99, 0, 0);
        $oscuro = $this->tinte(0.2, 0.03);

        // Blanco mientras se lea bien: es lo esperado en botones de color.
        return $this->contraste($claro) >= 4.5 || $this->contraste($claro) >= $this->contraste($oscuro) ? $claro : $oscuro;
    }

    private function luminancia(): float
    {
        [$r, $g, $b] = self::deHexLineal($this->hex());

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /**
     * @return list<float>
     */
    private static function deHexLineal(string $hex): array
    {
        return array_map(fn (string $par) => self::aLineal(hexdec($par) / 255), str_split(ltrim($hex, '#'), 2));
    }

    /**
     * @return list<float> canales lineales; fuera de 0 a 1 si el color no existe en pantalla
     */
    private function rgb(float $c): array
    {
        $a = $c * cos(deg2rad($this->h));
        $b = $c * sin(deg2rad($this->h));

        $l = ($this->l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
        $m = ($this->l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
        $s = ($this->l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    /**
     * @param  list<float>  $rgb
     */
    private function cabe(array $rgb): bool
    {
        foreach ($rgb as $canal) {
            if ($canal < -0.0005 || $canal > 1.0005) {
                return false;
            }
        }

        return true;
    }

    private static function aLineal(float $canal): float
    {
        return $canal <= 0.04045 ? $canal / 12.92 : (($canal + 0.055) / 1.055) ** 2.4;
    }

    private static function aGamma(float $canal): float
    {
        return $canal <= 0.0031308 ? $canal * 12.92 : 1.055 * $canal ** (1 / 2.4) - 0.055;
    }
}
