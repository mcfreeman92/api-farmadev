<?php

namespace App\Modules\Precios;

enum TipoPromocion: string
{
    /** Porcentaje de descuento. */
    case Normal = 'normal';

    /** Descuento a los grupos completos de N piezas; el resto a precio normal. */
    case Volumen = 'volumen';

    /** De cada X piezas se pagan Y. */
    case AxB = 'axb';
}
