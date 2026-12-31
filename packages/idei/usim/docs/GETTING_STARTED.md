# 🚀 Getting Started con USIM Framework

Esta guía te lleva paso a paso desde una aplicación **Laravel limpia** hasta una aplicación **Server-Driven UI (SPA)** completa con autenticación, unidades organizacionales, control de acceso, internacionalización y suite administrativa lista para usar, **con o sin base de datos SQL**.

---

## 1. Requisitos previos

| Dependencia | Versión |
|---|---|
| PHP | `~8.5.0` (8.5.x; por el momento no 8.6.x) |
| Laravel | `13.x` |
| Composer | `2.x` |

---

## 2. Instalación rápida (Modo Estándar con Eloquent)

En una aplicación Laravel recién creada, solo necesitas **3 pasos**:

```bash
# 1. Crear un proyecto USIM completo con Laravel 13+ y PHP 8.5.x (recomendado)
composer create-project idei/usim-project Project
cd Project

# (Alternativa en una app Laravel 13+ existente)
# composer require idei/usim

# 2. Ejecutar el instalador (interactivo: permite elegir modo sin grupos / institucional / colaborativo, aprobación, devices, i18n, invitaciones, @username, roles y permisos)
php artisan usim:install

# App simple sin grupos visibles (unidad implícita `main`, Spatie mantiene `teams=true`), sin devices ni i18n admin
php artisan usim:install --user-mode=none --without-approval --without-devices --without-i18n-management --without-invitations

# O lanzar el Instalador Web visual (local-only) con diagrama vivo de Actores, Devices y Casos de Uso
php artisan usim:install --web

# O directamente con preset colaborativo (unidad general + unidades por invitación + @username)
php artisan usim:install --user-mode=collaborative --with-username --membership-policy=invitation
```

*(Asegúrate antes del paso 3 de que la conexión de base de datos en `.env` sea accesible; en instalaciones nuevas de Laravel con SQLite ya viene lista).*

### ¿Qué hace `php artisan usim:install` por ti?

1. **Publica configuración, assets e íconos**: crea `config/usim.php` (con las unidades obligatorias de sistema `main`, `lobby` y una unidad genérica `general`), publica y configura `config/permission.php` con soporte de unidades (`teams => true`, `team_foreign_key => 'usim_unit_id'`), y publica JS/CSS y los **83 íconos SVG estándar** en `public/vendor/idei/usim/icons/` (usa `--skip-icons` si deseás omitir la publicación de íconos).
2. **Instala únicamente las pantallas de entrada de tu app**: `Home` (una guía interactiva de arranque construida con componentes nativos de USIM) y `Menu`. Desde **`v4.8.0`–`v4.9.0`**, toda la suite **Auth** (`Login`, `Register`, `Profile`, `ForgotPassword`, `ResetPassword`, `LegalTerms`, `ChangeEmailDialog`, `ChangePasswordDialog`) y la pantalla declarativa de espera **`Registered`** (`Idei\Usim\Screens\Registered` + `registered.layout.yaml`, habilitada solo cuando existe aprobación manual de registro) se sirven en modo **Vendor-First** directamente desde `vendor/idei/usim` (igual que `Admin/*`, `Units/*`, `Device/*`, `WorkbenchLayout`, `MainLayout` y `usim::emails.*`), y pueden extenderse bajo demanda mediante herencia con `php artisan usim:extend auth[:<screen>]` (incluye `auth:registered`) / `screen:<RelativePath> [--with-service]` o el botón **`✨ Extend in App`** en Studio / Architecture Map.
3. **Equipa `app/Models/User.php` de forma quirúrgica (sin clonar métodos)**: añade el trait `Idei\Usim\Models\Concerns\InteractsWithUsim` y las interfaces de actor (`UsimUserInterface`, `AuthorizableActorInterface`, `CanResetPassword`).
   - Gracias al hook de ciclo de vida `initializeInteractsWithUsim()`, los campos `username`, `profile_image`, `terms_accepted_at` y `email_verified_at`, sus `casts`, las notificaciones y las relaciones (`usimUnits()`, `globalRoles()`, `HasRoles`, `HasApiTokens`) se inyectan dinámicamente desde el paquete. Tu modelo `User` permanece limpio para que agregues tus propios atributos y relaciones de dominio.
   - La verificación de email funciona inline mediante códigos OTP (`Input::verify(true)` + `Button::requiresVerification(true)` sobre eventos `/api/ui-event`) y el alta administrativa desde `UsersManager` utiliza códigos de invitación de un solo uso (`usim_user_invitations`).
   - En `v4.1.0+`, puedes activar de forma ortogonal `@username` (`identity.username`) —funciona incluso sin unidades— y elegir entre ingreso institucional (`lobby`) o directo a `general` con unidades autogestionadas RBAC (`units.self_managed`). Consulta [IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md](IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md).
