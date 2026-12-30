<?php

namespace App\Modules\Lealtad\Servicios;

use App\Models\User;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\CanjeHistorial;
use App\Modules\Lealtad\EstadoCanje;
use App\Modules\Lealtad\EstadoMovimiento;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\Premio;
use App\Modules\Lealtad\PremioExistencia;
use App\Modules\Lealtad\TipoMovimiento;
use Illuminate\Support\Facades\DB;

/**
 * Saldos, canjes, ajustes y vencimientos de puntos. Los puntos se gastan
 * primero los que vencen antes (regla 14).
 */
final class Monedero
{
    /** Siguientes estados posibles de un canje. */
    public const FLUJO = [
        'solicitado' => ['aprobado', 'rechazado', 'cancelado'],
        'aprobado' => ['en_preparacion', 'cancelado'],
        'en_preparacion' => ['entregado', 'cancelado'],
        'entregado' => [],
        'cancelado' => [],
        'rechazado' => [],
    ];

    public function __construct(private readonly AvisosDeCanje $avisos) {}

    /**
     * @return array<int, array{available: int, pending: int, expiring: int, expiring_date: ?string, used: int}> por bolsa
     */
    public function saldos(int $usuario): array
    {
        $pronto = now()->addDays(30)->toDateString();
        $saldos = [];

        foreach (Movimiento::query()->where('user_id', $usuario)->get()->groupBy('bolsa_id') as $bolsa => $movimientos) {
            $efectivos = $movimientos->filter(fn (Movimiento $m) => in_array($m->estado, [EstadoMovimiento::Acreditado, EstadoMovimiento::Aplicado], true));
            $pendientes = $movimientos->filter(fn (Movimiento $m) => $m->tipo === TipoMovimiento::Acumulacion && $m->estado === EstadoMovimiento::Pendiente);
            $gastados = $movimientos->filter(fn (Movimiento $m) => in_array($m->tipo, [TipoMovimiento::Canje, TipoMovimiento::Reserva], true))->sum('puntos');
            $liberados = $movimientos->filter(fn (Movimiento $m) => $m->tipo === TipoMovimiento::Liberacion)->sum('puntos');
            $porVencer = $movimientos->filter(fn (Movimiento $m) => $m->estado === EstadoMovimiento::Acreditado
                && $m->restantes > 0 && $m->vence_el !== null && $m->vence_el->toDateString() <= $pronto);

            $saldos[(int) $bolsa] = [
                'available' => (int) $efectivos->sum('puntos'),
                'pending' => (int) $pendientes->sum('puntos'),
                'expiring' => (int) $porVencer->sum('restantes'),
                'expiring_date' => $porVencer->min(fn (Movimiento $m) => $m->vence_el?->toDateString()),
                'used' => max(0, (int) (-$gastados - $liberados)),
            ];
        }

        return $saldos;
    }

    public function disponible(int $usuario, int $bolsa): int
    {
        return (int) Movimiento::query()
            ->where('user_id', $usuario)
            ->where('bolsa_id', $bolsa)
            ->whereIn('estado', [EstadoMovimiento::Acreditado, EstadoMovimiento::Aplicado])
            ->sum('puntos');
    }

