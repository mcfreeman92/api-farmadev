<?php

namespace App\Modules\Lealtad\Servicios;

use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Campana;
use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\EstadoCanje;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\TipoBolsa;
use Illuminate\Support\Facades\DB;

/**
 * Cifras por bolsa a partir del libro de movimientos.
 */
final class ResumenDeLealtad
{
    /**
     * @return list<array{id: int, bolsa: string, activa: bool, ventas: float, otorgados: int, canjeados: int, pendientes: int, vencidos: int, porcentaje_canje: int, canjes_abiertos: int, campanas: int}>
     */
    public function porBolsa(): array
    {
        $sumas = Movimiento::query()->toBase()
            ->select('bolsa_id')
            ->selectRaw("SUM(CASE WHEN (tipo = 'acumulacion' AND estado IN ('acreditado', 'aplicado')) OR (tipo = 'ajuste' AND puntos > 0) THEN puntos ELSE 0 END) as otorgados")
            ->selectRaw("SUM(CASE WHEN tipo = 'acumulacion' AND estado = 'pendiente' THEN puntos ELSE 0 END) as pendientes")
            ->selectRaw("SUM(CASE WHEN tipo = 'canje' THEN -puntos ELSE 0 END) as canjeados")
            ->selectRaw("SUM(CASE WHEN tipo = 'vencimiento' THEN -puntos ELSE 0 END) as vencidos")
            ->selectRaw("SUM(CASE WHEN tipo = 'acumulacion' AND estado <> 'cancelado' THEN COALESCE(importe_base, 0) ELSE 0 END) as ventas")
            ->groupBy('bolsa_id')
            ->get()
            ->keyBy('bolsa_id');
        $abiertos = Canje::query()
            ->whereIn('estado', array_filter(EstadoCanje::cases(), fn (EstadoCanje $e) => $e->abierto()))
            ->groupBy('bolsa_id')->select('bolsa_id', DB::raw('COUNT(*) as cuantos'))->pluck('cuantos', 'bolsa_id');
        $hoy = now()->toDateString();
        $campanas = Campana::query()
            ->where('activa', true)->whereDate('inicia_el', '<=', $hoy)->whereDate('termina_el', '>=', $hoy)
            ->groupBy('bolsa_id')->select('bolsa_id', DB::raw('COUNT(*) as cuantas'))->pluck('cuantas', 'bolsa_id');

        return array_values(Bolsa::query()->get()
            ->sortBy(fn (Bolsa $b) => ($b->tipo === TipoBolsa::General ? '0' : '1').$b->nombre)
            ->map(function (Bolsa $b) use ($sumas, $abiertos, $campanas) {
                $s = $sumas->get($b->id);
                $otorgados = (int) ($s->otorgados ?? 0);
                $canjeados = (int) ($s->canjeados ?? 0);

                return [
                    'id' => $b->id,
                    'bolsa' => $b->nombre,
                    'activa' => $b->activa,
                    'ventas' => round((float) ($s->ventas ?? 0), 2),
                    'otorgados' => $otorgados,
                    'canjeados' => $canjeados,
                    'pendientes' => (int) ($s->pendientes ?? 0),
                    'vencidos' => (int) ($s->vencidos ?? 0),
                    'porcentaje_canje' => $otorgados > 0 ? (int) round($canjeados / $otorgados * 100) : 0,
                    'canjes_abiertos' => (int) ($abiertos[$b->id] ?? 0),
                    'campanas' => (int) ($campanas[$b->id] ?? 0),
                ];
            })
            ->all());
    }
}
