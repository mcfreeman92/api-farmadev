<?php

namespace App\Modules\Sistema\Acceso;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class GuardarRolRequest extends FormRequest
{
    public function authorize(): bool
    {
        $rol = $this->route('rol');

        return $rol instanceof Rol
            ? $this->user()?->can('update', $rol) ?? false
            : $this->user()?->can('create', Rol::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rol = $this->route('rol');

        return [
            'name' => [
                'required', 'string', 'max:60',
                Rule::notIn(array_column(RolFijo::cases(), 'value')),
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($rol instanceof Rol ? $rol->id : null),
            ],
            'alcance' => ['required', new Enum(Alcance::class)],
            'permisos' => ['present', 'array'],
            'permisos.*' => ['string', 'distinct', Rule::in(CatalogoDePermisos::asignables())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'permisos.*' => 'permiso',
        ];
    }
}