4. **Ejecuta las migraciones modulares directo desde `vendor/`**: no copia decenas de migraciones a `database/migrations/`; ejecuta `php artisan migrate` cargando desde `vendor/idei/usim/database/migrations/` solo los módulos cuyos repositorios usen `eloquent`.
5. **Configura `root` y sincroniza catálogos iniciales**: solicita (o genera en `--no-interaction`) las credenciales del superusuario `root` en `.env` (`ROOT_FIRST_NAME`, `ROOT_LAST_NAME`, `ROOT_USERNAME`, `ROOT_EMAIL` y `ROOT_PASSWORD`), sincroniza permisos, roles, unidades e idiomas, y genera el manifiesto de pantallas con `php artisan usim:discover`.

> **Instalador Web visual (`php artisan usim:install --web`, mejorado en `v5.4.1`–`v5.4.2`):** abre `/_usim/install` (con servidor local temporal automático o acoplado a tu servidor local activo) y ejecuta `php artisan usim:install` en un subproceso CLI real (`runningInConsole() === true`) transmitiendo cada paso en tiempo real tanto en tu terminal como en el panel **Execution Output** del navegador. Antes de instalar, permite revisar o personalizar nombre, apellido, `@username`, email y contraseña del usuario `root` —o dejar los valores por defecto (autogenerando una contraseña segura de 16 caracteres si aún no existe)—, elegir el driver de correo local (**Mailpit** `127.0.0.1:1025` o **`MAIL_MAILER=log`** sin dependencias externas), activar `--force` y volver a ejecutar la instalación completa en modo Day-2 (**⚙ Run Full Install**). Al finalizar, muestra una tarjeta de **Next Steps** adaptada a tu sistema operativo (aviso de descarga automática de RoadRunner en el primer arranque, estado de Mailpit y comando exacto de inicio) junto al botón **✅ Finish & Stop Installer** para apagar el servidor temporal y devolverte el prompt listo para arrancar la app.

### Levantar el entorno de desarrollo

```bash
./usim.sh
# En Windows PowerShell:
# .\usim.ps1
```

Abre `http://localhost:8000` e inicia sesión con las credenciales `ROOT_EMAIL` / `ROOT_PASSWORD` configuradas en tu `.env`.

---

## 3. Perfiles de Configuración de Aplicaciones Soportados (`v4.4.0+`)

USIM mantiene **siempre al menos una unidad interna (`main`)** con `permission.teams = true` en `config/permission.php`. Eso significa que puedes empezar con una aplicación simple **sin unidades visibles** y activar unidades fijas o grupos autogestionados en el futuro **sin migrar el esquema de base de datos**.

Además, cada módulo opcional cuenta con su interruptor declarativo en `config/usim.php`, protegido por **`Screen::isFeatureEnabled()`**: cuando un módulo está deshabilitado desaparece automáticamente de todos los menús **y bloquea cualquier acceso por URL/API directa con `404` (incluso para `root`)**.

| Perfil de aplicación | `'units'` en `config/usim.php` | `devices_enabled` | `i18n.management_enabled` | `invitations.enabled` | Roles típicos |
|---|---|---|---|---|---|
| **1. App simple / SaaS abierto** *(sin unidades visibles)* | Omitido *(o `['enabled' => false]`)* | `false` | `false` | `false` | `root`, `admin`, `user` |
| **2. App multi-rol con invitaciones** *(sin unidades visibles)* | Omitido *(o `['enabled' => false]`)* | `false` | `false` | `true` | `root`, `editor`, `moderator`, `user` |
| **3. Institucional con unidades fijas** *(solo config + lobby o directo)* | `enabled: true`, `predefined: true`, `allow_admin_management: false` | Opcional | Opcional | `true` | `root`, `admin`, `member`, `registered` |
| **4. Colaborativa autogestionada RBAC** *(`MyUnitsManager`)* | `enabled: true`, `predefined: false`, `registration_mode: 'direct'`, `self_managed.enabled: true` | `false` | Opcional | Opcional | `root`, `admin`, `member` + roles propios por unidad |
| **5. IoT / Kiosk / Multi-idioma / Zero-SQL** | Cualquiera de los anteriores | `true` | `true` | `true` | + `translator`, `smart_tv`, `sensor` (`guard: device`) |

### Recetas listas para copiar en `config/usim.php`

