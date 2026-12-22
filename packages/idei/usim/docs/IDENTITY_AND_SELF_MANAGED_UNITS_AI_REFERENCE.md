# Identity (`@username`), Onboarding & Self-Managed RBAC Units (`v4.1.0+`) — AI Technical Reference

Technical contract and strict guardrails for AI agents configuring, extending, or testing orthogonal `@username` identity, configurable onboarding (`lobby` vs `direct`), self-managed RBAC units, unit-scoped roles, and the hybrid unit switcher in **USIM v4.1.0+**.

---

## 1. AI Quickstart Playbook (Non-Interactive CLI)

Always pass `--no-interaction` in automated/agentic workflows:

```bash
# Collaborative preset (general unit + direct registration + self-managed units by invitation + @username)
php artisan usim:install --user-mode=collaborative --with-username --membership-policy=invitation --no-interaction

# Institutional preset (predefined units + lobby approval) with optional @username
php artisan usim:install --user-mode=institutional --with-username --no-interaction

# Legacy retrocompatible install (no flags + --no-interaction -> InstallUserPolicyConfigurator returns null)
php artisan usim:install --no-interaction

# Sync after changing config/usim.php policies or adding Screens
php artisan migrate
php artisan usim:discover
php artisan usim:sync
```

- `Idei\Usim\Console\Commands\Support\InstallUserPolicyConfigurator` writes `.env` keys (`USIM_USERNAME_ENABLED`, `USIM_UNITS_PREDEFINED`, `USIM_REGISTRATION_MODE`, `USIM_SELF_MANAGED_UNITS_ENABLED`, `USIM_UNIT_MEMBERSHIP_POLICY`), patches published `config/usim.php`, and updates live runtime config.

---

## 2. Typed Configuration Contract (Octane-Safe)

Never read raw nested arrays from `config('usim.identity')` or `config('usim.units')` manually inside services/screens. Always use the typed value objects in `Idei\Usim\Support\Config\*` via live Octane-safe readers on `UsimConfig`:

- `UsimConfig::identity(): IdentityConfig`
  - `IdentityConfig::$username` (`UsernameConfig`): `enabled`, `required`, `allowLogin`, `minLength` (default `5`), `maxLength` (default `30`), `pattern` (default `/^[a-z0-9][a-z0-9_]*$/` — lowercase, no spaces, no leading `_`, underscores only), `reservationTtlMinutes` (default `15`).
- `UsimConfig::unitsPolicy(): UnitsPolicyConfig`
  - `predefined: bool`
  - `registrationMode: RegistrationMode` (`LOBBY = 'lobby'`, `DIRECT = 'direct'`)
  - `defaultUnit: string` (default `'general'`)
  - `defaultDirectRole: string` (default `'member'`)
  - `selfManaged: SelfManagedUnitsConfig`:
    - `enabled: bool`, `minMembers: int`, `membershipPolicy: UnitMembershipPolicy` (`INVITATION = 'invitation'`, `DIRECT = 'direct'`)
    - `allowAdminDelegation: bool`, `allowCustomRoles: bool`
    - `assignablePermissions: list<string>` (**deny-by-default**: empty array allows zero delegated permissions)
    - `defaultAdminRole: string`, `defaultMemberRole: string`, `defaultIcon: string`, `invitationTtlDays: int`
  - Helpers: `$policy->usesLobby(): bool`, `$policy->usesDirectEntry(): bool`.

Package defaults in `packages/idei/usim/config/usim.php` remain strictly retrocompatible (`username.enabled = false`, `units.predefined = true`, `registration_mode = 'lobby'`, `self_managed.enabled = false`).

---

## 3. Hexagonal Persistence Ports & 3-Driver Parity (`eloquent`, `file`, `memory`)

All 10 USIM repository ports support `eloquent`, `file`, `memory`, and custom `class-string` bindings:

1. **`UserRepositoryInterface`** (`UserRecord::$username`, `UserRecord::$unitJoinedAt`, `UserDirectoryEntry`, `UnitMemberRecord`):
   - `findByUsername(string $username): ?UserRecord`
   - `findByIdentifier(string $identifier): ?UserRecord` (resolves email OR normalized `@username`)
   - `usernameExists(string $username, int|string|null $ignoreId = null): bool`
   - `searchDirectory(string $query, array $excludeIds = [], int $limit = 15): array` — returns `list<UserDirectoryEntry>` containing **ONLY** `id`, `name`, `username` (never email; excludes `root` users).
   - `membersOfUnit(string $unitSlug, string $search = ''): array` — returns `list<UnitMemberRecord>` ordered chronologically by membership join timestamp (`created_at ASC, id ASC` in Eloquent; monotonic `unitJoinedAt` in File/Memory).
   - `InteractsWithUsim` merges `'username'` into `$fillable` automatically and exposes `getUsername(): ?string`.
