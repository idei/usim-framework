<?php

return [
    'root' => [
        'description' => 'Usuario con acceso total e incondicional a todas las funciones.',
        'name' => 'Raíz',
    ],
    'admin' => [
        'description' => 'Gestiona usuarios, roles y permisos de la aplicación.',
        'name' => 'Administrador',
    ],
    'registered' => [
        'description' => 'Usuario con acceso básico al sistema.',
        'name' => 'Usuario Registrado',
        'waiting' => 'En espera (Registrado)',
    ],
    'approved' => [
        'description' => 'Usuario aprobado con acceso a funciones adicionales.',
        'name' => 'Aprobado',
    ],
    'translator' => [
        'description' => 'Usuario responsable de gestionar las traducciones.',
        'name' => 'Traductor',
    ],
    'developer' => [
        'description' => 'Usuario con acceso a herramientas de desarrollo y depuración.',
        'name' => 'Programador',
    ],
    'user' => [
        'description' => 'Usuario autenticado estándar con acceso a las funciones de la aplicación.',
        'name' => 'Usuario',
    ],
    'guest' => [
        'name' => 'Invitado',
        'description' => 'Usuario con acceso básico al sistema.',
    ],
    'member' => [
        'name' => 'Miembro',
        'description' => 'Usuario con acceso a funciones específicas.',
    ],
    'none' => 'Ninguno',
    'smart_tv' => [
        'name' => 'Smart TV',
        'description' => 'Pantalla en modo kiosco.',
    ],
    'sensor' => [
        'name' => 'Sensor de Hardware',
        'description' => 'Proveedor de datos IoT.',
    ],
];