#### Receta 1 — App simple / showcase abierta (single-unit implícita `main`, roles `root`, `admin` y `user`)

Ideal para portales públicos, SaaS B2C o demos donde `root` queda reservado a infraestructura, `admin` permite delegar la gestión de usuarios y roles desde la UI (sin poder modificar ni eliminar a `root`), y el idioma `EN`/`ES` se elige en la barra sin pantallas de administración de traducciones:

```php
// Omitir la clave 'units' activa automáticamente el modo single-unit implícito (solo 'main').
'identity' => [
    'username' => ['enabled' => true, 'required' => true, 'allow_login' => true, 'min_length' => 5],
    'password' => ['min_length' => 8],
],
'users' => [
    'root' => [
        'first_name' => env('ROOT_FIRST_NAME', 'Root'),
        'last_name' => env('ROOT_LAST_NAME', 'User'),
        'username' => env('ROOT_USERNAME', 'root'),
        'email' => env('ROOT_EMAIL', 'root@example.com'),
        'password' => env('ROOT_PASSWORD', 'CHANGE_ME'),
        'roles' => ['root'],
    ],
],
'devices_enabled' => false,
'devices' => [],
'roles' => [
    'root' => [
        'priority' => 1,
        'home_screen' => \Idei\Usim\Screens\Admin\UsersManager::class,
        'permissions' => ['admin.users_manager.access', 'admin.roles_manager.access', 'manage.roles'],
    ],
    'admin' => [
        'priority' => 2,
        'home_screen' => \Idei\Usim\Screens\Admin\UsersManager::class,
        'permissions' => ['admin.users_manager.access'],
    ],
    'developer' => [
        'priority' => 3,
        'home_screen' => \App\UI\Screens\Home::class,
        'permissions' => ['home.access', 'debug'],
    ],
    'user' => [
        'priority' => 4,
        'home_screen' => \App\UI\Screens\Home::class,
        'permissions' => ['home.access'],
    ],
],
'default_registering_role' => 'user',
'i18n' => [
    'management_enabled' => false, // Oculta y bloquea (404) LanguagesManager y TranslateManager
    'default_locale' => 'es',
    'fallback_locale' => 'en',
    'languages' => [
        ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'active' => true],
        ['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'active' => true],
    ],
],
'invitations' => [
    'enabled' => false, // Oculta "+ Invite" en UsersManager y "Have an invitation code?" en Register
    'expires_hours' => 48,
],
```

#### Receta 2 — App sin unidades pero con roles diferenciados e invitaciones de alta

Perfecta para blogs corporativos, portales editoriales o sistemas internos planos donde el admin invita editores/moderadores por código de un solo uso:

```php
// Sin bloque 'units' (todo opera sobre la unidad implícita 'main')
'devices_enabled' => false,
'invitations' => [
    'enabled' => true, // "+ Invite" visible en UsersManager para invitar con rol 'editor' o 'moderator'
    'expires_hours' => 48,
],
'roles' => [
    'root' => ['priority' => 1, 'home_screen' => \Idei\Usim\Screens\Admin\UsersManager::class, 'permissions' => ['admin.users_manager.access', 'admin.roles_manager.access', 'manage.roles']],
    'editor' => ['priority' => 2, 'home_screen' => \App\UI\Screens\Home::class, 'permissions' => ['home.access', 'articles.manage']],
    'user' => ['priority' => 3, 'home_screen' => \App\UI\Screens\Home::class, 'permissions' => ['home.access']],
],
'default_registering_role' => 'user',
```

#### Receta 3 — Organización con unidades fijas (solo por config) + Lobby de aprobación

Las áreas/departamentos están fijos en `config/usim.php` y nadie puede crear ni editar unidades desde la UI (`allow_admin_management => false` bloquea `UnitsManager` con `404`):

```php
'units' => [
    'enabled' => true,
    'predefined' => true,
    'allow_admin_management' => false, // Unidades estrictamente fijas desde config/usim.php
    'registration_mode' => 'lobby',    // Nuevos usuarios esperan aprobación en 'lobby' con rol 'registered'
    'self_managed' => ['enabled' => false],
    'structure' => [
        'main' => ['parent' => null, 'type' => 'system'],
        'lobby' => ['type' => 'system'],
        'mesa_entradas' => ['parent' => 'main', 'type' => 'department'],
        'contable' => ['parent' => 'main', 'type' => 'department'],
    ],
],
'default_registering_role' => 'registered',
```

*(Si prefieres que los usuarios entren directo a una unidad fija sin sala de espera, cambia `'registration_mode' => 'direct'`, `'default_unit' => 'mesa_entradas'` y `'default_direct_role' => 'member'`.)*

