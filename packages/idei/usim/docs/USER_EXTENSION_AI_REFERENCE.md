# User Fields & Auth Registration Extension (`v4.8.0+` / `v4.10.0+`) — AI Technical Reference

Technical contract, intent router, and low-token execution playbook for AI agents handling requests such as *"add field(s) X, Y to users"*, *"extend user registration with CUIL/DNI/phone"*, or *"store custom profile attributes per user"* in **USIM v4.8.0+ / v4.10.0+**.

> **Token-Saving Rule:** Do **NOT** read internal files in `vendor/idei/usim/src/` (`Register.php`, `RegisterRequest.php`, `UsimServiceProvider.php`, `TranslationResolver.php`, `HandlesEmailVerification.php`, `UsersManager.php`) unless an unexpected error occurs. Every contract, hook signature, DI binding, i18n rule, and OTP test helper needed is fully specified in this reference.

---

## 1. Intent Detection & Decision Matrix

When the user asks to **"add field(s) to User / registration / profile"**, map their intent across 3 dimensions **before running any command**:

### A. Persistence Strategy (Default: Decoupled 1:1 `user_profiles`)
- **Default (Recommended):** Keep `users` lean and store business/personal attributes in a 1:1 `user_profiles` table via `php artisan usim:extend user`. Never modify `InteractsWithUsim` or vendor migrations.
- **Exception (Explicit User Request Only):** Only add columns directly to `users` if the user explicitly requires it (e.g. legacy DB schema constraint). In that case, add a migration on `users`, add the column to `#[Fillable([...])]` in `App\Models\User`, and use `php artisan usim:extend auth:register --with-service` or persist inside `afterRegistrationSucceeded()`.

### B. Surface Matrix (Where Does Each Field Live?)

| Surface | When it applies | Fast CLI Mechanism |
|---|---|---|
| **1. Storage + Self-Service (`Account/PersonalData`)** | Always when extending `User` | `php artisan usim:extend user --fields="..." --with-request` (or Day-2: `php artisan usim:field add Account/PersonalData "..." --migration`) |
| **2. Registration (`Auth/Register`)** | When the field must be captured during sign-up | `--on-register="cuil"` on `usim:extend user` (or Day-2: `php artisan usim:extend auth:register --profile-fields="cuil" --test --discover`) |
| **3. Admin Visibility (`Admin/UsersManager`)** | When admins must see, audit, search, or edit the field | **Vendor-First (read-only + search):** `--in-users-manager="cuil:readonly"` on `usim:extend user` (`UserDetailExtensionInterface`). **Editable override:** `php artisan usim:extend admin:users-manager --profile-fields="cuil:editable" --discover`. Or separate CRUD: `--admin-crud`. |
| **4. REST API (`App\Http\Controllers\Api\AuthController`)** | Only if the app also exposes non-UI REST registration | Reuse the same `App\Rules\*` + `UserProfileService` inside `AuthController::register()` |

### C. Validation & Domain Rules
- Simple length/constraints (`string(13):unique`, `:index`, `required`, `max:N`, `unique:user_profiles,<col>`): handled directly by `FieldSpecificationParser` and emitted in migrations + `UIRequest::rules()`.
- Domain-specific formats/checksums (e.g. Argentine CUIL/CUIT, DNI, RUT, CBU, tax IDs): create a reusable Laravel `ValidationRule` in `app/Rules/<RuleName>.php` and attach it to `RegisterRequest` and `UpdatePersonalDataRequest`.

---

## 2. Fast Unified Execution Playbook (Recommended)

### Day 1 — Single-command full lifecycle scaffold
```bash
php artisan usim:extend user \
  --fields="cuil:string(13):unique,birth_date:date?" \
  --on-register="cuil" \
  --in-users-manager="cuil:readonly" \
  --with-request \
  --test \
  --discover \
  --no-interaction
```
Then run migrations and tests:
```bash
php artisan migrate --force
php artisan test tests/Feature/PersonalDataScreenTest.php tests/Feature/Auth/ExtendedRegisterScreenTest.php
```

