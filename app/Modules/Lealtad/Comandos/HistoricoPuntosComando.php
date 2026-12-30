<?php

namespace App\Modules\Lealtad\Comandos;

use App\Modules\Lealtad\PedidoRevisado;
use App\Modules\Lealtad\Servicios\Acumulacion;
use App\Modules\Modulo;
use App\Modules\Pedidos\Pedido;
use Illuminate\Console\Command;

/**
 * Da puntos a pedidos anteriores a encender lealtad (o traídos de otro
 * sistema). No se programa: se corre a mano y se puede repetir.
 */
class HistoricoPuntosComando extends Command
{
    protected $signature = 'lealtad:historico
        {--desde= : Fecha inicial (AAAA-MM-DD)}
        {--hasta= : Fecha final (AAAA-MM-DD)}
        {--confiar-pagados : Acredita los pagados sin cobro verificado en lugar de dejarlos por revisar}
        {--simular : Solo dice cuántos pedidos faltan}';

    protected $description = 'Registra los puntos de pedidos anteriores que lealtad no ha tomado en cuenta';

    public function handle(Acumulacion $lealtad): int
    {
        $desde = $this->option('desde');
        $hasta = $this->option('hasta');

        if (! $this->esFecha($desde) || ($hasta !== null && ! $this->esFecha($hasta))) {
            $this->components->error('Indica --desde=AAAA-MM-DD (y --hasta igual, si lo usas).');

            return self::FAILURE;
        }

        if (! Modulo::Lealtad->activo()) {
            $this->components->error('El módulo de lealtad está apagado.');

            return self::FAILURE;
        }

        $pedidos = Pedido::query()
            ->where('created_at', '>=', $desde.' 00:00:00')
            ->when($hasta, fn ($q) => $q->where('created_at', '<=', $hasta.' 23:59:59'))
            ->whereNotIn('id', PedidoRevisado::query()->select('pedido_id'));

        $this->components->info('Pedidos por registrar: '.(clone $pedidos)->count().'.');

        if ($this->option('simular')) {
            return self::SUCCESS;
        }

        $resumen = ['pendiente' => 0, 'acreditado' => 0, 'cancelado' => 0, 'revision' => 0];

        $pedidos->with('estadoPago')->chunkById(200, function ($bloque) use ($lealtad, &$resumen) {
            foreach ($bloque as $pedido) {
                $resumen[$lealtad->registrarHistorico($pedido, (bool) $this->option('confiar-pagados'))]++;
            }
        });

        $this->components->info("Pendientes: {$resumen['pendiente']} · Acreditados: {$resumen['acreditado']} · Cancelados: {$resumen['cancelado']} · Por revisar: {$resumen['revision']}");

        return self::SUCCESS;
    }

    private function esFecha(?string $valor): bool
    {
        return $valor !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) === 1;
    }
}
