<?php

// @usim: feature="core", type="lang"

return [
    'badge' => 'USIM ready to build',
    'lead' => 'Your Laravel application is set up with server-driven UI, a Vendor-First Admin Suite, multi-unit scoping, live i18n, device pairing, and the standard SVG icon library. Explore below how to adapt USIM to your domain.',
    'actions' => [
        'login' => 'Sign in',
        'register' => 'Create account',
    ],
    'highlights' => [
        'users_title' => 'Users your way',
        'users_text' => 'Extend App\Models\User with InteractsWithUsim or plug in an existing user table or custom repository.',
        'cruds_title' => 'CRUDs & relations in seconds',
        'cruds_text' => 'Scaffold Master-Detail screens from Eloquent models or DTOs with User, Device, and domain relations.',
        'platform_title' => 'Units, i18n, devices & RBAC',
        'platform_text' => 'Configure organizational units, languages, PIN/Kiosk devices, and Screen-level permissions out of the box.',
    ],
    'guide' => [
        'title' => 'Developer quickstart playbook',
        'subtitle' => 'Pick a topic to view ready-to-use examples for your app (this screen is already powered by USIM incremental diffs).',
    ],
    'tabs' => [
        'users' => '1. Users',
        'cruds' => '2. CRUDs & relations',
        'platform' => '3. Units, i18n, devices & permissions',
    ],
    'examples' => [
        'users' => [
            'extend_tag' => 'Customize App\Models\User',
            'extend_title' => 'Add domain fields and relations without boilerplate',
            'extend_desc' => 'The InteractsWithUsim trait wires roles, API tokens, units, and notifications automatically so your User model stays clean:',
            'existing_tag' => 'Existing user system',
            'existing_title' => 'Connect an existing model or custom repository',
            'existing_desc' => 'Point config/usim.php to your existing user model or implement UserRepositoryInterface to bridge an external directory or API:',
        ],
        'cruds' => [
            'model_tag' => 'Master-Detail scaffolding',
            'model_title' => 'Generate CRUDs from existing or new models',
            'model_desc' => 'Scaffold DTO, Repository, Service, Screen, .layout.yaml, translations, and Pest tests in a single command:',
            'relations_tag' => 'Link with User, Device & others',
            'relations_title' => 'Automatic BelongsTo and BelongsToMany relations',
            'relations_desc' => 'Declare relations on your Eloquent model and usim:crud --model wires Select, ItemList, eager loading, and sync() automatically:',
        ],
        'platform' => [
            'units_i18n_tag' => 'Units, languages & devices',
            'units_i18n_title' => 'Add units and manage platform catalogs live',
            'units_i18n_desc' => 'Declare new units in config/usim.php and sync them, or manage them live from the built-in admin screens:',
            'tip_managers' => 'Languages & i18n: manage locales with LanguagesManager and TranslateManager, and resolve strings with t("key").',
            'tip_devices' => 'Devices: manage and pair displays or sensors via DevicesManager, DevicePairingScreen (PIN), and KioskScreen.',
            'rbac_tag' => 'Permissions & roles in Screens',
            'rbac_title' => 'Guard screens and actions per active unit',
            'rbac_desc' => 'Define permissions and roles in config/usim.php (or RolesManager) and enforce them declaratively on Screens or inside action handlers:',
            'tip_permissions' => 'After adding permissions in config/usim.php or creating new Screens, run php artisan usim:sync and php artisan usim:discover.',
        ],
    ],
];