#### Receta 4 — Plataforma colaborativa con unidades autogestionadas RBAC (`MyUnitsManager`)

Todos entran directo a `general` y pueden crear sus propias unidades con roles/permisos locales acotados por unidad, invitaciones por `@username` y sucesión automática de administrador:

```php
'identity' => [
    'username' => ['enabled' => true, 'required' => true, 'allow_login' => true, 'min_length' => 5],
],
'units' => [
    'enabled' => true,
    'predefined' => false,
    'allow_admin_management' => true,
    'registration_mode' => 'direct',
    'default_unit' => 'general',
    'default_direct_role' => 'member',
    'self_managed' => [
        'enabled' => true,
        'min_members' => 2,
        'membership_policy' => 'invitation', // 'invitation' | 'direct'
        'allow_admin_delegation' => true,
        'allow_custom_roles' => true,
        'assignable_permissions' => ['home.access', 'expedientes.*'],
    ],
    'structure' => [
        'main' => ['parent' => null, 'type' => 'system'],
        'general' => ['parent' => 'main', 'type' => 'department', 'icon' => 'globe'],
    ],
],
```

#### Receta 5 — App con dispositivos físicos / Kiosk IoT y gestión de traducciones en vivo

Activa pantallas de cartelería digital (`KioskScreen`), emparejamiento por PIN (`DevicesManager` + `DevicePairingScreen`) y traducción en caliente desde el panel (`LanguagesManager` + `TranslateManager`):

```php
'devices_enabled' => true,
'devices' => [
    'tv-recepcion' => [
        'name' => 'TV Recepción',
        'specs' => ['aspect_ratio' => '16:9', 'has_sound' => true, 'interactive' => false],
        'unit_roles' => ['general' => ['smart_tv']],
    ],
],
'i18n' => [
    'management_enabled' => true,
    'default_locale' => 'es',
    'fallback_locale' => 'en',
    'languages' => [
        ['code' => 'en', 'name' => 'English', 'native_name' => 'English', 'active' => true],
        ['code' => 'es', 'name' => 'Spanish', 'native_name' => 'Español', 'active' => true],
    ],
],
```

> Tras cambiar cualquiera de estos perfiles en `config/usim.php`, ejecuta siempre `php artisan config:clear && php artisan usim:sync`.

---

## 4. Suite Administrativa Vendor-First (Zero-Copy)

Todas las pantallas administrativas del framework se sirven **nativamente desde `vendor/idei/usim`** sin copiar código a `app/`:

| Pantalla | Clase en el paquete | Ruta SPA | Permiso / Feature Flag requerido |
|---|---|---|---|
| Usuarios | `Idei\Usim\Screens\Admin\UsersManager` | `/admin/users-manager` | `admin.users_manager.access` *(identidad de solo lectura; `+ Invite` controlado por `invitations.enabled`)* |
| Dispositivos | `Idei\Usim\Screens\Admin\DevicesManager` | `/admin/devices-manager` | `admin.devices_manager.access` + `devices_enabled` |
| Vinculación PIN | `Idei\Usim\Screens\Admin\AdminDevicePairingScreen` | `/admin/admin-device-pairing-screen` | `admin.admin_device_pairing_screen.access` + `devices_enabled` |
| Roles y Permisos | `Idei\Usim\Screens\Admin\RolesManager` | `/admin/roles-manager` | `admin.roles_manager.access` |
| Unidades | `Idei\Usim\Screens\Admin\UnitsManager` | `/admin/units-manager` | `admin.units_manager.access` + `units.enabled && units.allow_admin_management` |
| Idiomas | `Idei\Usim\Screens\Admin\LanguagesManager` | `/admin/languages-manager` | `admin.languages_manager.access` + `i18n.management_enabled` |
| Traducciones | `Idei\Usim\Screens\Admin\TranslateManager` | `/admin/translate-manager` | `admin.translate_manager.access` + `i18n.management_enabled` |
| Mis Unidades (Autogestión) | `Idei\Usim\Screens\Units\MyUnitsManager` | `/units/my-units-manager` | Autenticado + `units.enabled && units.self_managed.enabled` |
| Vinculación TV/Kiosk | `Idei\Usim\Screens\Device\DevicePairingScreen` | `/device/device-pairing-screen` | Público + `devices_enabled` |
| Pantalla Kiosk | `Idei\Usim\Screens\Device\KioskScreen` | `/device/kiosk-screen` | `device.kiosk_screen.access` (guard `device`) + `devices_enabled` |

