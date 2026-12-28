# 👥 Identidad `@username`, Onboarding Configurable y Unidades Autogestionadas RBAC (`v4.1.0+`) — Guía y Getting Started

USIM permite configurar declarativamente cómo se identifican los usuarios, cómo ingresan al registrarse y cómo se organizan en **unidades organizacionales con roles y permisos reales (Spatie Teams)** — desde un modelo **institucional cerrado con sala de espera (`lobby`)** hasta un modelo **colaborativo abierto con unidad `general` y unidades autogestionadas por los propios usuarios**.

---

## 1. Cuatro modelos de operación (100% configurables desde `v4.4.0+`)

USIM mantiene **siempre al menos una unidad interna (`main`)** con `permission.teams = true`. Esto permite cambiar de una app simple "sin unidades" a unidades fijas o grupos autogestionados en el futuro **sin migraciones destructivas de base de datos**.

| Dimensión | 1. Single-Unit Implícita *(sin `'units'`)* | 2. Unidades Fijas *(solo config)* | 3. Institucional *(con `UnitsManager`)* | 4. Colaborativo *(autogestionado RBAC)* |
|---|---|---|---|---|
| **Clave `'units'` en `config/usim.php`** | Omitida *(o `enabled: false`)* | `enabled: true`, `predefined: true`, `allow_admin_management: false` | `enabled: true`, `predefined: true`, `allow_admin_management: true` | `enabled: true`, `predefined: false`, `self_managed.enabled: true` |
| **Ingreso al registrarse** | Directo a `main` con `default_registering_role` (ej. `user`) | `'lobby'` o `'direct'` a unidad fija | `'lobby'` (rol `registered` hasta aprobación) | `'direct'` a `general` con rol `member` |
| **Selectores de unidad (`Sidebar`/`StatusBar`)** | Ocultos automáticamente | Visibles si el usuario tiene unidades | Visibles | Visibles + badge de invitaciones |
| **`UnitsManager` (`/admin/units-manager`)** | Bloqueado (`404` incluso para `root`) | Bloqueado (`404` incluso para `root`) | Habilitado | Habilitado |
| **`MyUnitsManager` (`/units/my-units-manager`)** | Bloqueado (`404`) | Bloqueado (`404`) | Bloqueado (`404`) | Habilitado |
| **Identidad `@username`** (`identity.username.enabled`) | Ortogonal (activable en cualquiera de los 4 modelos) | Ortogonal | Ortogonal | Recomendado (`true`) |
| **Usuario `root`** | Siempre operativo en `main` | Siempre operativo en `main` | Siempre operativo en `main` | Siempre operativo en `main` |

> **Interruptores modulares adicionales (`v4.4.0+`)**: además de `'units'`, puedes activar o desactivar independientemente `devices_enabled` (IoT/Kiosk), `i18n.management_enabled` (`LanguagesManager`/`TranslateManager` manteniendo el selector `EN`/`ES` en runtime) e `invitations.enabled` (`+ Invite` en `UsersManager` y código en `Register`). Todo módulo apagado se oculta del menú **y responde `404` por URL directa**. Consulta las 5 recetas completas de `config/usim.php` en [GETTING_STARTED.md](GETTING_STARTED.md).

> **Importante:** Las unidades autogestionadas **no son simples grupos de chat**. Son unidades reales de Spatie Teams (`usim_units`) donde cada unidad puede definir sus propios **roles y permisos acotados a esa unidad** (por ejemplo, *Mesa de Entradas* derivando expedientes a *Contable*, con roles como `derivador`, `revisor` o `auditor` con permisos distintos en cada área).

---

## 2. Getting Started para Humanos (en 2 Minutos)

### Opción A — Proyecto nuevo con `php artisan usim:install`

Ejecuta el instalador en modo interactivo y elige el modelo **Collaborative** o **Institutional**, la política de ingreso (`invitation` / `direct`) y si deseas activar `@username`:

```bash
php artisan usim:install
```

O de forma directa y reproducible por CLI:

```bash
# App simple sin grupos visibles (single-unit implícita sobre `main`, mantiene Spatie teams=true)
php artisan usim:install \
  --user-mode=none \
  --without-approval \
  --without-devices \
  --without-i18n-management \
  --without-invitations

# Modo colaborativo completo (unidad general + unidades por invitación + @username)
php artisan usim:install \
  --user-mode=collaborative \
  --with-username \
  --membership-policy=invitation

# Modo institucional tradicional (unidades predefinidas + lobby + Registered) pero con @username habilitado
php artisan usim:install \
  --user-mode=institutional \
  --with-approval \
  --with-username
```

> En pipelines CI (`--no-interaction` sin flags adicionales), `usim:install` conserva intactos los defaults retrocompatibles (`institutional`, `lobby`, `username` desactivado).

### Opción B — Activar en una app existente (`v4.0.0` → `v4.1.0`)

