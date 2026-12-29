<?php

/*
| Mensajes de validación en español. Las reglas que no estén aquí usan el
| mensaje en inglés del framework.
*/

return [
    'accepted' => 'Debes aceptar :attribute.',
    'array' => ':Attribute debe ser una lista.',
    'boolean' => ':Attribute debe ser sí o no.',
    'confirmed' => 'La confirmación de :attribute no coincide.',
    'current_password' => 'La contraseña no es correcta.',
    'date' => ':Attribute no es una fecha válida.',
    'decimal' => ':Attribute debe tener :decimal decimales.',
    'distinct' => ':Attribute está repetido.',
    'email' => ':Attribute debe ser un correo válido.',
    'enum' => 'El valor de :attribute no es válido.',
    'exists' => 'El valor de :attribute no es válido.',
    'file' => ':Attribute debe ser un archivo.',
    'filled' => ':Attribute es obligatorio.',
    'image' => ':Attribute debe ser una imagen.',
    'in' => 'El valor de :attribute no es válido.',
    'integer' => ':Attribute debe ser un número entero.',
    'lowercase' => ':Attribute debe ir en minúsculas.',
    'max' => [
        'array' => ':Attribute no puede tener más de :max elementos.',
        'file' => ':Attribute no puede pesar más de :max kilobytes.',
        'numeric' => ':Attribute no puede ser mayor que :max.',
        'string' => ':Attribute no puede tener más de :max caracteres.',
    ],
    'mimes' => ':Attribute debe ser un archivo de tipo :values.',
    'min' => [
        'array' => ':Attribute debe tener al menos :min elementos.',
        'file' => ':Attribute debe pesar al menos :min kilobytes.',
        'numeric' => ':Attribute debe ser al menos :min.',
        'string' => ':Attribute debe tener al menos :min caracteres.',
    ],
    'not_in' => 'El valor de :attribute no está permitido.',
    'numeric' => ':Attribute debe ser un número.',
    'password' => [
        'letters' => ':Attribute debe tener al menos una letra.',
        'mixed' => ':Attribute debe tener mayúsculas y minúsculas.',
        'numbers' => ':Attribute debe tener al menos un número.',
        'symbols' => ':Attribute debe tener al menos un símbolo.',
        'uncompromised' => 'Esta :attribute apareció en una filtración de datos. Elige otra.',
    ],
    'present' => ':Attribute debe estar presente.',
    'regex' => 'El formato de :attribute no es válido.',
    'required' => ':Attribute es obligatorio.',
    'required_with' => ':Attribute es obligatorio cuando hay :values.',
    'same' => ':Attribute y :other deben coincidir.',
    'string' => ':Attribute debe ser texto.',
    'unique' => 'Ya existe un registro con ese :attribute.',
    'url' => ':Attribute debe ser una dirección web válida.',

    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo',
        'password' => 'contraseña',
        'password_confirmation' => 'confirmación de contraseña',
        'current_password' => 'contraseña actual',
        'code' => 'código',
        'recovery_code' => 'código de recuperación',
        'marca_nombre' => 'nombre del negocio',
        'marca_correo_contacto' => 'correo de contacto',
        'zona_horaria' => 'zona horaria',
        'correo_remitente_direccion' => 'correo del remitente',
        'correo_remitente_nombre' => 'nombre del remitente',
        'modulos.*' => 'módulo',
        'pasarelas.*' => 'pasarela',
        'alcance' => 'alcance',
    ],
];
