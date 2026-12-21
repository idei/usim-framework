<?php

return [
    'title' => 'My Units',
    'menu_title' => 'My Units',
    'menu_label' => 'My Units',
    'icon' => 'users',

    'master' => [
        'title' => 'My Units',
        'new' => 'New unit',
        'invitations' => 'Invitations',
        'invitations_count' => 'Invitations (:count)',
        'empty' => 'You do not belong to any units yet.',
    ],

    'empty' => [
        'title' => 'Select or create a unit',
        'description' => 'Create organizational units, invite collaborators by @username, and configure unit-specific roles and permissions.',
        'create_action' => 'Create unit',
    ],

    'badges' => [
        'baseline' => 'General',
        'active' => 'Active (:count)',
        'pending' => 'Pending (:count/:min)',
        'admin' => 'Admin',
    ],

    'tabs' => [
        'members' => 'Members',
        'roles' => 'Roles & Permissions',
        'settings' => 'Settings',
    ],

    'actions' => [
        'activate_context' => 'Work in this unit',
        'active_context' => 'Active unit',
    ],

    'status' => [
        'ready' => 'Select a unit from the left panel',
        'selected' => ':unit · :members member(s)',
    ],
];