> **Override por convención:** Si en algún proyecto necesitas personalizar cualquiera de estas pantallas, basta con crear la clase homónima en tu aplicación (por ejemplo `App\UI\Screens\Admin\UsersManager`) y ejecutar `php artisan usim:discover`. `ScreenRootRegistry` prioriza automáticamente el namespace `App\UI\Screens` sobre `Idei\Usim\Screens`.

---

## 5. Arquitectura Hexagonal: Drivers `eloquent`, `file`, `memory` o Propios

USIM desacopla sus 10 agregados internos detrás de contratos puros en `Idei\Usim\Contracts\Repositories\*` que intercambian registros POPO inmutables (`Idei\Usim\DTOs\Persistence\*`):

| Dominio | Puerto (`Idei\Usim\Contracts\Repositories\*`) | Variable `.env` | Drivers incluidos |
|---|---|---|---|
| Idiomas | `LanguageRepositoryInterface` | `USIM_LANGUAGES_REPOSITORY` | `eloquent`, `file`, `memory` |
| Traducciones | `TranslationRepositoryInterface` | `USIM_TRANSLATIONS_REPOSITORY` | `eloquent`, `file`, `memory` |
| Unidades | `UnitRepositoryInterface` | `USIM_UNITS_REPOSITORY` | `eloquent`, `file`, `memory` |
| Invitaciones de Unidad | `UnitInvitationRepositoryInterface` | `USIM_UNIT_INVITATIONS_REPOSITORY` | `eloquent`, `file`, `memory` |
| Permisos | `PermissionRepositoryInterface` | `USIM_PERMISSIONS_REPOSITORY` | `eloquent`, `file`, `memory` |
| Roles | `RoleRepositoryInterface` | `USIM_ROLES_REPOSITORY` | `eloquent`, `file`, `memory` |
| Usuarios | `UserRepositoryInterface` | `USIM_USERS_REPOSITORY` | `eloquent`, `file`, `memory` |
| Invitaciones de Usuario | `UserInvitationRepositoryInterface` | `USIM_INVITATIONS_REPOSITORY` | `eloquent`, `file`, `memory` |
| Dispositivos | `DeviceRepositoryInterface` | `USIM_DEVICES_REPOSITORY` | `eloquent`, `file`, `memory` |
| Jobs asíncronos | `JobRepositoryInterface` | `USIM_JOBS_REPOSITORY` | `eloquent`, `file`, `memory` |

### Instalar o ejecutar USIM sin base de datos SQL (o en modo híbrido)

Antes de ejecutar `php artisan usim:install`, define en tu `.env` los drivers deseados:

```dotenv
# Ejemplo 100% basado en archivos JSON/PHP (cero tablas SQL de USIM)
USIM_LANGUAGES_REPOSITORY=file
USIM_TRANSLATIONS_REPOSITORY=file
USIM_UNITS_REPOSITORY=file
USIM_PERMISSIONS_REPOSITORY=file
USIM_ROLES_REPOSITORY=file
USIM_USERS_REPOSITORY=file
USIM_DEVICES_REPOSITORY=file
USIM_JOBS_REPOSITORY=file
```

O bien un **modo híbrido** muy habitual (usuarios y roles en SQL, traducciones e idiomas versionados en Git como archivos PHP/JSON):

```dotenv
USIM_LANGUAGES_REPOSITORY=file
USIM_TRANSLATIONS_REPOSITORY=file
```

Luego ejecuta normalmente:

```bash
php artisan usim:install
```

`PackageMigrationPathResolver` registrará **únicamente** las migraciones SQL de los dominios que usen `eloquent` (y si `users` no usa `eloquent`, ni siquiera modificará `app/Models/User.php`).

### Conectar tu propio ORM o API externa

En `config/usim.php`, reemplaza el string `'eloquent'` por el `::class` de tu adaptador:

```php
'repositories' => [
    'users' => \App\Persistence\LdapUserRepository::class,
    'translations' => 'file',
    // ...
],
```

---

## 6. Crear tu primera funcionalidad de negocio

Una vez instalado USIM, puedes generar pantallas declarativas o módulos CRUD Master-Detail completos en segundos:

