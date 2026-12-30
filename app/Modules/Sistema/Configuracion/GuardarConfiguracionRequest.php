<?php

namespace App\Modules\Sistema\Configuracion;

use App\Modules\Accion;
use App\Modules\Modulo;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarConfiguracionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Modulo::Configuraciones->permiso(Accion::Editar)) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'marca_nombre' => ['required', 'string', 'max:100'],
            'marca_correo_contacto' => ['nullable', 'email', 'max:255'],
            'marca_telefono' => ['nullable', 'string', 'max:30'],
            'marca_whatsapp' => ['nullable', 'string', 'max:30'],
            'marca_direccion' => ['nullable', 'string', 'max:255'],
            'zona_horaria' => ['required', 'string', Rule::in(DateTimeZone::listIdentifiers())],
            'correo_remitente_direccion' => ['required', 'email', 'max:255'],
            'correo_remitente_nombre' => ['required', 'string', 'max:100'],
            'modulos' => ['present', 'array'],
            'modulos.*' => ['string', 'distinct', Rule::in(array_column(Modulo::deNegocio(), 'value'))],
            'precios_incluyen_iva' => ['required', 'boolean'],
            'pedido_monto_minimo' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'api_legado_variante' => ['required', Rule::in(['estandar', 'dimefa'])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function ajustes(): array
    {
        /** @var list<string> $modulos */
        $modulos = array_values($this->array('modulos'));

        return [
            'marca_nombre' => $this->string('marca_nombre')->trim()->value(),
            'marca_correo_contacto' => $this->texto('marca_correo_contacto'),
            'zona_horaria' => $this->string('zona_horaria')->value(),
            'correo_remitente_direccion' => $this->string('correo_remitente_direccion')->value(),
            'correo_remitente_nombre' => $this->string('correo_remitente_nombre')->value(),
            // Todos encendidos se guarda como null, para que un módulo nuevo nazca encendido.
            'modulos' => count($modulos) === count(Modulo::deNegocio()) ? null : $modulos,
            'marca_telefono' => $this->texto('marca_telefono'),
            'marca_whatsapp' => $this->texto('marca_whatsapp'),
            'marca_direccion' => $this->texto('marca_direccion'),
            'precios_incluyen_iva' => $this->boolean('precios_incluyen_iva'),
            'pedido_monto_minimo' => $this->float('pedido_monto_minimo'),
            'api_legado_variante' => $this->string('api_legado_variante')->value(),
        ];
    }

    private function texto(string $campo): ?string
    {
        return $this->filled($campo) ? $this->string($campo)->trim()->value() : null;
    }
}