1. Ejecuta las 3 migraciones defensivas nuevas (se cargan directamente desde `vendor/idei/usim/database/migrations/`):

```bash
php artisan migrate
php artisan usim:discover
```

2. Configura tu `.env` (o `config/usim.php`):

```dotenv
# Identidad @username (ortogonal: funciona incluso con permission.teams=false)
USIM_USERNAME_ENABLED=true
USIM_USERNAME_REQUIRED=true
USIM_USERNAME_ALLOW_LOGIN=true

# Onboarding directo + unidades autogestionadas
USIM_UNITS_PREDEFINED=false
USIM_REGISTRATION_MODE=direct
USIM_DEFAULT_UNIT=general
USIM_DEFAULT_DIRECT_ROLE=member
USIM_SELF_MANAGED_UNITS_ENABLED=true
USIM_UNIT_MIN_MEMBERS=2
USIM_UNIT_MEMBERSHIP_POLICY=invitation
```

3. Declara explícitamente qué permisos puede delegar un administrador de unidad al crear roles propios en `config/usim.php` (**deny-by-default**):

```php
'units' => [
    'predefined' => env('USIM_UNITS_PREDEFINED', false),
    'registration_mode' => env('USIM_REGISTRATION_MODE', 'direct'),
    'default_unit' => env('USIM_DEFAULT_UNIT', 'general'),
    'default_direct_role' => env('USIM_DEFAULT_DIRECT_ROLE', 'member'),
    'self_managed' => [
        'enabled' => env('USIM_SELF_MANAGED_UNITS_ENABLED', true),
        'min_members' => (int) env('USIM_UNIT_MIN_MEMBERS', 2),
        'membership_policy' => env('USIM_UNIT_MEMBERSHIP_POLICY', 'invitation'), // 'invitation' | 'direct'
        'allow_admin_delegation' => true,
        'allow_custom_roles' => true,
        'assignable_permissions' => [
            'home.access',
            'demo.*', // Solo permisos explícitos o por prefijo; nunca admin.* ni manage.roles
        ],
        'default_admin_role' => 'admin',
        'default_member_role' => 'member',
        'default_icon' => 'users',
        'invitation_ttl_days' => 14,
    ],
],
```

4. Sincroniza unidades, roles y permisos:

```bash
php artisan usim:sync
```

> `usim:sync units` protege automáticamente cualquier unidad creada por usuarios (`is_predefined = false`, `created_by != null`): nunca será eliminada al sincronizar la configuración.

---

## 3. Identidad `@username` (Ortogonal)

Cuando `identity.username.enabled = true`:

- **Registro (`Register`) con verificación inline y reserva atómica**:
  - Solicita `@username` con las reglas estrictas: **siempre en minúsculas**, **sin espacios**, **solo letras, números y guión bajo (`_`)**, **sin caracteres especiales**, **no puede comenzar con `_`** y **mínimo 5 caracteres** (rechaza también handles reservados del sistema como `root`, `admin`, `system`, `lobby`, `main`).
  - Al igual que el email OTP, incluye botón **Verificar** (`verify: true`): valida el formato, comprueba que no exista en `users` y **reserva atómicamente el nombre en `usim_username_reservations`** (`UNIQUE(username)` con TTL configurable de 15 min) para impedir que dos usuarios simultáneos tomen el mismo nombre.
  - El botón **Registrarse** (`requires_verification: true`) solo se habilita cuando **tanto el nombre de usuario como el email** están verificados. Si el usuario pulsa **Cambiar** o cancela el registro, la reserva se libera de inmediato; al completar el alta, se consume y persiste en `users`.
- **Inicio de sesión (`Login`)**: si `allow_login = true`, el campo principal acepta **tanto correo electrónico como `@username`**.
- **Perfil (`Profile`), Extensión 1:1 (`usim:extend user`) y Administración (`UsersManager`)**: el propio usuario puede actualizar su `@username` (con verificación inline + reserva atómica en `Profile`), su email (modal `ChangeEmailDialog` con clave actual + OTP) y su contraseña (modal `ChangePasswordDialog` con política configurable en `identity.password`). Si tu app necesita datos personales/de negocio adicionales (documento, estado civil, teléfono, etc.), ejecuta `php artisan usim:extend user --fields="..."` para crear una tabla 1:1 `user_profiles` + pantalla `Account/PersonalData` (evolucionable luego con `php artisan usim:field`). En `UsersManager`, la identidad personal (`Full name`, `Username`, `Email`, `Profile image`) se muestra en una sola fila de **solo lectura**, `root` está protegido contra edición/eliminación por otros admins, y `Other unit memberships` se oculta automáticamente en modo single-unit.
- **Privacidad en invitaciones (`v4.5.0+`)**: al buscar usuarios para invitar a una unidad (`UserRepositoryInterface::searchDirectory()`), cuando `identity.username.enabled = true` la búsqueda se acota **exclusivamente a `@username`** (no busca por nombre real ni por correo, jamás expone emails ni lista al usuario `root`).
- **Independencia total**: una aplicación puede activar `identity.username.enabled = true` incluso con `permission.teams = false` y `self_managed.enabled = false`.