```bash
# A) Pantalla declarativa con WorkbenchLayout, slots, refresco al foco, i18n y test Pest
php artisan usim:screen Dashboard/MetricsOverview \
  --layout=workbench \
  --slots=top_bar,right_panel \
  --visibility=authenticated \
  --on-focus --topics=crud.product \
  --i18n --test --discover

# A2) Pantalla tipo tablero/kiosk con polling automático (--poll en segundos)
php artisan usim:screen Sales/LiveBoard --poll=10 --i18n --discover

# B) Módulo Master-Detail CRUD completo sin base de datos (prototipado JSON; ya incluye refresco y sync por tópicos)
php artisan usim:crud Catalog/ProductManager \
  --with-stack=json \
  --fields="image:image_1_1?,sku:string,name:string,price:float,active:bool" \
  --discover

# C) Módulo Master-Detail CRUD conectado a un modelo Eloquent existente (con polling opcional cada 15s)
php artisan usim:crud --model=Product --poll=15 --discover

# C2) Jobs asíncronos con estado inline (CRUD, Chatbot IA, tareas Laravel 13 AI) y email opt-in
php artisan usim:crud Editorial/BlogManager --model=Blog --list=table --jobs --discover
php artisan usim:screen Support/AiChat --jobs --i18n --test --discover
php artisan usim:jobs Editorial/BlogManager --job=GenerateBlogCoverJob --ai --test
php artisan usim:jobs --undo

# C3) Evolución Día 2 de campos (`usim:field`, v4.5.0+), extensión 1:1 unificada (`usim:extend`, v4.5.0+–v4.10.0+), Diseñador Visual In-App (`usim:design`, v4.6.0–v4.7.0+) y Architecture Map (`/design`, v4.7.0+)
php artisan usim:field list Catalog/ProductManager
php artisan usim:field add Catalog/ProductManager "barcode:string?,weight:float?" --after=sku --migration
php artisan usim:field add Catalog/ProductManager "featured:bool" --before=active --dry-run
php artisan usim:field remove Catalog/ProductManager legacy_code --dry-run
php artisan usim:field --undo

# Extensión 1:1 de usuarios (v4.10.0+): modificadores de longitud/restricción + cableado a Register y UsersManager + UIRequest + tests OTP
php artisan usim:extend user \
  --fields="cuil:string(13):unique,birth_date:date?" \
  --on-register="cuil" \
  --in-users-manager="cuil:readonly" \
  --with-request --test --discover
php artisan usim:field add Account/PersonalData "nationality:string?" --after=birth_date --migration
php artisan usim:extend auth:register --profile-fields="cuil" --test --discover
php artisan usim:extend admin:users-manager --profile-fields="cuil:readonly" --discover
php artisan usim:extend --undo

php artisan usim:design --list
php artisan usim:design Auth/Login --no-open
php artisan usim:design Orders/OrderSummary --new --type=workspace --visibility=authenticated --request --i18n
php artisan usim:design login --no-open --no-serve
php artisan usim:design --undo
# En la app real (APP_ENV=local):
#   - Pulsa `⚡ Design` (o `Alt+Shift+D`) para editar cualquier Screen en vivo (In-App Overlay)
#   - Abre `http://localhost:8000/design` para el USIM Architecture Map completo (guardado en `usim-map.yaml`)

