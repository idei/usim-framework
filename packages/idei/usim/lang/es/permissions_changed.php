<?php

return [
    'mail' => [
        'subject' => 'Tus permisos fueron actualizados - :app',
        'greeting' => 'Hola :name,',
        'intro' => 'Los roles o permisos de tu cuenta en :app han sido actualizados.',
        'intro_unit' => 'Tus roles o permisos en la unidad :unit (:app) han sido actualizados.',
        'intro_role' => 'Los permisos del rol :role asignado a tu cuenta en :app han sido actualizados.',
        'added_roles' => 'Roles agregados',
        'removed_roles' => 'Roles quitados',
        'added_permissions' => 'Permisos agregados',
        'removed_permissions' => 'Permisos quitados',
        'changed_by' => 'Cambio realizado por :actor.',
        'cta' => 'Abrir :app',
        'footer' => 'Esta es una notificación automática de seguridad de :app.',
    ],
    'toast' => [
        'updated' => 'Tus permisos han sido actualizados.',
        'updated_unit' => 'Tus permisos en :unit han sido actualizados.',
        'updated_role' => 'Los permisos de tu rol :role han sido actualizados.',
        'revoked_redirect' => 'Se revocó el acceso a la pantalla actual. Fuiste redirigido a tu pantalla de inicio.',
    ],
];
