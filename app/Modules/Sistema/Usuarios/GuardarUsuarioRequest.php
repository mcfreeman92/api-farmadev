<?php

namespace App\Modules\Sistema\Usuarios;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Modules\Sucursales\Sucursal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarUsuarioRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        $usuario = $this->route('usuario');

        return $usuario instanceof User
            ? $this->user()?->can('update', $usuario) ?? false
            : $this->user()?->can('create', User::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var User $actor */
        $actor = $this->user();
        $usuario = $this->route('usuario');
        $esNuevo = ! $usuario instanceof User;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique(User::class)->ignore($esNuevo ? null : $usuario->id),
            ],
            'password' => $esNuevo
                ? $this->passwordRules()
                : ['nullable', ...array_filter($this->passwordRules(), fn ($regla) => $regla !== 'required')],
            'sucursal_id' => [
                'required', 'integer',
                Rule::exists(Sucursal::class, 'id')->where('activa', true),
                function (string $atributo, mixed $valor, \Closure $fallar) use ($actor) {
                    if (! $actor->alcanzaSucursal((int) $valor)) {
                        $fallar(__('No puedes asignar usuarios a esa sucursal.'));
                    }
                },
            ],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'distinct', Rule::in(RolesAsignables::para($actor))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'sucursal_id' => 'sucursal',
            'roles.*' => 'rol',
        ];
    }
}
