<?php

namespace App\Modules\Pedidos\Reglas;

enum TipoRegla: string
{
    case MaximoPiezas = 'max_piezas';
    case MaximoCompras = 'max_compras';
    case MinimoMonto = 'min_monto';
    case MinimoPiezas = 'min_piezas';

    public function etiqueta(): string
    {
        return match ($this) {
            self::MaximoPiezas => 'Máximo de piezas',
            self::MaximoCompras => 'Máximo de compras',
            self::MinimoMonto => 'Compra mínima en pesos',
            self::MinimoPiezas => 'Mínimo de piezas',
        };
    }

    public function ayuda(): string
    {
        return match ($this) {
            self::MaximoPiezas => 'Cuántas piezas puede llevar cada cliente en el periodo.',
            self::MaximoCompras => 'Cuántos pedidos con esos productos puede hacer cada cliente en el periodo.',
            self::MinimoMonto => 'Total con IVA que debe alcanzar cada pedido.',
            self::MinimoPiezas => 'Piezas que debe llevar el pedido si incluye esos productos.',
        };
    }

    /**
     * @return list<Periodo>
     */
    public function periodos(): array
    {
        return match ($this) {
            self::MaximoPiezas => Periodo::cases(),
            self::MaximoCompras => [Periodo::Dia, Periodo::Semana, Periodo::Mes, Periodo::Anio],
            self::MinimoMonto, self::MinimoPiezas => [Periodo::Pedido],
        };
    }

    public function admiteProductos(): bool
    {
        return $this !== self::MinimoMonto;
    }
}