2. **`UnitRepositoryInterface`** (`UnitRecord::$name`, `$description`, `$icon`, `$createdBy`, `$isPredefined`):
   - `deletePredefinedNotInSlugs(array $keptSlugs): int` — deletes only obsolete rows with `is_predefined = true` and `created_by IS NULL`; **never** deletes runtime user-created units.
   - `UnitsSyncService::getEffectiveStructure()` enforces `units.predefined = false` baseline (`main`, optional `lobby`, and `default_unit`).
3. **`RoleRepositoryInterface`** (`RoleRecord::$unitId`, `$unitSlug`, `isGlobal()`, `unitScopeKey()`, composite key `guard@unit:name`):
   - `all(?string $guardName = null): array` & `findByName(string $name, string $guardName = 'web'): ?RoleRecord` **strictly return global roles only** (`usim_unit_id IS NULL`).
   - `allForUnit(int|string $unitIdOrSlug, ?string $guardName = 'web', bool $includeGlobal = true): array`
   - `findByNameForUnit(string $name, int|string $unitIdOrSlug, string $guardName = 'web', bool $fallbackToGlobal = false): ?RoleRecord`
   - `UsimRole::createWithHome(..., ?int $unitId = null)` scopes explicitly on `config('permission.column_names.team_foreign_key', 'usim_unit_id')`.
4. **`UnitInvitationRepositoryInterface`** (10th port, `config('usim.repositories.unit_invitations')` falling back to `config('usim.repositories.units')`):
   - `create()`, `find()`, `findActivePending()`, `listPendingForUser()`, `listPendingForUnit()`, `updateStatus()`, `deleteForUnit()`.
   - Backed by `EloquentUnitInvitationRepository` (`UsimUnitInvitation` / `usim_unit_invitations`), `PhpFileUnitInvitationRepository` (`usim_unit_invitations.json`), and `InMemoryUnitInvitationRepository`.

5. **`UsernameReservationRepositoryInterface`** (`usim.repositories.username_reservations`, falling back to `users`) & **`UsernameAvailabilityServiceInterface`**:
   - Atomic temporary reservation preventing concurrent registration race conditions across all 3 drivers: `EloquentUsernameReservationRepository` (DB `UNIQUE(username)` on `usim_username_reservations`), `PhpFileUsernameReservationRepository` (`flock(LOCK_EX)` on `usim_username_reservations.json`), and `InMemoryUsernameReservationRepository`.
   - `HandlesUsernameVerification` trait (composed into `Screen`) handles `username_verification_requested` and `username_verification_reset` for `Input::verifyUsername()` / YAML `verify: true` on non-email inputs, gated alongside email OTP by `UsimButtonComponent` (`requires_verification: true`) and server-side `isUsernameInputVerified()` + `consumeVerifiedUsername()`.

Defensive package migrations (auto-loaded via `PackageMigrationPathResolver` when the corresponding domain uses `'eloquent'`):
- `packages/idei/usim/database/migrations/users/0002_01_05_000003_add_username_to_users_table.php`
- `packages/idei/usim/database/migrations/users/0002_01_05_000004_create_usim_username_reservations_table.php`
- `packages/idei/usim/database/migrations/units/0002_01_03_000002_add_metadata_columns_to_usim_units_table.php` (`is_predefined` defaults to `true`)
- `packages/idei/usim/database/migrations/units/0002_01_03_000003_create_usim_unit_invitations_table.php`

---

## 4. Domain Services & Governance Invariants

- **`UsernameNormalizer`**: `normalize()`, `formatHandle()`, `validate(?string $raw, ?UsernameConfig $config = null, bool $allowReserved = false)`. Reserves `admin`, `administrator`, `api`, `auth`, `guest`, `lobby`, `main`, `null`, `root`, `system`, `undefined`, `usim` (`allowReserved: true` permitted only for `root`).
- **`RegistrationOnboardingResolver`**: `resolveForSelfRegistration(?UserInvitationRecord $invitation = null)` prioritizes explicit admin pre-registration invitations, then `DIRECT` (`defaultUnit` + `defaultDirectRole`) vs `LOBBY` (`lobby` + `default_registering_role`).
- **`UnitGovernancePolicy`**:
  - `isMember()`, `isUnitAdmin()`, `isBaselineUnit()`, `isSelfManageableUnit()`, `isReservedSystemRole()`.
  - `isPermissionAssignable()` & `filterAssignablePermissions()`: **deny-by-default** matching exact permission names or `prefix.*` wildcards against `selfManaged->assignablePermissions`.
  - `findEarliestSuccessor()`: selects the earliest-joined remaining member (`UnitMemberRecord`) when the sole admin departs.
