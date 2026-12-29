<?php

namespace App\Modules\Asistente;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Configuración del asistente. La llave se guarda cifrada y nunca sale al
 * navegador; el panel solo sabe si hay una cargada.
 *
 * @property int $id
 * @property string|null $proveedor
 * @property string|null $modelo
 * @property string|null $api_key
 * @property bool $en_panel
 * @property bool $en_tienda
 * @property string|null $instrucciones
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('asistente_configuracion')]
#[Fillable(['proveedor', 'modelo', 'api_key', 'en_panel', 'en_tienda', 'instrucciones'])]
#[Hidden(['api_key'])]
class Configuracion extends Model
{
    /** Proveedores que se pueden elegir en el panel. */
    public const PROVEEDORES = [
        'anthropic' => 'Anthropic (Claude)',
        'openai' => 'OpenAI',
        'gemini' => 'Google Gemini',
        'mistral' => 'Mistral',
        'groq' => 'Groq',
        'deepseek' => 'DeepSeek',
        'xai' => 'xAI',
        'openrouter' => 'OpenRouter',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'en_panel' => 'boolean', 'en_tienda' => 'boolean'];
    }

    public static function actual(): self
    {
        $actual = self::query()->find(1);

        if ($actual instanceof self) {
            return $actual;
        }

        $nueva = new self;
        $nueva->id = 1;

        return $nueva;
    }

    public function lista(): bool
    {
        return $this->proveedor !== null && isset(self::PROVEEDORES[$this->proveedor]) && $this->api_key !== null && $this->api_key !== '';
    }
}
