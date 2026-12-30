<?php

namespace App\Modules\Lealtad\Servicios;

use App\Modules\Lealtad\AlcanceRegla;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\EstadoMovimiento;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\PedidoRevisado;
use App\Modules\Lealtad\Regla;
use App\Modules\Lealtad\TipoBolsa;
use App\Modules\Lealtad\TipoMovimiento;
use App\Modules\Modulo;
use App\Modules\Pagos\EstadoTransaccion;
use App\Modules\Pagos\Pago;
use App\Modules\Pedidos\EstadoPago;
use App\Modules\Pedidos\Pedido;
use App\Modules\Pedidos\PedidoLinea;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Puntos por compra (regla 14, como en Luin): cada línea va a la bolsa de su
 * laboratorio si una regla vigente la cubre, si no a la General. Por bolsa
 * gana la regla vigente de mayor prioridad que alcance el mínimo, y los
 * puntos son el importe con IVA entre pesos por punto, por el multiplicador.
 * Nacen pendientes con el pedido y se acreditan cuando el pedido se paga.
 */
final class Acumulacion
{
    /**
     * @param  list<array{producto_id: int, laboratorio_id: ?int, categorias: list<int>, importe: float}>  $lineas  importe con IVA
     * @return array<int, array{bolsa: Bolsa, regla: Regla, base: float, puntos: int}> por bolsa
     */
    public function calcular(array $lineas, string $fecha, ?int $sucursalId): array
    {
        if ($lineas === [] || ! Modulo::Lealtad->activo()) {
            return [];
        }

        $bolsas = Bolsa::query()->where('activa', true)->get();
        $general = $bolsas->first(fn (Bolsa $b) => $b->tipo === TipoBolsa::General);
        $porLaboratorio = $bolsas->filter(fn (Bolsa $b) => $b->tipo === TipoBolsa::Laboratorio)->keyBy('laboratorio_id');
        $reglas = $this->reglasVigentes(array_map('intval', $bolsas->modelKeys()), $fecha, $sucursalId);

        $grupos = [];

        foreach ($lineas as $linea) {
            $destino = null;
            $bolsaLab = $linea['laboratorio_id'] === null ? null : $porLaboratorio->get($linea['laboratorio_id']);

            if ($bolsaLab instanceof Bolsa && ($reglas[$bolsaLab->id] ?? collect())->contains(fn (Regla $r) => $this->cubre($r, $linea))) {
                $destino = $bolsaLab;
            }

            $destino ??= $general;

            if ($destino instanceof Bolsa) {
                $grupos[$destino->id]['bolsa'] = $destino;
                $grupos[$destino->id]['lineas'][] = $linea;
            }
        }

        $resultado = [];

        foreach ($grupos as $bolsaId => $grupo) {
            foreach ($reglas[$bolsaId] ?? [] as $regla) {
                $base = round(array_sum(array_map(
                    fn (array $l) => $this->cubre($regla, $l) ? $l['importe'] : 0.0,
                    $grupo['lineas'],
                )), 2);

                if ($base <= 0 || $base < (float) $regla->monto_minimo) {
                    continue;
                }

                $puntos = (int) floor($base / (float) $regla->pesos_por_punto * (float) $regla->multiplicador + 1e-9);

                if ($regla->maximo_por_pedido !== null) {
                    $puntos = min($puntos, $regla->maximo_por_pedido);
                }

                if ($puntos > 0) {
                    $resultado[$bolsaId] = ['bolsa' => $grupo['bolsa'], 'regla' => $regla, 'base' => $base, 'puntos' => $puntos];
                }

                break;
            }
        }

        return $resultado;
    }

