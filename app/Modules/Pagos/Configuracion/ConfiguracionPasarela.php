<?php

namespace App\Modules\Pagos\Configuracion;

use App\Modules\Pagos\Pasarela;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Credenciales de una pasarela, cifradas con la APP_KEY.
 *
 * @property int $id
 * @property Pasarela $pasarela
 * @property bool $activa
 * @property array<string, string>|null $credenciales
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('pasarelas_configuracion')]
#[Fillable(['pasarela', 'activa', 'credenciales'])]
#[Hidden(['credenciales'])]
class ConfiguracionPasarela extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['pasarela' => Pasarela::class, 'activa' => 'boolean', 'credenciales' => 'encrypted:array'];
    }
}
