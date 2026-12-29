<?php

namespace App\Modules\Pedidos;

use Illuminate\Database\Eloquent\Model;

/**
 * Carga los catálogos de estados de pago y envío (regla 10). Es idempotente:
 * actualiza por clave y no borra estados que el administrador haya agregado.
 * Los alias son los textos que los fronts actuales mandan y que la API
 * legado traduce a cada estado.
 */
final class SincronizarEstados
{
    /**
     * @var array<string, array{0: string, 1: list<string>, 2: bool}>
     */
    public const PAGO = [
        'pendiente' => ['Pendiente', ['Pendiente', 'Por pagar'], false],
        'pendiente_3ds' => ['Pendiente 3DS', ['Pendiente 3DS'], false],
        'pagado' => ['Pagado', ['Pagado'], true],
        'rechazado' => ['Rechazado', ['Rechazado'], true],
        'cancelado' => ['Cancelado', ['Cancelado', 'Cancelado por el cliente'], true],
        'reembolsado' => ['Reembolsado', ['Reembolsado'], true],
    ];

    /**
     * @var array<string, array{0: string, 1: list<string>, 2: bool}>
     */
    public const ENVIO = [
        'pendiente' => ['Pendiente', ['Pendiente'], false],
        'en_preparacion' => ['En preparación', ['En preparación', 'En proceso'], false],
        'listo_para_recoger' => ['Listo para recoger', ['Listo para recoger'], false],
        'enviado' => ['Enviado', ['Enviado', 'En camino'], false],
        'entregado' => ['Entregado', ['Entregado'], true],
        'cancelado' => ['Cancelado', ['Cancelado'], true],
    ];

    public function __invoke(): void
    {
        $this->sembrar(EstadoPago::class, self::PAGO);
        $this->sembrar(EstadoEnvio::class, self::ENVIO);
    }

    /**
     * @param  class-string<Model>  $modelo
     * @param  array<string, array{0: string, 1: list<string>, 2: bool}>  $estados
     */
    private function sembrar(string $modelo, array $estados): void
    {
        $orden = 0;

        foreach ($estados as $clave => [$nombre, $alias, $final]) {
            $modelo::query()->updateOrCreate(
                ['clave' => $clave],
                ['nombre' => $nombre, 'alias' => $alias, 'final' => $final, 'orden' => $orden++],
            );
        }
    }
}