What this single atomic transaction generates (all reversible with one `php artisan usim:extend --undo`):
1. Migration `database/migrations/*_create_user_profiles_table.php` with `$table->string('cuil', 13)->unique();` (no `->default('')` on unique columns) and `$table->date('birth_date')->nullable();`.
2. `App\Models\UserProfile` + `User::profile(): HasOne` patched in `app/Models/User.php`.
3. `App\DTOs\Account\UserProfileDTO`, `UserProfileRepositoryInterface`, `EloquentUserProfileRepository`, and `UserProfileService`.
4. `App\UI\Requests\Account\UpdatePersonalDataRequest` (with `Rule::unique('user_profiles', 'cuil')->ignore(Auth::id(), 'user_id')`) and `App\UI\Screens\Account\PersonalData` + `personal-data.layout.yaml` + `lang/{en,es}/screens/account/personal_data.php`.
5. `App\Services\Account\UserProfileUsersManagerExtension` implementing `Idei\Usim\Contracts\UserDetailExtensionInterface` (auto-bound by `UsimServiceProvider`).
6. `App\UI\Screens\Auth\Register` (using `afterRegistrationSucceeded()`), `register.layout.yaml`, `App\UI\Requests\Auth\RegisterRequest`, and partial `lang/{en,es}/screens/auth/register.php`.
7. Pest tests: `tests/Feature/PersonalDataScreenTest.php` and `tests/Feature/Auth/ExtendedRegisterScreenTest.php`.

### Day 2 — Incremental evolution
```bash
# Add new fields to existing UserProfile + PersonalData + migration
php artisan usim:field add Account/PersonalData "nationality:string?" --after=birth_date --migration --no-interaction

# Wire existing profile fields into Auth/Register
php artisan usim:extend auth:register --profile-fields="cuil" --test --discover --no-interaction

# Wire existing profile fields into Admin/UsersManager (override with declarative YAML + hooks)
php artisan usim:extend admin:users-manager --profile-fields="cuil:readonly" --discover --no-interaction
```

> **Supported `--fields` modifiers:**
> - Length on `InputWidget` tokens: `string(13)`, `email(120)`, `tel(20)`, `url(512)` → emits `$table->string('col', 13)`, `maxlength: 13`, and `max:13`.
> - Constraints: `:unique`, `:index` (nullable may go on the type or final modifier: `code:string(32)?:index` or `code:string(32):index?`).
> - Unique non-nullable columns omit `->default('')` in migrations.

---

## 3. Customization Contracts & Hooks

### A. Automatic DI Bindings (Zero Manual Registration)
`UsimServiceProvider` automatically binds when present:
- `Idei\Usim\Http\Requests\Auth\RegisterRequest` → `App\UI\Requests\Auth\RegisterRequest` (and the other Auth requests).
- `Idei\Usim\Contracts\UserDetailExtensionInterface` → `App\Services\Account\UserProfileUsersManagerExtension`.
- `ScreenRootRegistry` routes `/auth/register` to `App\UI\Screens\Auth\Register` and `/admin/users-manager` to `App\UI\Screens\Admin\UsersManager` once `php artisan usim:discover` is run.

### B. `App\UI\Screens\Auth\Register` (PHP LSP Rule)
Always use `afterRegistrationSucceeded()` — **never duplicate `onSubmitRegister()`**:
```php
use Idei\Usim\Http\Requests\Auth\RegisterRequest as BaseRegisterRequest;

/**
 * IMPORTANT (PHP LSP): keep BaseRegisterRequest as the parameter type.
 * At runtime, $request is your App\UI\Requests\Auth\RegisterRequest instance.
 *
 * @param  array{roles: list<string>, unit: string}  $onboarding
 */
protected function afterRegistrationSucceeded(
    BaseRegisterRequest $request,
    RegistrationResult $result,
    array $onboarding,
): void {
    // Persist via app(UserProfileService::class)->saveForUser((int) $userId, new UserProfileDTO(...));
}
```

### C. Partial i18n Auto-Merge
`TranslationResolver` merges `vendor/idei/usim/lang/{locale}/screens/auth/register.php` with `lang/{locale}/screens/auth/register.php` via `array_replace_recursive`. **Only define newly added keys** (`label`, `placeholder`, `help`, `taken`). Never copy vendor keys.

### D. `Admin/UsersManager` Extension Options
1. **Vendor-First (no Screen override):** Implement `Idei\Usim\Contracts\UserDetailExtensionInterface`:
   - `detailFieldsFor(int|string $userId): array` → `array<string, array{label: string, value: string, type?: string}>` rendered dynamically as read-only inputs inside `cnt_extended_profile` (hidden when empty).
   - `searchUserIds(string $search): array` → `list<int|string>` merged and sorted inside `UserMasterDetailService::list()`.
