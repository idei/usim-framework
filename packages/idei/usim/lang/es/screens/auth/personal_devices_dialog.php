<?php

return [
    'labels' => [
        'title' => 'Mis Dispositivos Personales',
        'description' => 'Vincula un dispositivo personal (visor VR, dispositivo asistivo o tablet) usando el PIN de 4 dígitos que muestra en pantalla. Actúan en tu nombre con permisos acotados y seguros.',
        'list_title' => 'Dispositivos vinculados',
        'pair_title' => 'Vincular un nuevo dispositivo personal',
    ],
    'fields' => [
        'device_name' => [
            'label' => 'Nombre del dispositivo',
            'placeholder' => 'Ej. Visor VR Sala',
        ],
        'pin' => [
            'label' => 'PIN de 4 dígitos',
            'placeholder' => 'Ej. 4821',
        ],
        'revoke_device' => [
            'label' => 'Dispositivo a revocar',
        ],
    ],
    'actions' => [
        'pair_personal_device' => 'Vincular dispositivo',
        'revoke_personal_device' => 'Revocar',
    ],
    'status' => [
        'paired' => 'Vinculado',
        'unpaired' => 'Pendiente',
    ],
    'messages' => [
        'empty' => 'Aún no tienes dispositivos personales vinculados.',
        'unauthenticated' => 'Debes iniciar sesión para gestionar tus dispositivos personales.',
        'name_required' => 'Ingresa un nombre para el dispositivo.',
        'select_device' => 'Selecciona un dispositivo para revocar.',
        'paired_success' => 'Dispositivo personal vinculado exitosamente.',
        'revoked' => 'Dispositivo personal revocado exitosamente.',
        'revoke_failed' => 'No se pudo revocar el dispositivo seleccionado.',
        'disabled' => 'Los dispositivos personales están deshabilitados en la configuración actual.',
        'self_disabled' => 'El auto-emparejamiento está deshabilitado. Contacta a un administrador.',
        'assisted_disabled' => 'El emparejamiento asistido está deshabilitado en la configuración actual.',
    ],
];