# D) Explorar ejemplos (--help), asistente interactivo con comando reproducible (--show-command) o deshacer (--undo)
php artisan usim:screen --help
php artisan usim:screen --show-command --dry-run
php artisan usim:screen --undo
php artisan usim:crud --help
php artisan usim:crud --show-command --dry-run
php artisan usim:crud --undo
```

Cada vez que agregues nuevas clases `Screen` manualmente o modifiques `config/usim.php` (roles, permisos, unidades, usuarios o dispositivos semilla), sincroniza con:

```bash
php artisan usim:discover
php artisan usim:sync
```

### Evolución Día 2 (`usim:field`) y Extensión de Usuarios (`usim:extend`, `v4.5.0+`–`v4.10.0+`)

- **Agregar o quitar campos en módulos existentes sin olvidar ningún archivo (`usim:field`)**:
  - `php artisan usim:field add <Screen> "<campos>" [--after=<campo>|--before=<campo>] [--migration] [--dry-run]` actualiza sincronizadamente `.layout.yaml`, `Screen.php`, `DTO`, `UIRequest`, `Repository`, `Model` (`$fillable`/`casts`), migración aditiva (`->after(...)`) y diccionarios `lang/{en,es}`.
  - `php artisan usim:field remove <Screen> <campos> [--migration] [--dry-run]` limpia el campo en todo el stack y solo genera migración `dropColumn` si se solicita explícitamente `--migration`.
  - `php artisan usim:field list <Screen>` muestra los campos actuales detectados; `php artisan usim:field --undo` revierte atómicamente la última operación.
- **Extender `User` con datos de negocio/personales sin ensuciar la tabla `users` (`usim:extend user`, `v4.10.0+`)**:
  - Soporta modificadores en `--fields` (`string(13):unique`, `:index`), `--with-request` (`UpdatePersonalDataRequest` con `Rule::unique(...)->ignore(Auth::id(), 'user_id')`), `--on-register="cuil"` (override LSP-safe de `Auth/Register`, `RegisterRequest`, i18n parcial y test OTP con `verifyEmail()`), e `--in-users-manager="cuil:readonly"` (extensión Vendor-First `UserDetailExtensionInterface` + búsqueda integrada en `UsersManager`), todo reversible con un solo `usim:extend --undo`.
  - En Día 2 puedes cablear campos existentes hacia las otras superficies con `php artisan usim:extend auth:register --profile-fields="cuil" --test --discover` y `php artisan usim:extend admin:users-manager --profile-fields="cuil:readonly" --discover`. Ver **[USER_EXTENSION_AI_REFERENCE.md](USER_EXTENSION_AI_REFERENCE.md)**.
- **Diseñador visual local de layouts (`php artisan usim:design` + In-App Overlay, `v4.6.0`–`v4.7.0+`)**:
  - **Modo In-App Overlay (recomendado en `APP_ENV=local`)**: haz clic en el botón flotante **`⚡ Design`** o pulsa **`Alt+Shift+D`** sobre cualquier pantalla real (incluidos modales abiertos) para editar su `.layout.yaml` en un drawer lateral redimensionable con **Paleta arrastrable, Outline, Inspector, Undo/Redo, Diff & Save** y **rollback LIFO** (`php artisan usim:design --undo`).
  - **Saltos directos al código y edición de textos `lang/`**: haz **doble clic** en un botón/campo para saltar al handler `onXxx()` (creándolo si falta), propiedad PHP o línea `.layout.yaml` en VS Code (con autodetección automática de CLI remota en devcontainers / Remote-SSH / WSL vía `USIM_EDITOR_OPEN_MODE=auto`); presiona **`F2`** (o usa el Inspector) para editar claves `lang/{locale}/` en vivo sin tocar la BD.
  - **Crear pantallas nuevas desde el diseñador**: ejecuta `php artisan usim:design Orders/OrderSummary --new` (reutiliza `--type`, `--visibility`, `--request`, `--i18n`, `--dry-run`) o usa el botón **`+ New`** dentro del Studio/Overlay.
  - **Modo standalone**: `php artisan usim:design [Screen]` arranca automáticamente un `php artisan serve` temporal si el puerto local no está escuchando (usa `--no-serve` para desactivarlo). Ver [USIM_DESIGN_STUDIO_GUIDE.md](USIM_DESIGN_STUDIO_GUIDE.md).
- **USIM Architecture Map (`GET /design`, `v4.7.0`–`v4.8.0+`)**:
  - Abre **`http://localhost:8000/design`** (solo `local`/`testing`) para explorar el mapa arquitectónico en **4 perspectivas**: **`Layered`** *(por defecto: 5 capas estrictas × Swimlanes horizontales por Feature)*, **`User Flow`** *(navegación y modales)*, **`Slice`** *(cadena end-to-end aislada con riel de DTOs/Providers)* y **`Free`** *(canvas manual 2D con `usim-map.yaml`)*.
  - **Limpio y preciso desde el primer clic**: rutas ortogonales, **foco transitivo upstream/downstream** en hover y selección (sin perder la selección al arrastrar), badges de contratos (`📦 N DTOs`, `🔌 N DI`), detección clicable de **`layer skips`**, clasificación estricta solo de subclases concretas de `Screen`, selector **Vendor** (`Hidden` / **`Referenced`** / `All`), paquetes UML y filtro **`Testing`** oculto por defecto.
  - **Persistencia y acciones**: guarda posiciones 2D, preferencias `view`, estado `groups`, etiquetas y aristas/stores manuales en **`usim-map.yaml`** en la raíz; **doble clic en una Screen** abre el Designer integrado, **doble clic en un Service/método** salta a VS Code; la paleta incluye **`🧬 Extend Feature`** (extensible vía `config('usim.extend.targets')`) y el Inspector ofrece **`✨ Extend in App`** para screens vendor. Ver [USIM_ARCHITECTURE_MAP_GUIDE.md](USIM_ARCHITECTURE_MAP_GUIDE.md).

### Actualización automática y Tiempo Real (*Vendor-First*)