---

## 4. Ciclo de Vida de Unidades Autogestionadas (`MyUnitsManager`)

Cuando `units.self_managed.enabled = true`, los usuarios autenticados acceden automáticamente al espacio de trabajo vendor-first **`MyUnitsManager`** (`/units/my-units-manager`):

1. **Creación con mínimo de participantes (`min_members = 2`) e ícono**:
   - El creador elige nombre, descripción, ícono (`inbox`, `briefcase`, `building`, `users`, `folder`, etc.) y al menos 1 usuario inicial con sus roles.
   - En modo `'invitation'`, la unidad se crea inmediatamente con el creador como `admin` en estado **`Pendiente (1/2)`** hasta que el primer invitado acepte; en modo `'direct'`, los usuarios seleccionados se incorporan en el acto y la unidad queda **`Activa`**.
2. **Invitaciones (`UnitInvitationsDialog`)**:
   - Los usuarios invitados ven un indicador en el selector de unidades y pueden **Aceptar** o **Rechazar** invitaciones pendientes.
   - Los administradores de unidad pueden revocar invitaciones salientes antes de que sean respondidas.
3. **Roles propios por unidad (`UnitRolesPanel`)**:
   - Los administradores de una unidad pueden crear/editar/eliminar roles acotados exclusivamente a su unidad (`roles.usim_unit_id = <unit.id>`).
   - Dos unidades distintas pueden tener un rol con el mismo nombre (ej. `revisor` en *Mesa de Entradas* y `revisor` en *Contable*) con conjuntos de permisos completamente distintos y sin aparecer en el catálogo global (`RolesManager`).
   - La lista de permisos asignables respeta estrictamente la allowlist `assignable_permissions` (deny-by-default), evitando cualquier escalación hacia permisos `admin.*`.
4. **Aislamiento estricto y delegación de `admin` (`UnitMembersPanel`)**:
   - Un administrador de unidad solo puede ver/invitar/modificar miembros y roles de **las unidades donde es `admin`**.
   - Puede asignar múltiples roles por miembro y delegar o revocar el rol `admin` (si `allow_admin_delegation = true`).
5. **Salida voluntaria y sucesión automática del administrador**:
   - Ningún miembro queda atrapado en una unidad: cualquier usuario puede abandonarla libremente.
   - Si el **único administrador** (por ejemplo, el creador) abandona una unidad donde quedan otros miembros, USIM promueve automáticamente a `admin` al **miembro activo que ingresó y aceptó primero** (`created_at ASC, id ASC`).
   - Si los miembros activos caen por debajo de `min_members`, la unidad vuelve a estado `Pendiente (1/2)`; si abandona el último miembro restante, la unidad se disuelve limpiamente.

---

## 5. Selector Híbrido de Unidad (`SidebarMenu` + `StatusBar`)

Para usuarios que participan con distintos roles en múltiples unidades:

- **Selector principal en `SidebarMenu` (`sidebar_unit_menu`)**: ubicado en la parte superior de la Activity Bar con el ícono de la unidad activa, listado de todas las unidades del usuario (mostrando ícono, nombre y roles), acceso rápido a **Mis Unidades** e **Invitaciones pendientes**.
- **Indicador persistente en `StatusBar` (`unit_menu`)**: muestra siempre visible el contexto activo (ícono, nombre de unidad, roles del usuario en esa unidad y contador de invitaciones pendientes) y permite cambiar de contexto desde cualquier pantalla.
- **Navegación inteligente (`UnitSwitchCoordinator`)**:
  - Si estás en una pantalla autenticada y seguís teniendo permiso en la nueva unidad, **permanecés en la pantalla actual** y se dispara el evento `unit_changed` para recargar datos con el nuevo contexto.
  - Si perdés autorización en la nueva unidad (o estás en una pantalla pública como `Home`), redirige automáticamente a la `home_screen` de tu rol en la nueva unidad.

---

## 6. Soporte Multi-Driver (`eloquent`, `file`, `memory`)

Todas las capacidades de `v4.1.0` mantienen paridad completa en los 3 drivers hexagonales de USIM, incluyendo el nuevo puerto `unit_invitations`:

```dotenv
# Opcional: hereda USIM_UNITS_REPOSITORY si no se especifica
USIM_UNIT_INVITATIONS_REPOSITORY=eloquent # eloquent | file | memory
```

Consulta la referencia técnica y guardrails para agentes en [IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md](IDENTITY_AND_SELF_MANAGED_UNITS_AI_REFERENCE.md).