- **`UnitWorkspaceService`** (`const TOPIC = 'units.workspace'`):
  - `createUnit()` enforces `min_members` (creator + at least `min_members - 1` initial targets), sets `isPredefined: false`, `createdBy: $creator->identifier()`, assigns creator as `admin`, and either invites or directly adds initial members.
  - `updateMetadata()`, `addOrInviteMember()`, `updateMemberRoles()`, `removeMember()`, `deleteUnit()` enforce strict unit-admin isolation.
  - `leaveUnit()`: never traps voluntary exits; promotes earliest-joined remaining member to `admin` if the sole admin departs; dissolves unit + purges invitations/scoped roles when the last member leaves; returns `UnitOperationResult` (`$promotedAdminUserId`, `$dissolved`).
- **`UnitRoleManagementService`**: CRUD for unit-scoped custom roles (`saveCustomRole()`, `deleteCustomRole()`, `availableRolesForUnit()`, `customRolesForUnit()`, `assignablePermissions()`), enforcing `allowCustomRoles`, `isReservedSystemRole()`, and `assignablePermissions`.
- **`UnitInvitationService`**: `invite()`, `accept()`, `reject()`, `revoke()`, `listIncomingForUser()`, `listOutgoingForUnit()`, `countIncomingForUser()`.
- **`UnitSwitchCoordinator`**:
  - `shouldStayOnCurrentScreen(string $newUnitSlug): bool` — returns `true` ONLY when the current screen has `Visibility::AUTHENTICATED` and passes `checkAccess()['allowed']` under the new unit; returns `false` on `PUBLIC`/`GUEST` screens (e.g. `Home`) or when access is lost, triggering redirect to the new unit's `homeScreen`.

---

## 5. Vendor-First Modular Screens & Hybrid Unit Switcher

- Screens under `Idei\Usim\Screens\Units\*` (all compose `InteractsWithUnitsWorkspace`, which implements `authorize(): bool => static::requireAuth() && UsimConfig::unitsPolicy()->selfManaged->enabled`):
  - `MyUnitsManager` (`my-units-manager.layout.yaml`, `$menuOrder = 15`, `shouldShowInMenu()` gated on `Auth::check() && selfManaged->enabled`).
  - `CreateUnitDialog` (`create-unit-dialog.layout.yaml`).
  - `UnitInvitationsDialog` (`unit-invitations-dialog.layout.yaml`).
  - `UnitMembersPanel`, `UnitRolesPanel`, `UnitSettingsPanel` (embedded modularly into `MyUnitsManager` tabs).
- **Hybrid Unit Switcher**:
  - `SidebarMenu` mounts `sidebar_unit_menu` at the top of the Activity Bar.
  - `StatusBar` keeps `unit_menu` persistently visible with unit icon, name, user roles, and pending invitations badge.
  - Both share `HandlesPackageShellActions::populateUnitDropdown()` and `onSelectUnit()` (DRY) + react to `UsimEvent('units_workspace_updated')`.

---

## 6. Mandatory AI Guardrails

1. **Never bypass `assignable_permissions`**: unit admins must never assign `admin.*`, `manage.roles`, or unlisted permissions to unit-scoped roles.
2. **Never leak emails or `root` in unit directory search**: always use `UserRepositoryInterface::searchDirectory()` (`UserDirectoryEntry`).
3. **Never leak Spatie team context**: always reset `setPermissionsTeamId(null)` before creating global roles (`Role::findOrCreate`) and after team-scoped assignments. `SpatieScreenAuthorizer` clears cached Eloquent `roles`/`permissions` relations whenever evaluating across team IDs—preserve this invariant.
4. **Preserve partial-update semantics for `username`**: in `UsersManager` and `Profile`, omitting `input_username` from `$params` must preserve `$existing->username` rather than blanking it out.
5. **Keep `@username` orthogonal to `permission.teams`**: never couple `UsernameNormalizer` or `LoginService`/`RegisterService` username logic to `permission.teams === true` or `self_managed.enabled === true`.
6. **Maintain PHPStan Level 9 (zero `@phpstan-ignore`) and 3-driver parity**: any new repository method must be implemented and tested across `eloquent`, `file`, and `memory`.
