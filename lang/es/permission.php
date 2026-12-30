<?php

return [
    'debug' => [
        'name' => 'Depuración',
        'description' => 'Permite inspeccionar y limpiar los archivos de logs de la aplicación y usar herramientas de diagnóstico.',
        'logs' => [
            'name' => 'Ver Registros del Sistema',
            'description' => 'Permite ver los registros de actividad y errores del sistema.',
        ],
        'access' => [
            'name' => 'Acceder a Herramientas de Depuración',
            'description' => 'Permite acceder a herramientas de depuración y diagnóstico.',
        ],
    ],
    'manage' => [
        'users' => [
            'name' => 'Gestionar Usuarios',
            'description' => 'Permite crear, editar y eliminar usuarios.',
        ],
        'roles' => [
            'name' => 'Gestionar Roles',
            'description' => 'Permite crear, editar y eliminar roles y sus permisos.',
        ],
    ],
    'auth' => [
        'profile' => [
            'access' => [
                'name' => 'Acceder a Auth Profile',
                'description' => 'Permite acceder a la pantalla Auth Profile.',
            ],
        ],
        'edit_user' => [
            'access' => [
                'name' => 'Acceder a Auth Edit User',
                'description' => 'Permite acceder a la pantalla Auth Edit User.',
            ],
        ],
        'change_email_dialog' => [
            'access' => [
                'name' => 'Acceder a Auth Change Email Dialog',
                'description' => 'Permite acceder a la pantalla Auth Change Email Dialog.',
            ],
        ],
        'change_password_dialog' => [
            'access' => [
                'name' => 'Acceder a Auth Change Password Dialog',
                'description' => 'Permite acceder a la pantalla Auth Change Password Dialog.',
            ],
        ],
        'personal_devices_dialog' => [
            'access' => [
                'name' => 'Acceder a Auth Personal Devices Dialog',
                'description' => 'Permite acceder a la pantalla Auth Personal Devices Dialog.',
            ],
        ],
    ],
    'admin' => [
        'translate_manager' => [
            'access' => [
                'name' => 'Acceder a Admin Translate Manager',
                'description' => 'Permite acceder a la pantalla Admin Translate Manager.',
            ],
        ],
        'users_manager' => [
            'access' => [
                'name' => 'Acceder a Admin Users Manager',
                'description' => 'Permite acceder a la pantalla Admin Users Manager.',
            ],
        ],
        'devices_manager' => [
            'access' => [
                'name' => 'Acceder a Admin Devices Manager',
                'description' => 'Permite acceder a la pantalla Admin Devices Manager.',
            ],
        ],
        'roles_manager' => [
            'access' => [
                'name' => 'Acceder a Admin Roles Manager',
                'description' => 'Permite acceder a la pantalla Admin Roles Manager.',
            ],
        ],
        'admin_device_pairing' => [
            'access' => [
                'name' => 'Acceder a Admin Admin Device Pairing',
                'description' => 'Permite acceder a la pantalla Admin Admin Device Pairing.',
            ],
        ],
        'edit_user' => [
            'access' => [
                'name' => 'Acceder a Admin Edit User',
                'description' => 'Permite acceder a la pantalla Admin Edit User.',
            ],
        ],
        'edit_translation_dialog' => [
            'access' => [
                'name' => 'Acceder a Admin Edit Translation Dialog',
                'description' => 'Permite acceder a la pantalla Admin Edit Translation Dialog.',
            ],
        ],
        'languages_manager' => [
            'access' => [
                'name' => 'Acceder a Admin Languages Manager',
                'description' => 'Permite acceder a la pantalla Admin Languages Manager.',
            ],
        ],
        'units_manager' => [
            'access' => [
                'name' => 'Acceder a Admin Units Manager',
                'description' => 'Permite acceder a la pantalla Admin Units Manager.',
            ],
        ],
    ],
    'home' => [
        'access' => [
            'name' => 'Acceder a Home',
            'description' => 'Permite acceder a la pantalla Home.',
        ],
    ],
    'write' => [
        'name' => 'Acceso de Escritura',
        'description' => 'Permite crear y modificar contenido.',
    ],
    'approve' => [
        'publications' => [
            'name' => 'Aprobar Publicaciones',
            'description' => 'Permite aprobar o rechazar publicaciones enviadas por los usuarios.',
        ],
    ],
    'registered' => [
        'access' => [
            'name' => 'Acceder a Registered',
            'description' => 'Permite acceder a la pantalla Registered.',
        ],
    ],
    'device' => [
        'kiosk' => [
            'access' => [
                'name' => 'Acceder a Device Kiosk',
                'description' => 'Permite acceder a la pantalla Device Kiosk.',
            ],
        ],
        'edit_device' => [
            'access' => [
                'name' => 'Acceder a Device Edit Device',
                'description' => 'Permite acceder a la pantalla Device Edit Device.',
            ],
        ],
        'link' => [
            'access' => [
                'name' => 'Acceder a Device Link',
                'description' => 'Permite acceder a la pantalla Device Link.',
            ],
        ],
    ],
    'create' => [
        'users' => [
            'name' => 'Crear Usuarios',
            'description' => 'Permite crear nuevos usuarios en el sistema.',
        ],
    ],
    'remove' => [
        'users' => [
            'name' => 'Eliminar Usuarios',
            'description' => 'Permite eliminar usuarios del sistema.',
        ],
    ],
    'pepito' => [
        'access' => [
            'name' => 'Acceder a Pepito',
            'description' => 'Permite acceder a la pantalla Pepito.',
        ],
    ],
    'demo' => [
        'chat_demo' => [
            'access' => [
                'name' => 'Acceder a Demo Chat Demo',
                'description' => 'Permite acceder a la pantalla Demo Chat Demo.',
            ],
        ],
    ],
    'units' => [
        'unit_settings_panel' => [
            'access' => [
                'name' => 'Acceder a Units Unit Settings Panel',
                'description' => 'Permite acceder a la pantalla Units Unit Settings Panel.',
            ],
        ],
        'unit_members_panel' => [
            'access' => [
                'name' => 'Acceder a Units Unit Members Panel',
                'description' => 'Permite acceder a la pantalla Units Unit Members Panel.',
            ],
        ],
        'unit_roles_panel' => [
            'access' => [
                'name' => 'Acceder a Units Unit Roles Panel',
                'description' => 'Permite acceder a la pantalla Units Unit Roles Panel.',
            ],
        ],
        'unit_invitations_dialog' => [
            'access' => [
                'name' => 'Acceder a Units Unit Invitations Dialog',
                'description' => 'Permite acceder a la pantalla Units Unit Invitations Dialog.',
            ],
        ],
        'create_unit_dialog' => [
            'access' => [
                'name' => 'Acceder a Units Create Unit Dialog',
                'description' => 'Permite acceder a la pantalla Units Create Unit Dialog.',
            ],
        ],
        'my_units_manager' => [
            'access' => [
                'name' => 'Acceder a Units My Units Manager',
                'description' => 'Permite acceder a la pantalla Units My Units Manager.',
            ],
        ],
    ],
];