    /**
     * Puntos disponibles de varios clientes, sumando todas sus bolsas. Es un
     * dato informativo: cada premio se paga solo con los de su bolsa.
     *
     * @param  array<int, int>  $usuarios
     * @return array<int, int> por usuario
     */
    public function disponiblesDe(array $usuarios): array
    {
        return Movimiento::query()
            ->whereIn('user_id', $usuarios)
            ->whereIn('estado', [EstadoMovimiento::Acreditado, EstadoMovimiento::Aplicado])
            ->groupBy('user_id')
            ->select('user_id', DB::raw('SUM(puntos) as total'))
            ->pluck('total', 'user_id')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * Pide un canje: aparta los puntos y una pieza de la sucursal del cliente.
     *
     * @throws ErrorDeLealtad
     */
    public function canjear(User $cliente, Premio $premio): Canje
    {
        if (! $cliente->puedeComprar()) {
            throw new ErrorDeLealtad('Tu cuenta es de consulta y no puede canjear premios.');
        }

        $canje = DB::transaction(function () use ($cliente, $premio) {
            $premio = Premio::query()->with('bolsa')->lockForUpdate()->findOrFail($premio->id);
            $bolsa = $premio->bolsa;
            $hoy = now()->toDateString();

            if (! $premio->activo || ! $bolsa instanceof Bolsa || ! $bolsa->activa) {
                throw new ErrorDeLealtad('Esta recompensa no está disponible.');
            }

            if ($premio->vigente_hasta !== null && $premio->vigente_hasta->toDateString() < $hoy) {
                throw new ErrorDeLealtad('Recompensa vencida.');
            }

            if ($cliente->sucursal_id === null) {
                throw new ErrorDeLealtad('Tu cuenta no tiene una sucursal asignada para canjear premios.');
            }

            $existencia = PremioExistencia::query()
                ->where('premio_id', $premio->id)
                ->where('sucursal_id', $cliente->sucursal_id)
                ->lockForUpdate()
                ->first();

            if (! $existencia instanceof PremioExistencia) {
                throw new ErrorDeLealtad('Este premio no está disponible en tu sucursal.');
            }

            if ($existencia->existencia - $existencia->apartados <= 0) {
                throw new ErrorDeLealtad('Sin existencias en tu sucursal.');
            }

            if ($premio->limite_por_cliente !== null) {
                $tomados = Canje::query()
                    ->where('user_id', $cliente->id)
                    ->where('premio_id', $premio->id)
                    ->whereNotIn('estado', [EstadoCanje::Cancelado, EstadoCanje::Rechazado])
                    ->count();

                if ($tomados >= $premio->limite_por_cliente) {
                    throw new ErrorDeLealtad('Alcanzaste el límite de canjes de esta recompensa.');
                }
            }

            Movimiento::query()->where('user_id', $cliente->id)->where('bolsa_id', $bolsa->id)->lockForUpdate()->get(['id']);
            $disponible = $this->disponible($cliente->id, $bolsa->id);

            if ($disponible < $premio->puntos) {
                throw new ErrorDeLealtad('Te faltan '.number_format($premio->puntos - $disponible).' pts de '.$bolsa->nombre.'.');
            }

            $canje = Canje::query()->create([
                'folio' => 'CJ-'.strtoupper(bin2hex(random_bytes(4))),
                'user_id' => $cliente->id,
                'sucursal_id' => $cliente->sucursal_id,
                'bolsa_id' => $bolsa->id,
                'premio_id' => $premio->id,
                'puntos' => $premio->puntos,
                'estado' => EstadoCanje::Solicitado,
            ]);
            $canje->update(['folio' => 'CJ-'.str_pad((string) $canje->id, 4, '0', STR_PAD_LEFT)]);

            Movimiento::query()->create([
                'user_id' => $cliente->id,
                'bolsa_id' => $bolsa->id,
                'tipo' => TipoMovimiento::Reserva,
                'estado' => EstadoMovimiento::Aplicado,
                'puntos' => -$premio->puntos,
                'canje_id' => $canje->id,
                'asignaciones' => $this->consumir($cliente->id, $bolsa->id, $premio->puntos),
                'notas' => $premio->nombre,
            ]);

            $existencia->increment('apartados');
            CanjeHistorial::query()->create(['canje_id' => $canje->id, 'estado_nuevo' => EstadoCanje::Solicitado->value, 'user_id' => $cliente->id]);

            return $canje->fresh(['premio', 'bolsa']) ?? $canje;
        });

        $this->avisos->pedido($canje);

        return $canje;
    }

    /**
     * @throws ErrorDeLealtad
     */
    public function cambiarEstado(Canje $canje, EstadoCanje $nuevo, ?User $quien = null, ?string $notas = null): Canje
    {
        $canje = DB::transaction(function () use ($canje, $nuevo, $quien, $notas) {
            $canje = Canje::query()->lockForUpdate()->findOrFail($canje->id);
            $anterior = $canje->estado;

            if (! in_array($nuevo->value, self::FLUJO[$anterior->value], true)) {
                throw new ErrorDeLealtad("No se puede pasar de {$anterior->nombre()} a {$nuevo->nombre()}.");
            }

            $existencia = PremioExistencia::query()
                ->where('premio_id', $canje->premio_id)
                ->where('sucursal_id', $canje->sucursal_id)
                ->lockForUpdate()
                ->first();
            $reserva = Movimiento::query()->where('canje_id', $canje->id)->where('tipo', TipoMovimiento::Reserva)->lockForUpdate()->first();

            if ($nuevo === EstadoCanje::Entregado) {
                $reserva?->update(['tipo' => TipoMovimiento::Canje]);
                $existencia?->update([
                    'existencia' => max(0, $existencia->existencia - 1),
                    'apartados' => max(0, $existencia->apartados - 1),
                ]);
            } elseif (in_array($nuevo, [EstadoCanje::Cancelado, EstadoCanje::Rechazado], true)) {
                if ($reserva instanceof Movimiento) {
                    $this->restaurar($reserva->asignaciones);
                    Movimiento::query()->create([
                        'user_id' => $canje->user_id,
                        'bolsa_id' => $canje->bolsa_id,
                        'tipo' => TipoMovimiento::Liberacion,
                        'estado' => EstadoMovimiento::Aplicado,
                        'puntos' => $canje->puntos,
                        'canje_id' => $canje->id,
                        'movimiento_origen_id' => $reserva->id,
                        'notas' => "Canje {$canje->folio} {$nuevo->nombre()}",
                    ]);
                }

                $existencia?->update(['apartados' => max(0, $existencia->apartados - 1)]);
            }

            $canje->update(['estado' => $nuevo, 'notas' => $notas ?? $canje->notas]);
            CanjeHistorial::query()->create([
                'canje_id' => $canje->id,
                'estado_anterior' => $anterior->value,
                'estado_nuevo' => $nuevo->value,
                'user_id' => $quien?->id,
                'notas' => $notas,
            ]);

            return $canje->fresh(['premio', 'bolsa']) ?? $canje;
        });

        $this->avisos->cambio($canje, $quien, $notas);

        return $canje;
    }

    /**
     * Suma o quita puntos a mano. Quitar más de los que hay deja el saldo en
     * negativo (como en Luin): sirve para corregir puntos ya gastados.
     *
     * @throws ErrorDeLealtad
     */
    public function ajustar(User $cliente, Bolsa $bolsa, int $puntos, string $motivo, ?User $quien = null, ?int $diasVigencia = null): Movimiento
    {
        if ($puntos === 0) {
            throw new ErrorDeLealtad('El ajuste no puede ser de 0 puntos.');
        }

        return DB::transaction(function () use ($cliente, $bolsa, $puntos, $motivo, $quien, $diasVigencia) {
            $datos = [
                'user_id' => $cliente->id,
                'bolsa_id' => $bolsa->id,
                'tipo' => TipoMovimiento::Ajuste,
                'puntos' => $puntos,
                'notas' => $motivo,
                'creado_por' => $quien?->id,
            ];

            if ($puntos > 0) {
                $datos += [
                    'estado' => EstadoMovimiento::Acreditado,
                    'restantes' => $puntos,
                    'vence_el' => $diasVigencia === null ? null : now()->addDays($diasVigencia)->toDateString(),
                ];
            } else {
                $datos += ['estado' => EstadoMovimiento::Aplicado, 'asignaciones' => $this->consumir($cliente->id, $bolsa->id, -$puntos)];
            }

            return Movimiento::query()->create($datos);
        });
    }

    /**
     * Vence los puntos con fecha pasada. Devuelve cuántos movimientos venció.
     */
    public function vencer(?string $hoy = null): int
    {
        $hoy ??= now()->toDateString();
        $cuenta = 0;

        Movimiento::query()
            ->where('estado', EstadoMovimiento::Acreditado)
            ->where('restantes', '>', 0)
            ->whereNotNull('vence_el')
            ->whereDate('vence_el', '<', $hoy)
            ->orderBy('id')
            ->chunkById(200, function ($movimientos) use (&$cuenta) {
                foreach ($movimientos as $m) {
                    DB::transaction(function () use ($m, &$cuenta) {
                        $actual = Movimiento::query()->lockForUpdate()->find($m->id);

                        if (! $actual instanceof Movimiento || $actual->restantes <= 0) {
                            return;
                        }

                        Movimiento::query()->create([
                            'user_id' => $actual->user_id,
                            'bolsa_id' => $actual->bolsa_id,
                            'tipo' => TipoMovimiento::Vencimiento,
                            'estado' => EstadoMovimiento::Aplicado,
                            'puntos' => -$actual->restantes,
                            'movimiento_origen_id' => $actual->id,
                            'notas' => 'Vencieron el '.$actual->vence_el?->toDateString(),
                        ]);
                        $actual->update(['restantes' => 0]);
                        $cuenta++;
                    });
                }
            });

        return $cuenta;
    }

    /**
     * Gasta primero lo que vence antes.
     *
     * @return list<array{0: int, 1: int}> [movimiento, puntos]
     */
    private function consumir(int $usuario, int $bolsa, int $puntos): array
    {
        $asignaciones = [];
        $faltan = $puntos;
        $fuentes = Movimiento::query()
            ->where('user_id', $usuario)
            ->where('bolsa_id', $bolsa)
            ->where('estado', EstadoMovimiento::Acreditado)
            ->where('restantes', '>', 0)
            ->orderByRaw('vence_el IS NULL')
            ->orderBy('vence_el')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        foreach ($fuentes as $fuente) {
            if ($faltan <= 0) {
                break;
            }

            $toma = min($faltan, $fuente->restantes);
            $fuente->decrement('restantes', $toma);
            $asignaciones[] = [$fuente->id, $toma];
            $faltan -= $toma;
        }

        return $asignaciones;
    }

    /**
     * @param  array<int, mixed>|null  $asignaciones
     */
    private function restaurar(?array $asignaciones): void
    {
        foreach ($asignaciones ?? [] as $asignacion) {
            if (is_array($asignacion) && count($asignacion) === 2) {
                Movimiento::query()
                    ->whereKey((int) $asignacion[0])
                    ->where('estado', EstadoMovimiento::Acreditado)
                    ->increment('restantes', (int) $asignacion[1]);
            }
        }
    }
}
