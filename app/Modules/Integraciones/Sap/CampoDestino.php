<?php

namespace App\Modules\Integraciones\Sap;

/**
 * Datos del producto que se pueden llenar con un campo del artículo de SAP.
 * SKU, dirección web e imágenes se manejan en el panel.
 */
enum CampoDestino: string
{
    case Nombre = 'nombre';
    case CodigoBarras = 'codigo_barras';
    case DescripcionCorta = 'descripcion_corta';
    case Descripcion = 'descripcion';
    case Presentacion = 'presentacion';
    case Departamento = 'departamento';
    case PiezasPorCaja = 'piezas_por_caja';
    case VentaMaximaDiaria = 'venta_maxima_diaria';
    case Costo = 'costo';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Nombre => 'Nombre',
            self::CodigoBarras => 'Código de barras',
            self::DescripcionCorta => 'Descripción corta',
            self::Descripcion => 'Descripción',
            self::Presentacion => 'Presentación',
            self::Departamento => 'Departamento',
            self::PiezasPorCaja => 'Piezas por caja',
            self::VentaMaximaDiaria => 'Venta máxima diaria',
            self::Costo => 'Costo',
        };
    }

    /**
     * Valor listo para guardar, o null si SAP no trae uno que sirva.
     */
    public function convertir(mixed $valor): string|int|float|null
    {
        $texto = is_scalar($valor) ? trim((string) $valor) : '';

        if ($texto === '') {
            return null;
        }

        $largo = match ($this) {
            self::CodigoBarras => 60,
            self::Departamento => 100,
            self::DescripcionCorta => 500,
            self::Descripcion => 5000,
            default => 250,
        };

        return match ($this) {
            self::PiezasPorCaja, self::VentaMaximaDiaria => is_numeric($texto) && $texto >= 0 && $texto < 1_000_000_000 ? (int) $texto : null,
            self::Costo => is_numeric($texto) && $texto >= 0 && $texto < 1_000_000_000 ? round((float) $texto, 2) : null,
            default => mb_substr($texto, 0, $largo),
        };
    }
}