2. **Override with Mirror Hooks:** Run `usim:extend admin:users-manager --profile-fields="..."`. `Idei\Usim\Screens\Admin\UsersManager` exposes:
   - Container slot `cnt_extended_profile` in `users-manager.layout.yaml`.
   - `protected function afterHydrateDetail(UserDetailDTO $dto): void`
   - `protected function afterResetDetail(): void`
   - `protected function afterSaveDetail(UserDetailDTO $dto, array $params): void` (re-hydrates from `findDetail()` automatically after saving).

When overriding `UsersManager` declaratively with `admin:users-manager --profile-fields=...`, `UserProfileUsersManagerExtension::detailFieldsFor()` returns `[]` so YAML fields own rendering without duplication while `searchUserIds()` continues powering search.

### E. `Account/PersonalData` & `UpdatePersonalDataRequest`
- With `--with-request`, `onSavePersonalData(UpdatePersonalDataRequest $request)` validates input using `Rule::unique('user_profiles', '<col>')->ignore(Auth::id(), 'user_id')`.
- `FieldTargetContextResolver` detects `UpdatePersonalDataRequest` automatically from `onSavePersonalData(...)`, so `usim:field add/remove Account/PersonalData` keeps patching it.

### F. REST API Note (`App\Http\Controllers\Api\AuthController`)
The template's `AuthController::register()` calls `RegisterService` directly without passing through `RegisterRequest` or `UserProfileService`. If the app also exposes non-UI REST registration, explicitly reuse your `App\Rules\*` and `UserProfileService::saveForUser()` there.

---

## 4. OTP Testing Helper (`verifyEmail()`)

Both `UiScenario` (`tests/Support/UiScenario.php`) and `ScreenTestHarness` (`Idei\Usim\Testing\ScreenTestHarness`) expose `verifyEmail(string $inputName, string $email)` which automatically fakes mail if needed, dispatches `email_verification_requested`, extracts `EmailVerificationCodeMail::$code`, submits `email_verification_submitted`, and asserts `verification_state === 'verified'`:

```php
use App\Models\User;
use App\Models\UserProfile;
use App\UI\Screens\Auth\Register;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

beforeEach(function (): void {
    app(RoleAndPermissionSyncService::class)->sync();
    Mail::fake();
});

it('registers a user and persists UserProfile', function (): void {
    /** @var TestCase $this */
    $email = 'cuil.user@example.com';

    $ui = uiScenario($this, Register::class, ['reset' => true]);
    $ui->verifyEmail('email', $email);

    $response = $ui->click('btn_submit_register', [
        'name' => 'Test User',
        'email' => $email,
        'password' => 'StrongPass1!',
        'accept_terms' => true,
        'cuil' => '20-12345678-6',
    ]);

    $response->assertOk();
    expect($response->json('toast.type'))->toBe('success');
    $user = User::query()->where('email', $email)->first();
    expect(UserProfile::query()->where('user_id', $user?->getKey())->value('cuil'))->toBe('20-12345678-6');
    $ui->assertNoIssues();
});
```

---

## 5. Strict Guardrails for AI Agents

- **NEVER** edit files inside `vendor/idei/usim/`.
- **NEVER** add domain columns directly to `users` unless the user explicitly asks for it — default to `user_profiles` 1:1.
- **NEVER** copy-paste `onSubmitRegister()` into `App\UI\Screens\Auth\Register` — extend via `startingUI()`, `buildRegisterData()`, and `afterRegistrationSucceeded()`.
- **NEVER** change the parameter type of `afterRegistrationSucceeded(BaseRegisterRequest $request, ...)` to the app subclass (breaks PHP LSP).
- **NEVER** register manual DI bindings for `App\UI\Requests\Auth\RegisterRequest` or `App\Services\Account\UserProfileUsersManagerExtension` — `UsimServiceProvider` binds them automatically.
- **NEVER** couple regional validation algorithms (CUIL modulo 11, RUT, CPF) into core USIM — place them in `app/Rules/*`.
- **ALWAYS** run `php artisan usim:discover` after creating Screen overrides (`App\UI\Screens\Auth\Register`, `App\UI\Screens\Admin\UsersManager`).
- **ALWAYS** remember safe LIFO rollback exists via `php artisan usim:extend --undo` (and preview via `--dry-run`).
