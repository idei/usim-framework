<?php

use App\Models\Device;
use App\Models\User;
use App\UI\Screens\About;
use App\UI\Screens\Demo\AddressForm;
use App\UI\Screens\Demo\DemoUi;
use App\UI\Screens\Demo\HelloWorld;
use App\UI\Screens\HolaContexto;
use App\UI\Screens\Home;
use App\UI\Screens\Registered;
use Idei\Usim\Layout\MainLayout;
use Idei\Usim\Layout\WorkbenchLayout;
use Idei\Usim\Screens\Admin\DevicesManager;
use Idei\Usim\Screens\Admin\LanguagesManager;
use Idei\Usim\Screens\Admin\RolesManager;
use Idei\Usim\Screens\Admin\TranslateManager;
use Idei\Usim\Screens\Admin\UnitsManager;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Screens\Device\KioskScreen;
use Idei\Usim\Screens\SidebarMenu;
use Idei\Usim\Screens\StatusBar;
use Idei\Usim\Screens\Units\MyUnitsManager;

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
    | Default Layout
    |--------------------------------------------------------------------------
    |
    | Clase de layout predeterminada para enmarcar las pantallas que declaran $layout = 'default'.
    | También acepta aliases cortos ('workbench', 'main').
    */
    'default_layout' => WorkbenchLayout::class,

    /*
    |--------------------------------------------------------------------------
    | Guest Layout
    |--------------------------------------------------------------------------
    |
    | Layout opcional para usuarios no autenticados (landing / auth).
    | Si es null, se usa siempre default_layout.
    */
    'guest_layout' => MainLayout::class,

    /*
    |--------------------------------------------------------------------------
    | Default Menu Screen
    |--------------------------------------------------------------------------
    |
    | Pantalla de menú predeterminada que se embebe en layouts de barra superior.
    */
    'default_menu_screen' => 'App\\UI\\Screens\\Menu',

    /*
    |--------------------------------------------------------------------------
    | Default Sidebar Menu Screen & Status Bar Screen
    |--------------------------------------------------------------------------
    |
    | Pantallas predeterminadas para los slots 'sidebar' y 'status_bar' en WorkbenchLayout.
    */
    'default_sidebar_menu_screen' => SidebarMenu::class,
    'default_status_bar_screen' => StatusBar::class,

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
        'user' => User::class,
        'device' => Device::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | User Identity & Username Policy
    |--------------------------------------------------------------------------
    |
    | Orthogonal identity configuration. Enabling `username` allows users to
    | identify themselves with a unique @username handle, log in with email or
    | username, and invite collaborators without exposing private emails.
    */
    'identity' => [
        'username' => [
            'enabled' => (bool) env('USIM_USERNAME_ENABLED', true),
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
    | Production collaborative configuration:
    | - Only `main` (system/root) and `general` (baseline operational unit)
    | - Direct registration into `general` with `member` role (no lobby)
    | - Self-managed units enabled (minimum 2 participants, invitation-based,
    |   unit-scoped custom roles & permissions, automatic admin succession)
    */
    'units' => [
        'predefined' => (bool) env('USIM_UNITS_PREDEFINED', false),
        'registration_mode' => env('USIM_REGISTRATION_MODE', 'direct'),
        'default_unit' => env('USIM_DEFAULT_UNIT', 'general'),
        'default_direct_role' => env('USIM_DEFAULT_DIRECT_ROLE', 'member'),
        'self_managed' => [
            'enabled' => (bool) env('USIM_SELF_MANAGED_UNITS_ENABLED', true),
            'min_members' => (int) env('USIM_SELF_MANAGED_UNITS_MIN_MEMBERS', 2),
            'creator_role' => 'admin',
            'default_member_role' => 'member',
            'membership_policy' => env('USIM_UNIT_MEMBERSHIP_POLICY', 'invitation'),
            'invitation_expires_hours' => (int) env('USIM_UNIT_INVITATION_EXPIRES_HOURS', 168),
            'allow_admin_delegation' => true,
            'allow_custom_roles' => true,
            'default_icon' => 'users',
            'assignable_permissions' => [
                'home.access',
                'demo.*',
            ],
        ],
        'structure' => [
            'main' => [
                'parent' => null,
                'type' => 'system',
                'default_translations' => [
                    'en' => ['display_name' => 'Initial', 'description' => 'Default system unit.'],
                    'es' => ['display_name' => 'Inicial', 'description' => 'Unidad base del sistema.'],
                ],
            ],
            'general' => [
                'parent' => 'main',
                'type' => 'department',
                'icon' => 'globe',
                'default_translations' => [
                    'en' => ['display_name' => 'General', 'description' => 'General operational unit for all users.'],
                    'es' => ['display_name' => 'General', 'description' => 'Unidad operativa general para todos los usuarios.'],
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
    'devices' => [],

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
                'admin.devices_manager.access',
                'admin.roles_manager.access',
                'admin.units_manager.access',
                'admin.languages_manager.access',
                'manage.roles',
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
                'admin.devices_manager.access',
                'admin.admin_device_pairing.access',
                'admin.edit_user.access',
                'device.edit_device.access',
                'device.link.access',
            ],
        ],
        'translator' => [
            'default_translations' => [
                'en' => ['display_name' => 'Translator', 'description' => 'User responsible for managing translations.'],
                'es' => ['display_name' => 'Traductor', 'description' => 'Usuario responsable de gestionar las traducciones.'],
            ],
            'priority' => 3,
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
            'priority' => 4,
            'home_screen' => Home::class,
            'permissions' => [
                'home.access',
                'units.my_units_manager.access',
            ],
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
    | Icons Registry
    |--------------------------------------------------------------------------
    |
    | Directorios públicos (en orden de prioridad) donde el cliente web busca
    | íconos SVG o PNG referenciados por nombre. Los íconos propios de la app
    | en public/images/icons sobrescriben la biblioteca estándar publicada
    | mediante `php artisan vendor:publish --tag=usim-icons`.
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
    | Configuración del autodescubrimiento de pantallas y grupos por carpeta.
    | Los grupos solo se muestran si el usuario tiene permiso para al menos
    | una Screen dentro de ellos.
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
            'Units' => [
                'label' => 'screens.units.my_units_manager.menu_label',
                'icon' => 'users',
                'order' => 15,
                'collapse_single' => true,
            ],
            'Catalog' => [
                'label' => 'screens.menu.groups.catalog',
                'icon' => 'layout-grid',
                'order' => 20,
            ],
            'Admin' => [
                'label' => 'screens.menu.groups.admin',
                'icon' => 'shield',
                'order' => 80,
                'items_order' => [
                    UsersManager::class,
                    DevicesManager::class,
                    RolesManager::class,
                    UnitsManager::class,
                    LanguagesManager::class,
                    TranslateManager::class,
                ],
            ],
            'Demo' => [
                'label' => 'screens.menu.items.demos',
                'icon' => '🎮',
                'order' => 90,
            ],
        ],
        'screens' => [
            Home::class => [
                'order' => 0,
                'icon' => 'home',
            ],
            MyUnitsManager::class => [
                'order' => 15,
                'icon' => 'users',
            ],
            About::class => [
                'order' => 999,
                'icon' => 'info',
                'modal' => true,
            ],
            Registered::class => [
                'visible' => false,
            ],
            HolaContexto::class => [
                'visible' => false,
            ],
            AddressForm::class => [
                'visible' => false,
            ],
            DemoUi::class => [
                'visible' => false,
            ],
            HelloWorld::class => [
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
     | Habilita notificaciones opcionales de tópicos en tiempo real entre usuarios
     | o sesiones vía Laravel Broadcasting (ej. Laravel Reverb) siguiendo el
     | patrón Signal-then-Sync.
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
];
