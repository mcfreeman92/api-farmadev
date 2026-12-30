<?php

namespace App\Modules\Integraciones\Api;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Llave de un sistema externo: fdi_{identificador}_{secreto}. El secreto se
 * enseña una sola vez; en la base queda su hash.
 *
 * @property int $id
 * @property string $nombre
 * @property string $identificador
 * @property string $hash
 * @property list<string> $permisos
 * @property list<string>|null $ips
 * @property int|null $user_id
 * @property Carbon|null $vence_en
 * @property Carbon|null $revocada_en
 * @property Carbon|null $usada_en
 * @property string|null $ultima_ip
 * @property Carbon|null $created_at
 */
#[Table('llaves_integracion')]
#[Fillable(['nombre', 'identificador', 'hash', 'permisos', 'ips', 'user_id', 'vence_en', 'revocada_en', 'usada_en', 'ultima_ip'])]
#[Hidden(['hash'])]
class LlaveIntegracion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['permisos' => 'array', 'ips' => 'array', 'vence_en' => 'datetime', 'revocada_en' => 'datetime', 'usada_en' => 'datetime'];
    }

    /**
     * @param  array{nombre: string, permisos: list<string>, ips: list<string>|null, user_id: int, vence_en: mixed}  $datos
     * @return array{self, string} la llave y su texto completo
     */
    public static function emitir(array $datos): array
    {
        $identificador = Str::lower(Str::random(12));
        // 48 caracteres al azar: con esa entropía basta un hash rápido.
        $secreto = Str::random(48);
        $llave = self::query()->create([...$datos, 'identificador' => $identificador, 'hash' => hash('sha256', $secreto)]);

        return [$llave, "fdi_{$identificador}_{$secreto}"];
    }

    public static function buscar(string $texto): ?self
    {
        if (preg_match('/^fdi_([a-z0-9]{12})_([A-Za-z0-9]{48})$/', $texto, $partes) !== 1) {
            return null;
        }

        $llave = self::query()->where('identificador', $partes[1])->first();

        return $llave !== null && hash_equals($llave->hash, hash('sha256', $partes[2])) && $llave->vigente() ? $llave : null;
    }

    public function vigente(): bool
    {
        return $this->revocada_en === null && ($this->vence_en === null || $this->vence_en->isFuture());
    }

    public function admiteIp(string $ip): bool
    {
        return blank($this->ips) || IpUtils::checkIp($ip, (array) $this->ips);
    }

    public function puede(string $recurso, string $accion): bool
    {
        return in_array("{$recurso}:{$accion}", $this->permisos, true);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
