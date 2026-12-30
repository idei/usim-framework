<?php

return [
    'debug' => [
        'name' => 'Debug',
        'description' => 'Allows inspecting and clearing application log files and using diagnostic tools.',
        'logs' => [
            'name' => 'View System Logs',
            'description' => 'Allows viewing system activity and error logs.',
        ],
        'access' => [
            'name' => 'Access Debug Tools',
            'description' => 'Allows access to debugging and diagnostic tools.',
        ],
    ],
    'manage' => [
        'users' => [
            'name' => 'Manage Users',
            'description' => 'Allows creating, editing, and deleting users.',
        ],
        'roles' => [
            'name' => 'Manage Roles',
            'description' => 'Allows creating, editing, and deleting roles and their permissions.',
        ],
    ],
    'auth' => [
        'profile' => [
            'access' => [
                'name' => 'Access Auth Profile',
                'description' => 'Permission to access Auth Profile.',
            ],
        ],
        'edit_user' => [
            'access' => [
                'name' => 'Access Auth Edit User',
                'description' => 'Permission to access Auth Edit User.',
            ],
        ],
        'change_email_dialog' => [
            'access' => [
                'name' => 'Access Auth Change Email Dialog',
                'description' => 'Permission to access Auth Change Email Dialog.',
            ],
        ],
        'change_password_dialog' => [
            'access' => [
                'name' => 'Access Auth Change Password Dialog',
                'description' => 'Permission to access Auth Change Password Dialog.',
            ],
        ],
        'personal_devices_dialog' => [
            'access' => [
                'name' => 'Access Auth Personal Devices Dialog',
                'description' => 'Permission to access Auth Personal Devices Dialog.',
            ],
        ],
    ],
    'admin' => [
        'translate_manager' => [
            'access' => [
                'name' => 'Access Admin Translate Manager',
                'description' => 'Permission to access Admin Translate Manager.',
            ],
        ],
        'users_manager' => [
            'access' => [
                'name' => 'Access Admin Users Manager',
                'description' => 'Permission to access Admin Users Manager.',
            ],
        ],
        'devices_manager' => [
            'access' => [
                'name' => 'Access Admin Devices Manager',
                'description' => 'Permission to access Admin Devices Manager.',
            ],
        ],
        'roles_manager' => [
            'access' => [
                'name' => 'Access Admin Roles Manager',
                'description' => 'Permission to access Admin Roles Manager.',
            ],
        ],
        'admin_device_pairing' => [
            'access' => [
                'name' => 'Access Admin Admin Device Pairing',
                'description' => 'Permission to access Admin Admin Device Pairing.',
            ],
        ],
        'edit_user' => [
            'access' => [
                'name' => 'Access Admin Edit User',
                'description' => 'Permission to access Admin Edit User.',
            ],
        ],
        'edit_translation_dialog' => [
            'access' => [
                'name' => 'Access Admin Edit Translation Dialog',
                'description' => 'Permission to access Admin Edit Translation Dialog.',
            ],
        ],
        'languages_manager' => [
            'access' => [
                'name' => 'Access Admin Languages Manager',
                'description' => 'Permission to access Admin Languages Manager.',
            ],
        ],
        'units_manager' => [
            'access' => [
                'name' => 'Access Admin Units Manager',
                'description' => 'Permission to access Admin Units Manager.',
            ],
        ],
    ],
    'home' => [
        'access' => [
            'name' => 'Access Home',
            'description' => 'Permission to access Home.',
        ],
    ],
    'write' => [
        'name' => 'Write Access',
        'description' => 'Allows creating and modifying content.',
    ],
    'approve' => [
        'publications' => [
            'name' => 'Approve Publications',
            'description' => 'Allows approving or rejecting publications submitted by users.',
        ],
    ],
    'registered' => [
        'access' => [
            'name' => 'Access Registered',
            'description' => 'Permission to access Registered.',
        ],
    ],
    'device' => [
        'kiosk' => [
            'access' => [
                'name' => 'Access Device Kiosk',
                'description' => 'Permission to access Device Kiosk.',
            ],
        ],
        'edit_device' => [
            'access' => [
                'name' => 'Access Device Edit Device',
                'description' => 'Permission to access Device Edit Device.',
            ],
        ],
        'link' => [
            'access' => [
                'name' => 'Access Device Link',
                'description' => 'Permission to access Device Link.',
            ],
        ],
    ],
    'create' => [
        'users' => [
            'name' => 'Create Users',
            'description' => 'Allows creating new users in the system.',
        ],
    ],
    'remove' => [
        'users' => [
            'name' => 'Remove Users',
            'description' => 'Allows removing users from the system.',
        ],
    ],
    'pepito' => [
        'access' => [
            'name' => 'Access Pepito',
            'description' => 'Permission to access Pepito.',
        ],
    ],
    'demo' => [
        'chat_demo' => [
            'access' => [
                'name' => 'Access Demo Chat Demo',
                'description' => 'Permission to access Demo Chat Demo.',
            ],
        ],
    ],
    'units' => [
        'unit_settings_panel' => [
            'access' => [
                'name' => 'Access Units Unit Settings Panel',
                'description' => 'Permission to access Units Unit Settings Panel.',
            ],
        ],
        'unit_members_panel' => [
            'access' => [
                'name' => 'Access Units Unit Members Panel',
                'description' => 'Permission to access Units Unit Members Panel.',
            ],
        ],
        'unit_roles_panel' => [
            'access' => [
                'name' => 'Access Units Unit Roles Panel',
                'description' => 'Permission to access Units Unit Roles Panel.',
            ],
        ],
        'unit_invitations_dialog' => [
            'access' => [
                'name' => 'Access Units Unit Invitations Dialog',
                'description' => 'Permission to access Units Unit Invitations Dialog.',
            ],
        ],
        'create_unit_dialog' => [
            'access' => [
                'name' => 'Access Units Create Unit Dialog',
                'description' => 'Permission to access Units Create Unit Dialog.',
            ],
        ],
        'my_units_manager' => [
            'access' => [
                'name' => 'Access Units My Units Manager',
                'description' => 'Permission to access Units My Units Manager.',
            ],
        ],
    ],
];
