<?php

namespace App\Modules\Lealtad\Servicios;

use App\Modules\Lealtad\AlcanceRegla;
use App\Modules\Lealtad\Bolsa;
use App\Modules\Lealtad\Campana;
use App\Modules\Lealtad\Canje;
use App\Modules\Lealtad\Movimiento;
use App\Modules\Lealtad\TipoBolsa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Lo que las pantallas genéricas de bolsas, reglas y premios cuidan al
 * guardar y al borrar, como en Luin.
 */
final class ReglasDeRecursos
{
    /**
     * Una sola bolsa general; las demás son de un laboratorio.
     *
     * @param  array<string, list<int>>  $relaciones
     * @return array<string, list<int>>
     */
    public static function bolsa(Model $bolsa, array $relaciones): array
    {
        $sinLaboratorio = $bolsa->getAttribute('laboratorio_id') === null;

        if ($bolsa->exists && $bolsa->getAttribute('tipo') === TipoBolsa::General && ! $sinLaboratorio) {
            throw ValidationException::withMessages(['laboratorio_id' => 'La bolsa general no lleva laboratorio.']);
        }

        if ($sinLaboratorio && Bolsa::query()->where('tipo', TipoBolsa::General)->whereKeyNot($bolsa->getKey() ?? 0)->exists()) {
            throw ValidationException::withMessages(['laboratorio_id' => 'Ya hay una bolsa general. Elige el laboratorio de esta.']);
        }

        $bolsa->setAttribute('tipo', $sinLaboratorio ? TipoBolsa::General : TipoBolsa::Laboratorio);

        return $relaciones;
    }

    /**
     * Solo se guardan los productos o las categorías que la regla usa.
     *
     * @param  array<string, list<int>>  $relaciones
     * @return array<string, list<int>>
     */
    public static function regla(Model $regla, array $relaciones): array
    {
        $campana = $regla->getAttribute('campana_id');

        if ($campana !== null && (int) Campana::query()->whereKey($campana)->value('bolsa_id') !== (int) $regla->getAttribute('bolsa_id')) {
            throw ValidationException::withMessages(['campana_id' => 'Esa campaña es de otra bolsa.']);
        }

        $alcance = $regla->getAttribute('alcance');

        return [
            ...$relaciones,
            'productos' => $alcance === AlcanceRegla::Productos ? $relaciones['productos'] ?? [] : [],
            'categorias' => $alcance === AlcanceRegla::Categorias ? $relaciones['categorias'] ?? [] : [],
        ];
    }

    public static function borrarBolsa(Model $bolsa): ?string
    {
        if ($bolsa->getAttribute('tipo') === TipoBolsa::General) {
            return 'La bolsa general no se puede eliminar.';
        }

        if (! Movimiento::query()->where('bolsa_id', $bolsa->getKey())->exists()) {
            return null;
        }

        $bolsa->update(['activa' => false]);

        return 'La bolsa tiene movimientos: se desactivó en lugar de eliminarse.';
    }

    public static function borrarPremio(Model $premio): ?string
    {
        if (! Canje::query()->where('premio_id', $premio->getKey())->exists()) {
            return null;
        }

        $premio->update(['activo' => false]);

        return 'El premio tiene canjes: se desactivó en lugar de eliminarse.';
    }
}