    /**
     * Crea las acumulaciones pendientes de un pedido. Si ya existen, no hace nada.
     */
    public function registrarPedido(Pedido $pedido): void
    {
        if (! Modulo::Lealtad->activo()) {
            return;
        }

        DB::transaction(function () use ($pedido) {
            $existentes = Movimiento::query()
                ->where('pedido_id', $pedido->id)
                ->where('tipo', TipoMovimiento::Acumulacion)
                ->lockForUpdate()
                ->get();

            // Un pedido cuyo pago se rechazó y luego se pagó recupera sus puntos.
            if ($existentes->isNotEmpty()) {
                $existentes
                    ->filter(fn (Movimiento $m) => $m->estado === EstadoMovimiento::Cancelado)
                    ->each(fn (Movimiento $m) => $m->forceFill(['estado' => EstadoMovimiento::Pendiente, 'restantes' => 0])->save());

                return;
            }

            // Ya se revisó y no dio puntos: no se recalcula con las reglas de hoy.
            if (! PedidoRevisado::query()->firstOrCreate(['pedido_id' => $pedido->id], ['registrado_en' => now()])->wasRecentlyCreated) {
                return;
            }

            $fecha = ($pedido->created_at ?? now())->toDateString();

            foreach ($this->calcular($this->lineas($pedido), $fecha, $pedido->sucursal_id) as $bolsaId => $a) {
                Movimiento::query()->create([
                    'user_id' => $pedido->user_id,
                    'bolsa_id' => $bolsaId,
                    'tipo' => TipoMovimiento::Acumulacion,
                    'estado' => EstadoMovimiento::Pendiente,
                    'puntos' => $a['puntos'],
                    'restantes' => 0,
                    'importe_base' => $a['base'],
                    'pedido_id' => $pedido->id,
                    'regla_id' => $a['regla']->id,
                    'campana_id' => $a['regla']->campana_id,
                ]);
            }
        });
    }

    /**
     * Pendiente → acreditado: desde aquí cuentan y empiezan a vencer.
     */
    public function acreditarPedido(Pedido $pedido): int
    {
        return DB::transaction(function () use ($pedido) {
            $pendientes = Movimiento::query()
                ->with('regla')
                ->where('pedido_id', $pedido->id)
                ->where('tipo', TipoMovimiento::Acumulacion)
                ->where('estado', EstadoMovimiento::Pendiente)
                ->lockForUpdate()
                ->get();

            foreach ($pendientes as $movimiento) {
                $dias = $movimiento->regla->dias_vigencia_puntos ?? 365;
                $movimiento->update([
                    'estado' => EstadoMovimiento::Acreditado,
                    'restantes' => $movimiento->puntos,
                    'vence_el' => now()->addDays($dias)->toDateString(),
                ]);
            }

            PedidoRevisado::query()->where('pedido_id', $pedido->id)->update(['requiere_revision' => false]);

            return $pendientes->count();
        });
    }

    /**
     * Pedido anterior a lealtad: lo registra y aplica su estado de pago de
     * hoy. Uno pagado sin un cobro aprobado queda por revisar, salvo que se
     * pida confiar en él.
     *
     * @return 'pendiente'|'acreditado'|'cancelado'|'revision'
     */
    public function registrarHistorico(Pedido $pedido, bool $confiar = false): string
    {
        $this->registrarPedido($pedido);
        $estado = $pedido->estadoPago->clave ?? EstadoPago::PENDIENTE;

        if (in_array($estado, ['rechazado', 'cancelado', 'reembolsado'], true)) {
            $this->cancelarPedido($pedido);

            return 'cancelado';
        }

        if ($estado !== EstadoPago::PAGADO) {
            return 'pendiente';
        }

        if ($confiar || Pago::query()->where('pedido_id', $pedido->id)->where('estado', EstadoTransaccion::Aprobado)->exists()) {
            $this->acreditarPedido($pedido);

            return 'acreditado';
        }

        PedidoRevisado::query()->where('pedido_id', $pedido->id)->update(['requiere_revision' => true]);

        return 'revision';
    }

