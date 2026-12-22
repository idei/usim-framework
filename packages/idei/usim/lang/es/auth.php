<?php

return [
    'username' => [
        'required' => 'El nombre de usuario es obligatorio.',
        'no_spaces' => 'El nombre de usuario no puede contener espacios.',
        'no_leading_underscore' => 'El nombre de usuario no puede comenzar con guión bajo (_).',
        'length' => 'El nombre de usuario debe tener entre :min y :max caracteres.',
        'invalid_format' => 'El nombre de usuario solo puede contener letras minúsculas, números y guión bajo (_), sin espacios ni caracteres especiales.',
        'reserved' => 'Este nombre de usuario está reservado.',
        'taken' => 'Este nombre de usuario ya está en uso.',
    ],
    'password' => [
        'min_length' => 'La contraseña debe tener al menos :min caracteres.',
        'max_length' => 'La contraseña no puede superar los :max caracteres.',
        'no_spaces' => 'La contraseña no puede contener espacios.',
        'require_uppercase' => 'La contraseña debe incluir al menos una letra mayúscula.',
        'require_lowercase' => 'La contraseña debe incluir al menos una letra minúscula.',
        'require_numbers' => 'La contraseña debe incluir al menos un número.',
        'require_symbols' => 'La contraseña debe incluir al menos un símbolo.',
        'invalid_format' => 'La contraseña no cumple con el formato requerido.',
        'help' => [
            'min_length' => 'Mínimo :min caracteres',
            'uppercase' => 'al menos una mayúscula',
            'lowercase' => 'al menos una minúscula',
            'numbers' => 'al menos un número',
            'symbols' => 'al menos un símbolo',
            'no_spaces' => 'sin espacios',
        ],
    ],
];
