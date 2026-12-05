<?php

// @usim: feature="core", type="lang"

return [
    'badge' => 'USIM listo para construir',
    'lead' => 'Tu aplicación Laravel ya cuenta con arquitectura server-driven, suite administrativa Vendor-First, multi-unidades, i18n, dispositivos y biblioteca de íconos SVG. Explora abajo cómo adaptar USIM a tu dominio.',
    'actions' => [
        'login' => 'Iniciar sesión',
        'register' => 'Crear cuenta',
    ],
    'highlights' => [
        'users_title' => 'Usuarios a tu medida',
        'users_text' => 'Extiende App\Models\User con InteractsWithUsim o conecta tu tabla/repositorio de usuarios existente.',
        'cruds_title' => 'CRUDs y relaciones en segundos',
        'cruds_text' => 'Genera pantallas Master-Detail desde modelos Eloquent o DTOs con relaciones a User, Device y otras entidades.',
        'platform_title' => 'Unidades, idiomas, dispositivos y RBAC',
        'platform_text' => 'Gestiona unidades, traducciones, dispositivos PIN/Kiosk y permisos por pantalla desde config y los managers integrados.',
    ],
    'guide' => [
        'title' => 'Guía rápida para el desarrollador',
        'subtitle' => 'Selecciona un tema para ver ejemplos concretos listos para usar en tu proyecto (esta pantalla ya utiliza diffs incrementales de USIM).',
    ],
    'tabs' => [
        'users' => '1. Usuarios',
        'cruds' => '2. CRUDs y relaciones',
        'platform' => '3. Unidades, i18n, dispositivos y permisos',
    ],
    'examples' => [
        'users' => [
            'extend_tag' => 'Personalizar App\Models\User',
            'extend_title' => 'Agrega tus campos y relaciones sin boilerplate',
            'extend_desc' => 'El trait InteractsWithUsim inyecta automáticamente roles, tokens, unidades y notificaciones. Tu modelo User queda limpio para tu dominio:',
            'existing_tag' => 'Sistema de usuarios existente',
            'existing_title' => 'Conecta otro modelo o un repositorio propio',
            'existing_desc' => 'Apunta config/usim.php a tu modelo actual o implementa UserRepositoryInterface para integrar un directorio o API externa:',
        ],
        'cruds' => [
            'model_tag' => 'Scaffolding Master-Detail',
            'model_title' => 'Crea CRUDs desde modelos existentes o nuevos',
            'model_desc' => 'Genera DTO, Repository, Service, Screen, .layout.yaml, traducciones y tests con un solo comando Artisan:',
            'relations_tag' => 'Asociaciones con User, Device y otros',
            'relations_title' => 'Relaciones BelongsTo y BelongsToMany automáticas',
            'relations_desc' => 'Define las relaciones en tu modelo Eloquent y usim:crud --model genera los selectores, listas y sincronización sin N+1:',
        ],
        'platform' => [
            'units_i18n_tag' => 'Unidades, idiomas y dispositivos',
            'units_i18n_title' => 'Amplía unidades y gestiona la plataforma en vivo',
            'units_i18n_desc' => 'Declara nuevas unidades en config/usim.php y sincronízalas, o adminístralas desde el panel integrado:',
            'tip_managers' => 'Idiomas y traducciones: usa LanguagesManager y TranslateManager (o t("clave")) desde el menú Admin.',
            'tip_devices' => 'Dispositivos: registra o vincula pantallas/sensores con DevicesManager, DevicePairingScreen (PIN) y KioskScreen.',
            'rbac_tag' => 'Permisos y roles en Screens',
            'rbac_title' => 'Protege pantallas y acciones por unidad activa',
            'rbac_desc' => 'Declara permisos y roles en config/usim.php (o RolesManager) y aplícalos declarativamente en cada Screen o dentro de tus handlers:',
            'tip_permissions' => 'Tras agregar permisos en config/usim.php o nuevas Screens, ejecuta php artisan usim:sync y php artisan usim:discover.',
        ],
    ],
];
