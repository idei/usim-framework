<?php

use App\UI\Screens\Home;
use Idei\Usim\Models\UsimDevice;
use Idei\Usim\Models\UsimUser;
use Idei\Usim\Screens\Admin\TranslateManager;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Screens\Device\KioskScreen;
use Idei\Usim\Screens\Registered;
use Idei\Usim\Services\ImagePlaceholders\SvgImagePlaceholderGenerator;

return [

    /*
    |--------------------------------------------------------------------------
    | Front Store Key
    |--------------------------------------------------------------------------
    | Una clave de almacenamiento del cliente en el header y payload. Esto es
    | importante para evitar colisiones en entornos con múltiples aplicaciones
    | o servicios que usan USIM.
    | Puede ser cualquier slug, pero se recomienda usar algo descriptivo.
    */
    'front_store_key' => env('FRONT_STORE_KEY', 'change-the-store-key'),

    /*
    |--------------------------------------------------------------------------
    | UI Screens Namespace
    |--------------------------------------------------------------------------
    |
    | Namespace base donde se buscan los servicios de pantallas (screens).
    */
    'screens_namespace' => 'App\\UI\\Screens',

    /*
    |--------------------------------------------------------------------------
    | UI Screens Path
    |--------------------------------------------------------------------------
    |
    | Ruta absoluta donde se encuentran los archivos de las pantallas.
    | Por defecto: app_path('UI/Screens')
    */
    'screens_path' => app_path('UI/Screens'),

    /*
    |--------------------------------------------------------------------------
    | UI Requests Namespace
    |--------------------------------------------------------------------------
    |
    | Namespace base donde se generan y buscan los UIRequests.
    */
    'requests_namespace' => 'App\\UI\\Requests',

    /*
    |--------------------------------------------------------------------------
    | UI Requests Path
    |--------------------------------------------------------------------------
    |
    | Ruta absoluta donde se encuentran los archivos de los UIRequests.
    | Por defecto: app_path('UI/Requests')
    */
    'requests_path' => app_path('UI/Requests'),

    /*
    |--------------------------------------------------------------------------
    | DTOs Namespace
    |--------------------------------------------------------------------------
    |
    | Namespace base donde se generan los DTOs con usim:dto y usim:crud.
    */
    'dtos_namespace' => 'App\\DTOs',

    /*
    |--------------------------------------------------------------------------
    | DTOs Path
    |--------------------------------------------------------------------------
    |
    | Ruta absoluta donde se encuentran los archivos de DTOs.
    | Por defecto: app_path('DTOs')
    */
    'dtos_path' => app_path('DTOs'),

    /*
    |--------------------------------------------------------------------------
    | Default Layout
    |--------------------------------------------------------------------------
    |
    | Clase de layout predeterminada para enmarcar las pantallas que declaran $layout = 'default'.
    | También acepta aliases cortos ('workbench', 'main'). Si App\UI\Layouts\WorkbenchLayout no existe,
    | USIM usa automáticamente Idei\Usim\Layout\WorkbenchLayout incluido en el paquete.
    */
    'default_layout' => 'App\\UI\\Layouts\\WorkbenchLayout',

    /*
    |--------------------------------------------------------------------------
    | Guest Layout
    |--------------------------------------------------------------------------
    |
    | Layout opcional para usuarios no autenticados (landing / auth).
    | Si es null, se usa siempre default_layout.
    */
    'guest_layout' => 'App\\UI\\Layouts\\MainLayout',

    /*
    |--------------------------------------------------------------------------
    | Default Menu Screen
    |--------------------------------------------------------------------------
    |
    | Pantalla de menú predeterminada que se embebe en el layout principal.
    */
    'default_menu_screen' => 'App\\UI\\Screens\\Menu',

    /*
    |--------------------------------------------------------------------------
    | Default Sidebar Menu Screen & Status Bar Screen
    |--------------------------------------------------------------------------
    |
    | Pantallas predeterminadas para layouts tipo Workbench (sidebar + status_bar).
    */
    'default_sidebar_menu_screen' => 'App\\UI\\Screens\\SidebarMenu',
    'default_status_bar_screen' => 'App\\UI\\Screens\\StatusBar',

    /*
    |--------------------------------------------------------------------------
    | UI State Cache TTL
    |--------------------------------------------------------------------------
    |
    | Tiempo de vida en segundos para la persistencia del estado de componentes
    | y pantallas abiertas en la caché. Por defecto 7200 segundos (2 horas).
    */
    'ui_cache_ttl' => (int) env('USIM_UI_CACHE_TTL', 7200),

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    | Nombre de la aplicación que se mostrará en la interfaz de usuario.
    | Se puede definir en el archivo .env con la variable APP_NAME. Si no se define,
    | se usará "USIM Framework" como valor predeterminado.
    */
    'app_name' => env('APP_NAME', 'USIM Framework'),

    /*
    |--------------------------------------------------------------------------
    | API Base URL
    |--------------------------------------------------------------------------
    |
    | La URL base para las peticiones HTTP internas hacia la API.
    | Si no se define, utilizará la URL principal de la aplicación (APP_URL).
    | Útil cuando la API está en un servidor o contenedor diferente.
    */
    'api_url' => env('API_BASE_URL', env('APP_URL')),

    /*
    |--------------------------------------------------------------------------
    | Upload Disk
    |--------------------------------------------------------------------------
    |
    | Disco de filesystem usado para almacenar los archivos subidos.
    | Por defecto 'local' (disponible en cualquier app Laravel sin config extra).
    | Publica config/usim.php y cámbialo si necesitas un disco dedicado.
    */
    'upload_disk' => env('UPLOAD_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Models Configuration
    |--------------------------------------------------------------------------
    |
    | Define the paths for the models used by the application and the framework.
    */
    'models' => [
        'user' => is_file(app_path('Models/User.php')) ? 'App\\Models\\User' : UsimUser::class,
        'device' => is_file(app_path('Models/Device.php')) ? 'App\\Models\\Device' : UsimDevice::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | User Identity & Username Policy
    |--------------------------------------------------------------------------
    |
    | Orthogonal identity configuration. Enabling `username` allows users to
    | identify themselves with a unique @username handle (and optionally log in
    | with either email or username), independent of unit/group management.
    */
    'identity' => [
        'username' => [
            'enabled' => (bool) env('USIM_USERNAME_ENABLED', false),
            'required' => (bool) env('USIM_USERNAME_REQUIRED', true),
            'allow_login' => (bool) env('USIM_USERNAME_ALLOW_LOGIN', true),
            'min_length' => 5,
            'max_length' => 30,
            'pattern' => '/^[a-z0-9][a-z0-9_]*$/',
            'reservation_ttl_minutes' => 15,
        ],
        'password' => [
            'min_length' => (int) env('USIM_PASSWORD_MIN_LENGTH', 8),
            'max_length' => (int) env('USIM_PASSWORD_MAX_LENGTH', 128),
            'require_uppercase' => (bool) env('USIM_PASSWORD_REQUIRE_UPPERCASE', false),
            'require_lowercase' => (bool) env('USIM_PASSWORD_REQUIRE_LOWERCASE', false),
            'require_numbers' => (bool) env('USIM_PASSWORD_REQUIRE_NUMBERS', false),
            'require_symbols' => (bool) env('USIM_PASSWORD_REQUIRE_SYMBOLS', false),
            'allow_spaces' => (bool) env('USIM_PASSWORD_ALLOW_SPACES', true),
            'pattern' => env('USIM_PASSWORD_PATTERN', null),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Organizational Units (Units) & Onboarding Policy
    |--------------------------------------------------------------------------
    |
    | Define organizational units (departments, directions, etc.), onboarding
    | mode ('lobby' vs 'direct'), and collaborative self-managed unit rules.
    */
    'units' => [
        'enabled' => (bool) env('USIM_UNITS_ENABLED', true),
        'allow_admin_management' => (bool) env('USIM_UNITS_ALLOW_ADMIN_MANAGEMENT', true),
        'predefined' => (bool) env('USIM_UNITS_PREDEFINED', true),
        'registration_mode' => env('USIM_REGISTRATION_MODE', 'lobby'),
        'default_unit' => env('USIM_DEFAULT_UNIT', 'general'),
        'default_direct_role' => env('USIM_DEFAULT_DIRECT_ROLE', 'member'),
        'self_managed' => [
            'enabled' => (bool) env('USIM_SELF_MANAGED_UNITS_ENABLED', false),
            'min_members' => (int) env('USIM_SELF_MANAGED_UNITS_MIN_MEMBERS', 2),
            'creator_role' => 'admin',
            'default_member_role' => 'member',
            'membership_policy' => env('USIM_UNIT_MEMBERSHIP_POLICY', 'invitation'),
            'invitation_expires_hours' => (int) env('USIM_UNIT_INVITATION_EXPIRES_HOURS', 168),
            'allow_admin_delegation' => true,
            'allow_custom_roles' => true,
            'default_icon' => 'users',
            'assignable_permissions' => [],
        ],
        'structure' => [
            'main' => [
                'parent' => null,
                'type' => 'system', // Mandatory system root unit
                'default_translations' => [
                    'en' => ['display_name' => 'Initial', 'description' => 'Default system unit.'],
                    'es' => ['display_name' => 'Inicial', 'description' => 'Unidad base del sistema.'],
                ],
            ],
            'lobby' => [
                'type' => 'system', // Mandatory system staging unit for newly registered users
                'default_translations' => [
                    'en' => ['display_name' => 'Lobby', 'description' => 'Default system unit.'],
                    'es' => ['display_name' => 'Espera', 'description' => 'Unidad base del sistema.'],
                ],
            ],
            'general' => [
                'parent' => 'main',
                'type' => 'department', // Generic example unit — customize or add your own units here
                'default_translations' => [
                    'en' => ['display_name' => 'General', 'description' => 'Generic example operational unit.'],
                    'es' => ['display_name' => 'General', 'description' => 'Unidad operativa genérica de ejemplo.'],
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Users Configuration
    |--------------------------------------------------------------------------
    |
    | Centralized role metadata used by scaffolded auth/install flows.
    |
    */
    'users' => [
        'root' => [
            'first_name' => env('ROOT_FIRST_NAME', 'Root'),
            'last_name' => env('ROOT_LAST_NAME', 'User'),
            'username' => env('ROOT_USERNAME', 'root'),
            'email' => env('ROOT_EMAIL', 'root@example.com'),
            'password' => env('ROOT_PASSWORD', 'CHANGE_ME'),
            'unit_roles' => [
                'main' => ['root'],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Devices Configuration
    |--------------------------------------------------------------------------
    |
    | Define dispositivos de hardware pre-aprobados.
    | Pueden ser exclusivos de una unidad o compartidos.
    */
    'devices_enabled' => (bool) env('USIM_DEVICES_ENABLED', true),
    'devices_policy' => [
        'pairing_enabled' => (bool) env('USIM_DEVICES_PAIRING_ENABLED', true),
        'api_keys_enabled' => (bool) env('USIM_DEVICES_API_KEYS_ENABLED', true),
        'personal_devices_enabled' => (bool) env('USIM_DEVICES_PERSONAL_ENABLED', true),
        'allow_self_pairing' => (bool) env('USIM_DEVICES_ALLOW_SELF_PAIRING', true),
        'allow_assisted_pairing' => (bool) env('USIM_DEVICES_ALLOW_ASSISTED_PAIRING', true),
        'api_key_prefix' => (string) env('USIM_DEVICES_API_KEY_PREFIX', 'usim_iot_'),
        'max_personal_devices_per_user' => (int) env('USIM_DEVICES_MAX_PERSONAL_PER_USER', 10),
        'default_personal_scopes' => [
            'home.access',
            'device.personal.activity',
            'device.personal.request',
        ],
        'forbidden_personal_scopes' => [
            'manage.roles',
            'debug',
            'admin.*',
            'auth.change_email',
            'auth.change_password',
            'auth.delete_account',
        ],
    ],
    'devices' => [
        // Example pre-approved device (uncomment and run `php artisan usim:sync devices`):
        // 'kiosk-lobby' => [
        //     'name' => 'Lobby Display',
        //     'specs' => ['aspect_ratio' => '16:9', 'has_sound' => true, 'interactive' => false],
        //     'unit_roles' => [
        //         'general' => ['smart_tv'],
        //     ],
        // ],
    ],

    'roles' => [
        'registered' => [
            'default_translations' => [
                'en' => ['display_name' => 'Registered User', 'description' => 'User with basic access to the system.'],
                'es' => ['display_name' => 'Usuario Registrado', 'description' => 'Usuario con acceso básico al sistema.'],
            ],
            'priority' => 5,
            'home_screen' => Registered::class,
            'permissions' => ['registered.access'],
        ],
        'root' => [
            'default_translations' => [
                'en' => ['display_name' => 'Root', 'description' => 'User with total and unconditional access to all features.'],
                'es' => ['display_name' => 'Raíz', 'description' => 'Usuario con acceso total e incondicional a todas las funciones.'],
            ],
            'priority' => 1,
            'home_screen' => UsersManager::class,
            'permissions' => [
                'admin.users_manager.access',
                'admin.roles_manager.access',
                'admin.units_manager.access',
                'admin.languages_manager.access',
                'manage.roles',
                'debug',
            ],
        ],
        'admin' => [
            'default_translations' => [
                'en' => ['display_name' => 'Administrator', 'description' => 'Manages the system and users.'],
                'es' => ['display_name' => 'Administrador', 'description' => 'Gestiona el sistema y los usuarios.'],
            ],
            'priority' => 2,
            'home_screen' => UsersManager::class,
            'permissions' => [
                'admin.users_manager.access',
                'admin.admin_device_pairing.access',
                'admin.edit_user.access',
                'device.edit_device.access',
                'device.link.access',
            ],
        ],
        'developer' => [
            'default_translations' => [
                'en' => ['display_name' => 'Developer', 'description' => 'User with access to development and debugging tools.'],
                'es' => ['display_name' => 'Programador', 'description' => 'Usuario con acceso a herramientas de desarrollo y depuración.'],
            ],
            'priority' => 3,
            'home_screen' => Home::class,
            'permissions' => [
                'home.access',
                'debug',
            ],
        ],
        'translator' => [
            'default_translations' => [
                'en' => ['display_name' => 'Translator', 'description' => 'User responsible for managing translations.'],
                'es' => ['display_name' => 'Traductor', 'description' => 'Usuario responsable de gestionar las traducciones.'],
            ],
            'priority' => 4,
            'home_screen' => TranslateManager::class,
            'permissions' => [
                'admin.translate_manager.access',
                'admin.languages_manager.access',
                'admin.edit_translation_dialog.access',
            ],
        ],
        'member' => [
            'default_translations' => [
                'en' => ['display_name' => 'Member', 'description' => 'User with access to specific features.'],
                'es' => ['display_name' => 'Miembro', 'description' => 'Usuario con acceso a funciones específicas.'],
            ],
            'priority' => 5,
            'home_screen' => Home::class,
            'permissions' => ['home.access'],
        ],
        'smart_tv' => [
            'default_translations' => [
                'en' => ['display_name' => 'Smart TV', 'description' => 'Kiosk mode display.'],
                'es' => ['display_name' => 'Smart TV', 'description' => 'Pantalla en modo kiosco.'],
            ],
            'priority' => 10,
            'home_screen' => KioskScreen::class,
            'permissions' => ['device.kiosk_screen.access'],
            'guard_name' => 'device',
        ],
        'sensor' => [
            'default_translations' => [
                'en' => ['display_name' => 'Hardware Sensor', 'description' => 'IoT data provider.'],
                'es' => ['display_name' => 'Sensor de Hardware', 'description' => 'Proveedor de datos IoT.'],
            ],
            'priority' => 11,
            // Los sensores puros (headless) no renderizan UI, pero requieren este campo por tu diseño de modelo.
            'home_screen' => 'home',
            'permissions' => [],
            'guard_name' => 'device',
        ],
    ],

    'permissions' => [
        'manage.roles' => [
            'default_translations' => [
                'en' => ['display_name' => 'Manage Roles', 'description' => 'Allows creating, editing, and deleting roles and their permissions.'],
                'es' => ['display_name' => 'Gestionar Roles', 'description' => 'Permite crear, editar y eliminar roles y sus permisos.'],
            ],
        ],
        'create.users' => [
            'default_translations' => [
                'en' => ['display_name' => 'Create Users', 'description' => 'Allows creating new users in the system.'],
                'es' => ['display_name' => 'Crear Usuarios', 'description' => 'Permite crear nuevos usuarios en el sistema.'],
            ],
        ],
        'remove.users' => [
            'default_translations' => [
                'en' => ['display_name' => 'Remove Users', 'description' => 'Allows removing users from the system.'],
                'es' => ['display_name' => 'Eliminar Usuarios', 'description' => 'Permite eliminar usuarios del sistema.'],
            ],
        ],
        'debug' => [
            'default_translations' => [
                'en' => [
                    'display_name' => 'Debug',
                    'description' => 'Allows inspecting and clearing application log files and using diagnostic tools.',
                ],
                'es' => [
                    'display_name' => 'Depuración',
                    'description' => 'Permite inspeccionar y limpiar los archivos de logs de la aplicación y usar herramientas de diagnóstico.',
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Default Registering Role
    |--------------------------------------------------------------------------
    |
    | Rol que se le asignará al usuario al registrarse.
    |
    */
    'default_registering_role' => 'registered',

    /*
    |--------------------------------------------------------------------------
    | Persistence Drivers & Repositories
    |--------------------------------------------------------------------------
    |
    | Configure backing repository implementations per domain ('eloquent',
    | 'file', 'memory', or any custom class implementing the repository port).
    |
    */
    'repositories' => [
        'languages' => env('USIM_LANGUAGES_REPOSITORY', 'eloquent'),
        'translations' => env('USIM_TRANSLATIONS_REPOSITORY', 'eloquent'),
        'units' => env('USIM_UNITS_REPOSITORY', 'eloquent'),
        'permissions' => env('USIM_PERMISSIONS_REPOSITORY', 'eloquent'),
        'roles' => env('USIM_ROLES_REPOSITORY', 'eloquent'),
        'users' => env('USIM_USERS_REPOSITORY', 'eloquent'),
        'devices' => env('USIM_DEVICES_REPOSITORY', 'eloquent'),
        'jobs' => env('USIM_JOBS_REPOSITORY', 'eloquent'),
        'options' => [
            'lang_path' => null,
            'storage_path' => null,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Internationalization (i18n)
    |--------------------------------------------------------------------------
    |
    | Configuracion base para traducciones en base de datos del paquete USIM.
    |
    */
    'i18n' => [
        'management_enabled' => (bool) env('USIM_I18N_MANAGEMENT_ENABLED', true),
        'default_locale' => env('USIM_DEFAULT_LOCALE', env('APP_LOCALE', 'en')),
        'fallback_locale' => env('USIM_FALLBACK_LOCALE', 'en'),
        'auto_key_max_length' => (int) env('USIM_I18N_AUTO_KEY_MAX_LENGTH', 30),
        'log_channel' => env('USIM_I18N_LOG_CHANNEL', 'i18n'),
        'log_autokey_suggestions' => env('USIM_I18N_LOG_AUTOKEY_SUGGESTIONS', true),
        'languages' => [
            ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'active' => true],
            ['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'active' => true],
            ['code' => 'it', 'name' => 'Italian', 'native_name' => 'Italiano', 'active' => false],
            ['code' => 'fr', 'name' => 'French', 'native_name' => 'Français', 'active' => false],
            ['code' => 'de', 'name' => 'German', 'native_name' => 'Deutsch', 'active' => false],
            ['code' => 'zh', 'name' => 'Chinese', 'native_name' => '中文', 'active' => false],
            ['code' => 'ja', 'name' => 'Japanese', 'native_name' => '日本語', 'active' => false],
            ['code' => 'pt', 'name' => 'Portuguese', 'native_name' => 'Português', 'active' => false],
        ],
        'i18n_key_prefixes' => [
            'role' => 'role.',
            'permission' => 'permission.',
            'screen' => 'screens.',
            'screens' => 'screens.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Image placeholders
    |--------------------------------------------------------------------------
    |
    | The generator class may be replaced with an application implementation
    | of ImagePlaceholderGeneratorInterface (for example, one using an API key).
    |
    */
    'images' => [
        'placeholder' => [
            'enabled' => env('USIM_IMAGE_PLACEHOLDER_ENABLED', true),
            'generator' => env(
                'USIM_IMAGE_PLACEHOLDER_GENERATOR',
                SvgImagePlaceholderGenerator::class
            ),
            'width' => (int) env('USIM_IMAGE_PLACEHOLDER_WIDTH', 640),
            'height' => (int) env('USIM_IMAGE_PLACEHOLDER_HEIGHT', 360),
            'background_color' => env('USIM_IMAGE_PLACEHOLDER_BACKGROUND', '#e2e8f0'),
            'text_color' => env('USIM_IMAGE_PLACEHOLDER_TEXT_COLOR', '#475569'),
            'seed_prefix' => env('USIM_IMAGE_PLACEHOLDER_SEED_PREFIX', '123'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Icons Registry
    |--------------------------------------------------------------------------
    |
    | Directorios públicos (en orden de prioridad) donde el cliente web busca
    | íconos SVG o PNG referenciados por nombre. Los íconos propios de la app
    | en public/images/icons sobrescriben la biblioteca estándar publicada
    | automáticamente por `php artisan usim:install` (o manualmente mediante
    | `php artisan vendor:publish --tag=usim-icons`).
    |
    */
    'icons' => [
        'paths' => [
            'images/icons',
            'vendor/idei/usim/icons',
        ],
        'aliases' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Navigation Auto-Discovery & Folder Groups
    |--------------------------------------------------------------------------
    |
    | Controla cómo `AutoDiscoveredMenuProvider` y `MenuBuilder::autoDiscover()`
    | descubren Screens accesibles para el usuario actual y agrupan carpetas en
    | menús dropdown / grupos del `left_panel`.
    |
    | - `discovery_mode`: 'auto' (todas las carpetas salvo exclude_folders) o
    |   'only' (whitelist: solo las carpetas declaradas en `groups`).
    | - `groups`: clave = carpeta relativa (ej. 'Catalog', 'Admin', 'Demo').
    |   Admite `label` (clave i18n resuelta en runtime o texto literal), `icon`
    |   (nombre de SVG del registro o emoji), `order`, `enabled`, `flatten`,
    |   `collapse_single`, e `items_order` (orden explícito de screens).
    | - `screens`: clave = FQCN::class o ruta relativa (ej. 'Demo/ButtonDemo').
    |   Admite `order`, `icon` (SVG o emoji), `label`, `visible`, `modal`, `group`.
    |
    */
    'navigation' => [
        'discovery_mode' => 'auto',
        'collapse_single_item' => false,
        'max_depth' => 1,
        'default_screen_icon' => 'file',
        'default_group_icon' => 'folder',
        'exclude_folders' => ['Auth', 'Device', 'Testing', 'Concerns', 'Modals'],
        'exclude_screens' => [
            'Menu',
            'MenuStub',
            'HomeStub',
            'SidebarMenu',
            'SidebarSubmenuPanel',
            'StatusBar',
            'ConfirmDialog',
        ],
        'exclude_suffixes' => ['Dialog', 'Modal', 'Inspector', 'Stub'],
        'groups' => [
            'Admin' => [
                'label' => 'screens.menu.groups.admin',
                'icon' => 'shield',
                'order' => 80,
            ],
        ],
        'screens' => [
            Home::class => [
                'order' => 0,
                'icon' => 'home',
            ],
            Registered::class => [
                'visible' => false,
            ],
        ],
    ],

    /*
     |--------------------------------------------------------------------------
     | Reset Button
     |--------------------------------------------------------------------------
     | Controla la visibilidad y disponibilidad del botón de Reset (R) en el shell
     | (barra de menú superior en pantallas guest y barra de estado en Workbench).
     |
     | - `enabled`: habilita o deshabilita globalmente el botón de Reset.
     | - `environments`: lista de entornos (APP_ENV) en los que está permitido
     |   mostrar el botón (ej. ['local', 'development', 'staging', 'testing']).
     |   En 'production' permanece deshabilitado salvo que se incluya explícitamente.
     */
    'reset_button' => [
        'enabled' => env('USIM_RESET_BUTTON_ENABLED', true),
        'environments' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('USIM_RESET_BUTTON_ENVIRONMENTS', 'local,development,staging,testing'))
        ))),
    ],

    /*
     |--------------------------------------------------------------------------
     | Broadcasting (Signal-then-Sync Real-Time Refresh)
     |--------------------------------------------------------------------------
     | Enables optional real-time topic notifications across users/sessions via
     | Laravel Broadcasting (e.g., Laravel Reverb or Pusher) without pushing
     | full UI payloads over WebSockets.
     */
    'broadcasting' => [
        'enabled' => (bool) env('USIM_BROADCASTING_ENABLED', false),
        'register_routes' => (bool) env('USIM_BROADCASTING_REGISTER_ROUTES', true),
        'channel_prefix' => (string) env('USIM_BROADCASTING_CHANNEL_PREFIX', 'usim.topics'),
        'channel_type' => (string) env('USIM_BROADCASTING_CHANNEL_TYPE', 'private'),
        'client' => [
            'broadcaster' => env('USIM_BROADCASTING_BROADCASTER', env('BROADCAST_CONNECTION', 'reverb')),
            'key' => env('USIM_BROADCASTING_KEY', env('REVERB_APP_KEY', env('PUSHER_APP_KEY', ''))),
            'host' => env('USIM_BROADCASTING_CLIENT_HOST', env('VITE_REVERB_HOST')),
            'port' => env('USIM_BROADCASTING_CLIENT_PORT', env('VITE_REVERB_PORT')),
            'scheme' => env('USIM_BROADCASTING_CLIENT_SCHEME', env('VITE_REVERB_SCHEME')),
            'cluster' => env('USIM_BROADCASTING_CLUSTER', env('PUSHER_APP_CLUSTER', 'mt1')),
            'auth_endpoint' => env('USIM_BROADCASTING_AUTH_ENDPOINT', '/broadcasting/auth'),
        ],
    ],

    /*
     |--------------------------------------------------------------------------
     | Transactional Mail Delivery (Sync vs Queue)
     |--------------------------------------------------------------------------
     | Controls whether USIM transactional mailables (OTP verification codes,
     | email-changed security notices) are dispatched synchronously or queued.
     | Set USIM_MAIL_QUEUE=true in production when a queue worker is running
     | (e.g. `php artisan queue:work --queue=emails,default`).
     */
    'mail' => [
        'queue' => (bool) env('USIM_MAIL_QUEUE', false),
        'queue_name' => env('USIM_MAIL_QUEUE_NAME', 'emails'),
        'connection' => env('USIM_MAIL_QUEUE_CONNECTION', null),
    ],

    /*
     |--------------------------------------------------------------------------
     | Permission-Change Notifications (Real-Time + Email)
     |--------------------------------------------------------------------------
     | Controls whether affected users receive instant Signal-then-Sync UI
     | notifications and/or email notices when their roles or permissions change.
     */
    'notifications' => [
        'permissions_changed' => [
            'realtime' => (bool) env('USIM_NOTIFY_PERMISSIONS_REALTIME', true),
            'email' => (bool) env('USIM_NOTIFY_PERMISSIONS_EMAIL', true),
        ],
    ],

    /*
     |--------------------------------------------------------------------------
     | Email Verification (OTP Code)
     |--------------------------------------------------------------------------
     | Configures inline email verification codes for Input components with
     | `verify(true)` (and YAML `verify: true`).
     */
    'email_verification' => [
        'code_length' => (int) env('USIM_EMAIL_VERIFICATION_CODE_LENGTH', 6),
        'expires_minutes' => (int) env('USIM_EMAIL_VERIFICATION_EXPIRES_MINUTES', 10),
        'resend_cooldown_seconds' => (int) env('USIM_EMAIL_VERIFICATION_RESEND_COOLDOWN', 60),
        'max_attempts' => (int) env('USIM_EMAIL_VERIFICATION_MAX_ATTEMPTS', 5),
        'verified_ttl_minutes' => (int) env('USIM_EMAIL_VERIFICATION_VERIFIED_TTL_MINUTES', 30),
    ],

    /*
     |--------------------------------------------------------------------------
     | User Invitations
     |--------------------------------------------------------------------------
     | Controls expiration of single-use invitation codes generated from UsersManager.
     */
    'invitations' => [
        'enabled' => (bool) env('USIM_INVITATIONS_ENABLED', true),
        'expires_hours' => (int) env('USIM_INVITATION_EXPIRES_HOURS', 48),
    ],

    /*
     |--------------------------------------------------------------------------
     | Headless Mode
     |--------------------------------------------------------------------------
     | Cuando está activado (true), USIM no sirve vistas HTML desde el catch-all
     | web. Todos los clientes deben consumir /api/ui directamente.
     | Útil para aplicaciones backend-driven que no necesitan renderer web.
     |
     | Por defecto: false (backward compatible)
     */
    'headless_mode' => env('USIM_HEADLESS_MODE', false),

    /*
     |--------------------------------------------------------------------------
     | USIM Layout Studio / In-App Design Overlay (local-only)
     |--------------------------------------------------------------------------
     | Controls the local visual designer overlay injected into USIM screens
     | when APP_ENV=local (toggle with the floating button or Alt+Shift+D) and
     | how code-jump links open your IDE.
     */
    'design' => [
        // null = auto (enabled only when APP_ENV=local). true/false to force (still restricted to local/testing).
        'overlay' => env('USIM_DESIGN_OVERLAY') === null ? null : filter_var(env('USIM_DESIGN_OVERLAY'), FILTER_VALIDATE_BOOLEAN),
        'editor' => env('USIM_EDITOR', 'vscode'),
        'editor_url_template' => env('USIM_EDITOR_URL_TEMPLATE'),
        'editor_path_map' => env('USIM_EDITOR_PATH_MAP'),   // "/container/path=/host/path,/a=/b"
        'editor_open_mode' => env('USIM_EDITOR_OPEN_MODE', 'auto'), // auto|url|cli
        'editor_cli' => env('USIM_EDITOR_CLI', 'code --goto {path}:{line}:{column}'),
        'editor_remote_cli' => env('USIM_EDITOR_REMOTE_CLI'),
    ],
];