- **Correos transaccionales en cola (`v4.5.0+`)**: los códigos OTP (`EmailVerificationCodeMail`), alertas de cambio de email (`EmailChangedNoticeMail`), avisos de cambio de permisos (`UserPermissionsChangedMail`, controlable vía `USIM_NOTIFY_PERMISSIONS_EMAIL`) y enlaces de recuperación (`ResetPasswordNotification`) pueden enviarse en segundo plano activando `USIM_MAIL_QUEUE=true` y `USIM_MAIL_QUEUE_NAME=emails` en `.env` junto a un worker (`php artisan queue:work --queue=emails,default --tries=3`), preservando automáticamente el idioma activo del usuario.
- **Sin infraestructura extra:** Los CRUDs generados con `usim:crud` sincronizan automáticamente otras pantallas abiertas en la misma pestaña (`UsimEvent('topic_changed')`) y en pestañas hermanas del navegador (`BroadcastChannel('usim:topics')`), revalidan al recuperar foco (`on_focus: true`) y protegen formularios en edición (`editing`) frente a refrescos automáticos.
- **Tiempo real multiusuario opcional (Laravel Reverb):** Si deseas push instantáneo entre usuarios distintos (incluyendo cambios de permisos en vivo en `StatusBar`/`SidebarMenu`, controlable vía `USIM_NOTIFY_PERMISSIONS_REALTIME`), instala `laravel/reverb` (si no viene ya en tu plantilla `usim-project`) y activa `USIM_BROADCASTING_ENABLED=true` + `BROADCAST_CONNECTION=reverb` en `.env`. `UsimServiceProvider` registra automáticamente `/broadcasting/auth` y autoriza `usim.topics.{topic}` (restringiendo los canales `user_{id}_*` exclusivamente al usuario dueño) sin requerir archivos extra en `routes/` ni `config/`. Consulta [LIVE_REFRESH_AND_REALTIME_GUIDE.md](LIVE_REFRESH_AND_REALTIME_GUIDE.md).

---

## 7. Próximos pasos recomendados

- **[IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md](IDENTITY_AND_SELF_MANAGED_UNITS_GUIDE.md)** — Identidad `@username` ortogonal, modo colaborativo vs. institucional (`lobby` vs `direct`), unidades autogestionadas RBAC (`MyUnitsManager`), roles por unidad, invitaciones, sucesión automática y selector híbrido.
- **[MASTER_DETAIL_CRUD_GUIDE.md](MASTER_DETAIL_CRUD_GUIDE.md)** — Tutoriales paso a paso de `usim:crud` y `usim:dto` (`1:N`, `M:N`, `Uploader`, `RichText`, `BackedEnum`).
- **[LIVE_REFRESH_AND_REALTIME_GUIDE.md](LIVE_REFRESH_AND_REALTIME_GUIDE.md)** — Actualización en vivo de pantallas (`--refresh`, `--poll`, `--on-focus`, `--topics`), `hasDataChanged()`, `BroadcastChannel` y tiempo real multiusuario con Reverb/Echo.
- **[ASYNC_JOBS_MONITORING_GUIDE.md](ASYNC_JOBS_MONITORING_GUIDE.md)** — Monitoreo inline de jobs asíncronos (`usim:jobs`, `--jobs`, `usim_jobs`, Laravel 13 AI, Chatbots no bloqueantes y notificaciones por email opt-in).
- **[SCREEN_SCAFFOLDING_GUIDELINES.md](guidelines/SCREEN_SCAFFOLDING_GUIDELINES.md)** — Guía práctica de `usim:screen` y `usim:crud`: layout-first por defecto, `--help`, `--show-command`, `--dry-run`, `--undo` y stubs vendor-first.
- **[DECLARATIVE_LAYOUTS_AND_I18N.md](DECLARATIVE_LAYOUTS_AND_I18N.md)** — Sintaxis `.layout.yaml`, CSS Grid, proyección de `slots:` e internacionalización en dos niveles.
- **[NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md](guidelines/NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md)** — Cómo organizar carpetas, íconos y permisos en el menú lateral y superior.
- **[USIM_DESIGN_STUDIO_GUIDE.md](USIM_DESIGN_STUDIO_GUIDE.md)** — Diseñador visual WYSIWYG (`php artisan usim:design`, `--new`), In-App Overlay (`⚡ Design` / `Alt+Shift+D`), saltos directos a VS Code y edición inline de `lang/`.
- **[USIM_ARCHITECTURE_MAP_GUIDE.md](USIM_ARCHITECTURE_MAP_GUIDE.md)** — Mapa arquitectónico 2D (`/design`), paquetes UML por carpeta, selector `Vendor` (`Hidden`/`Referenced`/`All`), Spotlight, `usim-map.yaml` y extensión `usim:extend`.
- **[SCREEN_TESTING_GUIDE.md](SCREEN_TESTING_GUIDE.md)** — Cómo escribir tests rápidos de UI en Pest con `uiScenario()`.
