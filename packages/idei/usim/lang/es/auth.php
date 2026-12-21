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
];