    /**
     * Pedido rechazado, cancelado o reembolsado: cancela lo pendiente y
     * revierte lo ya acreditado.
     */
    public function cancelarPedido(Pedido $pedido, TipoMovimiento $tipo = TipoMovimiento::ReversoCancelacion): int
    {
        return DB::transaction(function () use ($pedido, $tipo) {
            $cuenta = 0;
            $movimientos = Movimiento::query()
                ->where('pedido_id', $pedido->id)
                ->where('tipo', TipoMovimiento::Acumulacion)
                ->lockForUpdate()
                ->get();

            foreach ($movimientos as $m) {
                if ($m->estado === EstadoMovimiento::Pendiente) {
                    $m->update(['estado' => EstadoMovimiento::Cancelado]);
                    $cuenta++;
                } elseif ($m->estado === EstadoMovimiento::Acreditado
                    && ! Movimiento::query()->where('movimiento_origen_id', $m->id)->where('tipo', $tipo)->exists()) {
                    Movimiento::query()->create([
                        'user_id' => $m->user_id,
                        'bolsa_id' => $m->bolsa_id,
                        'tipo' => $tipo,
                        'estado' => EstadoMovimiento::Aplicado,
                        'puntos' => -$m->puntos,
                        'pedido_id' => $pedido->id,
                        'movimiento_origen_id' => $m->id,
                        'notas' => 'Pedido '.$pedido->folio,
                    ]);
                    $m->update(['restantes' => 0]);
                    $cuenta++;
                }
            }

            PedidoRevisado::query()->where('pedido_id', $pedido->id)->update(['requiere_revision' => false]);

            return $cuenta;
        });
    }

    /**
     * Líneas de un pedido con su importe con IVA guardado.
     *
     * @return list<array{producto_id: int, laboratorio_id: ?int, categorias: list<int>, importe: float}>
     */
    public function lineas(Pedido $pedido): array
    {
        $lineas = PedidoLinea::query()
            ->where('pedido_id', $pedido->id)
            ->whereNotNull('producto_id')
            ->with(['producto' => fn ($q) => $q->withTrashed()->with('categorias:id')])
            ->get();

        return array_values($lineas->map(fn (PedidoLinea $linea) => [
            'producto_id' => (int) $linea->producto_id,
            'laboratorio_id' => $linea->producto?->laboratorio_id,
            'categorias' => array_values(array_map('intval', $linea->producto?->categorias->modelKeys() ?? [])),
            'importe' => (float) $linea->total,
        ])->all());
    }

    /**
     * @param  array<int, int>  $bolsas
     * @return array<int, Collection<int, Regla>> por bolsa, de mayor a menor prioridad
     */
    private function reglasVigentes(array $bolsas, string $fecha, ?int $sucursalId): array
    {
        return Regla::query()
            ->with(['campana', 'productos:id', 'categorias:id', 'sucursales:id'])
            ->whereIn('bolsa_id', $bolsas)
            ->where('activa', true)
            ->whereDate('inicia_el', '<=', $fecha)
            ->whereDate('termina_el', '>=', $fecha)
            ->orderByDesc('prioridad')
            ->orderByDesc('id')
            ->get()
            ->filter(fn (Regla $r) => $r->campana === null
                || ($r->campana->activa && $r->campana->inicia_el->toDateString() <= $fecha && $r->campana->termina_el->toDateString() >= $fecha))
            ->filter(fn (Regla $r) => $r->sucursales->isEmpty() || ($sucursalId !== null && $r->sucursales->contains('id', $sucursalId)))
            ->groupBy('bolsa_id')
            ->all();
    }

    /**
     * @param  array{producto_id: int, laboratorio_id: ?int, categorias: list<int>, importe: float}  $linea
     */
    private function cubre(Regla $regla, array $linea): bool
    {
        return match ($regla->alcance) {
            AlcanceRegla::Productos => $regla->productos->contains('id', $linea['producto_id']),
            AlcanceRegla::Categorias => $regla->categorias->pluck('id')->intersect($linea['categorias'])->isNotEmpty(),
            AlcanceRegla::Todo => true,
        };
    }
}
