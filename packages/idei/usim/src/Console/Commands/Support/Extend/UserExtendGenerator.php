<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Extend;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;
use Idei\Usim\Console\Commands\Support\Fields\FieldPatchOutcome;
use Idei\Usim\Console\Commands\Support\Fields\ModelAndMigrationFieldPatcher;
use Idei\Usim\Persistence\Support\PhpArrayFileExporter;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;

/**
 * Generates a decoupled 1:1 `UserProfile` extension stack (`user_profiles` migration,
 * `UserProfile` model, `User::profile()` HasOne relation, `UserProfileDTO`, repository,
 * service, `Account/PersonalData` self-service screen + YAML + EN/ES i18n, optional
 * onboarding guard & Pest test) 100% compatible with `php artisan usim:field`.
 */
final class UserExtendGenerator
{
    private readonly ModelAndMigrationFieldPatcher $migrationHelper;

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly CrudWidgetRegistry $widgets,
        private readonly UsimConfig $config,
    ) {
        $this->migrationHelper = new ModelAndMigrationFieldPatcher($filesystem);
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<string>  $locales
     * @param  list<array{field: CrudFieldDescriptor, readonly: bool}>  $usersManagerFields
     * @return list<FieldPatchOutcome>
     */
    public function plan(
        array $fields,
        array $locales,
        bool $includeI18n,
        bool $includeOnboarding,
        bool $includeTest,
        bool $withRequest = false,
        array $usersManagerFields = [],
    ): array {
        $outcomes = [];

        $outcomes[] = $this->buildMigration($fields);
        $outcomes[] = $this->buildModel($fields);

        $userPatch = $this->patchUserModelRelation();
        if ($userPatch !== null) {
            $outcomes[] = $userPatch;
        }

        $outcomes[] = $this->buildDto($fields);
        $outcomes[] = $this->buildRepositoryInterface();
        $outcomes[] = $this->buildEloquentRepository($fields);
        $outcomes[] = $this->buildService();

        if ($withRequest) {
            $outcomes[] = $this->buildUpdatePersonalDataRequest($fields);
        }

        $outcomes[] = $this->buildPersonalDataScreen($fields, $withRequest);
        $outcomes[] = $this->buildPersonalDataLayout($fields);

        if ($includeI18n) {
            foreach ($locales as $locale) {
                $outcomes[] = $this->buildLangFile($fields, $locale);
            }
        }

        if ($usersManagerFields !== []) {
            $surfacePatcher = new UserProfileSurfacePatcher(
                $this->filesystem,
                new FieldSpecificationParser($this->widgets),
                $this->config,
            );
            $outcomes[] = $surfacePatcher->buildUsersManagerExtensionClassOutcome($usersManagerFields);
        }

        if ($includeOnboarding) {
            $outcomes[] = $this->buildOnboardingGuard($fields);
        }

        if ($includeTest) {
            $outcomes[] = $this->buildFeatureTest($fields);
        }

        return $outcomes;
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildMigration(array $fields): FieldPatchOutcome
    {
        $timestamp = date('Y_m_d_His');
        $path = database_path("migrations/{$timestamp}_create_user_profiles_table.php");

        $colLines = [];
        foreach ($fields as $field) {
            $colLines[] = '            '.$this->migrationHelper->schemaColumnExpression($field).';';
        }
        $columnsBody = implode("\n", $colLines);

        $content = <<<PHP
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_profiles', function (Blueprint \$table): void {
            \$table->id();
            \$table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
{$columnsBody}
            \$table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_profiles');
    }
};
PHP;

        return new FieldPatchOutcome(
            label: 'Migration',
            path: $path,
            status: 'created',
            summary: 'Create user_profiles table (1:1 with users)',
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildModel(array $fields): FieldPatchOutcome
    {
        $path = app_path('Models/UserProfile.php');
        $fillableLines = ["        'user_id',"];
        $castLines = [];

        foreach ($fields as $field) {
            $fillableLines[] = "        '{$field->snakeName}',";
            if ($field->isEnum() && $field->enumFqcn !== null) {
                $castLines[] = "            '{$field->snakeName}' => \\".ltrim($field->enumFqcn, '\\').'::class,';
            } elseif ($field->phpType === 'bool') {
                $castLines[] = "            '{$field->snakeName}' => 'boolean',";
            } elseif ($field->phpType === 'int') {
                $castLines[] = "            '{$field->snakeName}' => 'integer',";
            } elseif ($field->phpType === 'float') {
                $castLines[] = "            '{$field->snakeName}' => 'float',";
            } elseif ($field->phpType === 'array') {
                $castLines[] = "            '{$field->snakeName}' => 'array',";
            } elseif ($field->widget === 'date') {
                $castLines[] = "            '{$field->snakeName}' => 'date',";
            } elseif ($field->widget === 'datetime') {
                $castLines[] = "            '{$field->snakeName}' => 'datetime',";
            }
        }

        $fillableBody = implode("\n", $fillableLines);
        $castsBody = $castLines !== [] ? implode("\n", $castLines) : '';

        $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserProfile extends Model
{
    /** @var list<string> */
    protected \$fillable = [
{$fillableBody}
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
{$castsBody}
        ];
    }

    /**
     * @return BelongsTo<User, \$this>
     */
    public function user(): BelongsTo
    {
        return \$this->belongsTo(User::class);
    }
}
PHP;

        return new FieldPatchOutcome(
            label: 'Model',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'App\\Models\\UserProfile',
            newContent: $content."\n",
        );
    }

    private function patchUserModelRelation(): ?FieldPatchOutcome
    {
        $path = app_path('Models/User.php');
        if (! $this->filesystem->exists($path)) {
            return null;
        }

        $source = $this->filesystem->get($path);
        if (str_contains($source, 'function profile(')) {
            return new FieldPatchOutcome(
                label: 'User Model',
                path: $path,
                status: 'skipped',
                summary: 'User::profile() relation already exists.',
            );
        }

        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $patched = $source;

        if (! str_contains($patched, 'use Illuminate\\Database\\Eloquent\\Relations\\HasOne;')) {
            $patched = preg_replace(
                '/^(use\s+[^;]+;\r?\n)/m',
                "$1use Illuminate\\Database\\Eloquent\\Relations\\HasOne;{$newline}",
                $patched,
                1,
            ) ?? $patched;
        }

        $method = <<<'PHP'

    /**
     * @return HasOne<UserProfile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }
PHP;

        $lastBrace = strrpos($patched, '}');
        if ($lastBrace === false) {
            return null;
        }

        $patched = substr($patched, 0, $lastBrace).$method.$newline.'}'.$newline;

        return new FieldPatchOutcome(
            label: 'User Model',
            path: $path,
            status: 'patched',
            summary: 'Injected User::profile(): HasOne relation',
            newContent: $patched,
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildDto(array $fields): FieldPatchOutcome
    {
        $path = rtrim($this->config->dtosPath, '/\\').'/Account/UserProfileDTO.php';
        $imports = [];
        $ctorLines = [];
        $fromArrayLines = [];
        $withIdLines = [];
        $toArrayLines = [];

        foreach ($fields as $field) {
            $attrMeta = $this->widgets->get($field->widget)->buildDtoAttributeMeta($field);
            foreach ($attrMeta['imports'] as $imp) {
                $imports[$imp] = true;
            }
            $type = $this->dtoPhpType($field);
            $default = $this->dtoDefaultExpr($field);
            $ctorLines[] = "        public {$type} \${$field->property} = {$default},";
            $fromArrayLines[] = $this->dtoFromArrayLine($field);
            $withIdLines[] = "            {$field->property}: \$this->{$field->property},";
            $toArrayVal = $field->isEnum()
                ? ($field->nullable ? "\$this->{$field->property}?->value" : "\$this->{$field->property}->value")
                : "\$this->{$field->property}";
            $toArrayLines[] = "            '{$field->snakeName}' => {$toArrayVal},";
        }

        $ctorLines[] = '        public int|string|null $id = null,';
        $fromArrayLines[] = "            id: isset(\$data['id']) && (is_int(\$data['id']) || is_string(\$data['id'])) ? \$data['id'] : null,";
        $withIdLines[] = '            id: $id,';
        $toArrayLines[] = "            'id' => \$this->id,";

        $importBlock = '';
        foreach (array_keys($imports) as $fqcn) {
            $importBlock .= "use {$fqcn};\n";
        }

        $ctorBody = implode("\n", $ctorLines);
        $fromBody = implode("\n", $fromArrayLines);
        $withIdBody = implode("\n", $withIdLines);
        $toArrayBody = implode("\n", $toArrayLines);

        $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\DTOs\Account;

{$importBlock}use Illuminate\Contracts\Support\Arrayable;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class UserProfileDTO implements Arrayable
{
    public function __construct(
{$ctorBody}
    ) {}

    /**
     * @param  array<string, mixed>  \$data
     */
    public static function fromArray(array \$data): self
    {
        return new self(
{$fromBody}
        );
    }

    public function withId(int|string \$id): self
    {
        return new self(
{$withIdBody}
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
{$toArrayBody}
        ];
    }
}
PHP;

        return new FieldPatchOutcome(
            label: 'DTO',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'App\\DTOs\\Account\\UserProfileDTO',
            newContent: $content."\n",
        );
    }

    private function buildRepositoryInterface(): FieldPatchOutcome
    {
        $path = app_path('Contracts/Account/UserProfileRepositoryInterface.php');
        $content = <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Contracts\Account;

use App\DTOs\Account\UserProfileDTO;

interface UserProfileRepositoryInterface
{
    public function findForUser(int $userId): ?UserProfileDTO;

    public function upsertForUser(int $userId, UserProfileDTO $dto): UserProfileDTO;
}
PHP;

        return new FieldPatchOutcome(
            label: 'Repository Interface',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'App\\Contracts\\Account\\UserProfileRepositoryInterface',
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildEloquentRepository(array $fields): FieldPatchOutcome
    {
        $path = app_path('Repositories/Account/EloquentUserProfileRepository.php');
        $toDtoLines = [];
        $toAttrLines = [];

        foreach ($fields as $field) {
            $col = $field->snakeName;
            $p = $field->property;

            if ($field->isEnum() && $field->enumFqcn !== null) {
                $fqcn = '\\'.ltrim($field->enumFqcn, '\\');
                $toDtoLines[] = $field->nullable
                    ? "            {$p}: \$model->{$col} instanceof {$fqcn} ? \$model->{$col} : (is_string(\$model->{$col}) || is_int(\$model->{$col}) ? {$fqcn}::tryFrom(\$model->{$col}) : null),"
                    : "            {$p}: \$model->{$col} instanceof {$fqcn} ? \$model->{$col} : {$fqcn}::from((string) \$model->{$col}),";
                $attrExpr = $field->nullable ? "\$dto->{$p}?->value" : "\$dto->{$p}->value";
            } else {
                $toDtoLines[] = match ($field->phpType) {
                    'int' => $field->nullable
                        ? "            {$p}: \$model->{$col} !== null ? (int) \$model->{$col} : null,"
                        : "            {$p}: (int) (\$model->{$col} ?? 0),",
                    'float' => $field->nullable
                        ? "            {$p}: \$model->{$col} !== null ? (float) \$model->{$col} : null,"
                        : "            {$p}: (float) (\$model->{$col} ?? 0.0),",
                    'bool' => "            {$p}: (bool) (\$model->{$col} ?? false),",
                    'array' => "            {$p}: is_array(\$model->{$col}) ? array_values(\$model->{$col}) : [],",
                    default => $field->nullable
                        ? "            {$p}: is_scalar(\$model->{$col}) && (string) \$model->{$col} !== '' ? (string) \$model->{$col} : null,"
                        : "            {$p}: is_scalar(\$model->{$col}) ? (string) \$model->{$col} : '',",
                };
                $attrExpr = "\$dto->{$p}";
            }

            $toAttrLines[] = "            '{$col}' => {$attrExpr},";
        }
        $toDtoLines[] = '            id: $model->id,';

        $toDtoBody = implode("\n", $toDtoLines);
        $toAttrBody = implode("\n", $toAttrLines);

        $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\Repositories\Account;

use App\Contracts\Account\UserProfileRepositoryInterface;
use App\DTOs\Account\UserProfileDTO;
use App\Models\UserProfile;

class EloquentUserProfileRepository implements UserProfileRepositoryInterface
{
    public function findForUser(int \$userId): ?UserProfileDTO
    {
        \$model = UserProfile::query()->where('user_id', \$userId)->first();

        return \$model instanceof UserProfile ? \$this->toDto(\$model) : null;
    }

    public function upsertForUser(int \$userId, UserProfileDTO \$dto): UserProfileDTO
    {
        \$model = UserProfile::query()->firstOrNew(['user_id' => \$userId]);
        \$model->forceFill(\$this->toAttributes(\$dto));
        \$model->user_id = \$userId;
        \$model->save();

        return \$this->toDto(\$model);
    }

    protected function toDto(UserProfile \$model): UserProfileDTO
    {
        return new UserProfileDTO(
{$toDtoBody}
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function toAttributes(UserProfileDTO \$dto): array
    {
        return [
{$toAttrBody}
        ];
    }
}
PHP;

        return new FieldPatchOutcome(
            label: 'Repository',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'App\\Repositories\\Account\\EloquentUserProfileRepository',
            newContent: $content."\n",
        );
    }

    private function buildService(): FieldPatchOutcome
    {
        $path = app_path('Services/Account/UserProfileService.php');
        $content = <<<'PHP'
<?php

declare(strict_types=1);

namespace App\Services\Account;

use App\Contracts\Account\UserProfileRepositoryInterface;
use App\DTOs\Account\UserProfileDTO;
use App\Repositories\Account\EloquentUserProfileRepository;

class UserProfileService
{
    private readonly UserProfileRepositoryInterface $repository;

    public function __construct(?UserProfileRepositoryInterface $repository = null)
    {
        $this->repository = $repository ?? app(EloquentUserProfileRepository::class);
    }

    public function forUser(int $userId): UserProfileDTO
    {
        return $this->repository->findForUser($userId) ?? new UserProfileDTO;
    }

    public function saveForUser(int $userId, UserProfileDTO $dto): UserProfileDTO
    {
        return $this->repository->upsertForUser($userId, $dto);
    }
}
PHP;

        return new FieldPatchOutcome(
            label: 'Service',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'App\\Services\\Account\\UserProfileService',
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildUpdatePersonalDataRequest(array $fields): FieldPatchOutcome
    {
        $path = app_path('UI/Requests/Account/UpdatePersonalDataRequest.php');
        $usesUnique = false;
        $mapLines = [];
        $ruleLines = [];
        $attrLines = [];
        $dtoArgLines = [];

        foreach ($fields as $field) {
            if (! $field->mutable || $field->readonly) {
                continue;
            }
            $compName = $field->isImage() ? $field->uploaderComponentName() : $field->componentName;
            $mapLines[] = "        '{$field->property}' => '{$compName}',";

            $parts = array_values(array_filter(explode('|', $field->validationRules)));
            $encoded = array_map(static fn (string $p): string => "'{$p}'", $parts);
            if ($field->unique) {
                $usesUnique = true;
                $encoded[] = "Rule::unique('user_profiles', '{$field->snakeName}')->ignore(Auth::id(), 'user_id')";
            }
            $ruleExpr = '['.implode(', ', $encoded).']';
            $ruleLines[] = "            '{$field->property}' => {$ruleExpr}, // Add custom App\\Rules\\* here if needed";
            $attrLines[] = "            '{$field->property}' => t('screens.account.personal_data.fields.{$field->snakeName}.label'),";

            $p = $field->property;
            $dtoArgLines[] = match ($field->phpType) {
                'int' => $field->nullable
                    ? "            {$p}: \$this->filled('{$p}') ? (int) \$this->input('{$p}') : null,"
                    : "            {$p}: (int) \$this->input('{$p}', 0),",
                'float' => $field->nullable
                    ? "            {$p}: \$this->filled('{$p}') ? (float) \$this->input('{$p}') : null,"
                    : "            {$p}: (float) \$this->input('{$p}', 0.0),",
                'bool' => "            {$p}: (bool) \$this->boolean('{$p}'),",
                'array' => "            {$p}: is_array(\$this->input('{$p}')) ? array_values(\$this->input('{$p}')) : [],",
                default => $field->nullable
                    ? "            {$p}: \$this->filled('{$p}') ? (string) \$this->input('{$p}') : null,"
                    : "            {$p}: (string) \$this->input('{$p}', ''),",
            };
        }

        $imports = [
            'App\\DTOs\\Account\\UserProfileDTO',
            'Idei\\Usim\\Http\\Requests\\UIRequest',
        ];
        if ($usesUnique) {
            $imports[] = 'Illuminate\\Support\\Facades\\Auth';
            $imports[] = 'Illuminate\\Validation\\Rule';
        }
        sort($imports);
        $importsBlock = implode("\n", array_map(static fn (string $f): string => "use {$f};", $imports));
        $mapBlock = implode("\n", $mapLines);
        $rulesBlock = implode("\n", $ruleLines);
        $attrsBlock = implode("\n", $attrLines);
        $dtoArgsBlock = implode("\n", $dtoArgLines);

        $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\UI\Requests\Account;

{$importsBlock}

/**
 * Validated request for `Account/PersonalData::onSavePersonalData()`.
 * Shares domain validation rules (e.g. `App\\Rules\\*`) with `RegisterRequest`.
 */
class UpdatePersonalDataRequest extends UIRequest
{
    protected bool \$toastFirstError = true;

    /**
     * @var array<string, string>
     */
    protected array \$map = [
{$mapBlock}
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
{$rulesBlock}
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
{$attrsBlock}
        ];
    }

    public function toDetailDto(): UserProfileDTO
    {
        return new UserProfileDTO(
{$dtoArgsBlock}
        );
    }
}
PHP;

        return new FieldPatchOutcome(
            label: 'UIRequest',
            path: $path,
            status: $this->filesystem->exists($path) ? 'created' : 'created',
            summary: 'App\\UI\\Requests\\Account\\UpdatePersonalDataRequest',
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildPersonalDataScreen(array $fields, bool $withRequest = false): FieldPatchOutcome
    {
        $path = rtrim($this->config->screensPath, '/\\').'/Account/PersonalData.php';
        $imports = [
            'App\\DTOs\\Account\\UserProfileDTO' => true,
            'App\\Services\\Account\\UserProfileService' => true,
            'Idei\\Usim\\Components\\Button' => true,
            'Idei\\Usim\\Components\\Container' => true,
            'Idei\\Usim\\Components\\NewLabel' => true,
            'Idei\\Usim\\Enums\\Visibility' => true,
            'Idei\\Usim\\Screen' => true,
            'Illuminate\\Support\\Facades\\Auth' => true,
        ];
        if ($withRequest) {
            $imports['App\\UI\\Requests\\Account\\UpdatePersonalDataRequest'] = true;
        }

        $propLines = [
            '    protected NewLabel $lbl_title;',
            '    protected Button $btn_save;',
        ];
        $hydrateLines = [];
        $resetLines = [];
        $clearLines = [];
        $extractLines = [];

        foreach ($fields as $field) {
            $widget = $this->widgets->get($field->widget);
            $compClass = $field->isImage() ? \Idei\Usim\Components\Uploader::class : $field->componentClass;
            $compName = $field->isImage() ? $field->uploaderComponentName() : $field->componentName;

            $imports[$compClass] = true;
            $propLines[] = '    protected '.class_basename($compClass).' $'.$compName.';';

            $h = trim($widget->buildHydrateStatement($field, forceReadOnly: false));
            if ($h !== '') {
                $hydrateLines[] = $this->indent($h, '        ');
            }
            $r = trim($widget->buildResetStatement($field));
            if ($r !== '') {
                $resetLines[] = $this->indent($r, '        ');
            }
            $c = trim($widget->buildClearErrorStatement($field));
            if ($c !== '') {
                $clearLines[] = $this->indent($c, '        ');
            }

            $extractLines[] = "            '{$field->property}' => \$params['{$compName}'] ?? \$params['{$field->property}'] ?? null,";
        }

        $importList = array_keys($imports);
        sort($importList);
        $importsBlock = implode("\n", array_map(static fn (string $f): string => "use {$f};", $importList));
        $propsBlock = implode("\n\n", $propLines);
        $hydrateBlock = implode("\n", $hydrateLines);
        $resetBlock = implode("\n", $resetLines);
        $clearBlock = implode("\n", $clearLines);
        $extractBlock = implode("\n", $extractLines);

        if ($withRequest) {
            $saveHandler = <<<'PHP'
    public function onSavePersonalData(UpdatePersonalDataRequest $request): void
    {
        $this->clearDetailValidationErrors();
        $userId = Auth::id();
        if (! is_numeric($userId)) {
            return;
        }

        $saved = $this->service->saveForUser((int) $userId, $request->toDetailDto());
        $this->hydrateDetailFields($saved);
        $this->toast(t('screens.account.personal_data.messages.saved'), 'success');
    }
PHP;
        } else {
            $saveHandler = <<<PHP
    /**
     * @param  array<string, mixed>  \$params
     */
    public function onSavePersonalData(array \$params): void
    {
        \$this->clearDetailValidationErrors();
        \$userId = Auth::id();
        if (! is_numeric(\$userId)) {
            return;
        }

        \$dto = UserProfileDTO::fromArray([
{$extractBlock}
        ]);

        \$saved = \$this->service->saveForUser((int) \$userId, \$dto);
        \$this->hydrateDetailFields(\$saved);
        \$this->toast(t('screens.account.personal_data.messages.saved'), 'success');
    }
PHP;
        }

        $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\UI\Screens\Account;

{$importsBlock}

/**
 * Self-service extended personal data Screen (`1:1` UserProfile).
 * Compatible with `php artisan usim:field add/remove Account/PersonalData ...`.
 */
class PersonalData extends Screen
{
    public static Visibility \$visibility = Visibility::AUTHENTICATED;

    public static ?string \$layout = 'default';

    public static ?string \$menuIcon = 'user';

{$propsBlock}

    public function __construct(
        private readonly UserProfileService \$service,
    ) {
        parent::__construct();
    }

    protected function startingUI(): Container
    {
        \$userId = Auth::id();
        if (is_numeric(\$userId)) {
            \$this->hydrateDetailFields(\$this->service->forUser((int) \$userId));
        } else {
            \$this->resetDetailFields();
        }

        return \$this->layoutContainer();
    }

    protected function hydrateDetailFields(object \$dto): void
    {
        if (! (\$dto instanceof UserProfileDTO)) {
            return;
        }

{$hydrateBlock}
    }

    protected function resetDetailFields(): void
    {
{$resetBlock}
    }

    protected function clearDetailValidationErrors(): void
    {
{$clearBlock}
    }

{$saveHandler}
}
PHP;

        return new FieldPatchOutcome(
            label: 'Screen PHP',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'App\\UI\\Screens\\Account\\PersonalData',
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildPersonalDataLayout(array $fields): FieldPatchOutcome
    {
        $path = rtrim($this->config->screensPath, '/\\').'/Account/personal-data.layout.yaml';
        $fieldBlocks = [];

        foreach ($fields as $field) {
            $raw = trim($this->widgets->get($field->widget)->buildYamlBlock($field, forceReadOnly: false));
            if ($raw !== '') {
                $fieldBlocks[] = $this->indent($raw, '            ');
            }
        }
        $fieldsYaml = implode("\n", $fieldBlocks);

        $yaml = <<<YAML
name: personal_data_wrapper
appearance: plain
width: full
padding: l
i18n: auto

grid:
  cols: [1fr]
  gap: m
  default_span: 1

  children:
    - cnt_detail_form:
        appearance: card
        max_width: 820
        center_horizontal: true
        padding: l
        grid:
          cols: [1fr, 1fr]
          gap: m
          default_span: 2
          children:
            - lbl_title: { span: 2, size: xl, font_weight: bold }
{$fieldsYaml}
            - cnt_form_actions:
                span: 2
                grid:
                  cols: [auto]
                  justify: end
                  children:
                    - btn_save: { style: primary, icon: save, action: save_personal_data }
YAML;

        return new FieldPatchOutcome(
            label: 'Layout YAML',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'personal-data.layout.yaml',
            newContent: $yaml."\n",
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildLangFile(array $fields, string $locale): FieldPatchOutcome
    {
        $path = lang_path("{$locale}/screens/account/personal_data.php");
        $isEs = strtolower($locale) === 'es';
        $fieldDict = [];

        foreach ($fields as $field) {
            $label = $field->humanLabel();
            $fieldDict[$field->snakeName] = $field->widget === 'checkbox' || $field->widget === 'image'
                ? ['label' => $label]
                : [
                    'label' => $label,
                    'placeholder' => $isEs ? "Ingresa {$label}" : "Enter {$label}",
                ];
        }

        $data = [
            'title' => $isEs ? 'Datos personales' : 'Personal data',
            'menu_label' => $isEs ? 'Datos personales' : 'Personal data',
            'labels' => [
                'title' => $isEs ? 'Datos personales' : 'Personal data',
            ],
            'actions' => [
                'save' => $isEs ? 'Guardar cambios' : 'Save changes',
            ],
            'fields' => $fieldDict,
            'messages' => [
                'saved' => $isEs ? 'Datos personales guardados correctamente.' : 'Personal data saved successfully.',
            ],
        ];

        $temp = sys_get_temp_dir().'/usim_extend_lang_'.uniqid().'.php';
        PhpArrayFileExporter::write($temp, $data);
        $content = $this->filesystem->get($temp);
        $this->filesystem->delete($temp);

        return new FieldPatchOutcome(
            label: "Lang ({$locale})",
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: "screens/account/personal_data.php ({$locale})",
            newContent: $content,
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildOnboardingGuard(array $fields): FieldPatchOutcome
    {
        $path = app_path('Support/UserProfileOnboardingGuard.php');
        $requiredChecks = [];

        foreach ($fields as $field) {
            if ($field->nullable) {
                continue;
            }
            $requiredChecks[] = "        if (empty(\$profile->{$field->snakeName})) {\n            return false;\n        }";
        }
        $checksBody = implode("\n\n", $requiredChecks);

        $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use App\Models\UserProfile;

/**
 * Checks whether an authenticated user has completed all required extended profile fields.
 */
final class UserProfileOnboardingGuard
{
    public static function isComplete(User \$user): bool
    {
        \$profile = \$user->profile;
        if (! (\$profile instanceof UserProfile)) {
            return false;
        }

{$checksBody}

        return true;
    }
}
PHP;

        return new FieldPatchOutcome(
            label: 'Onboarding Guard',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'App\\Support\\UserProfileOnboardingGuard',
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildFeatureTest(array $fields): FieldPatchOutcome
    {
        $path = base_path('tests/Feature/PersonalDataScreenTest.php');
        $first = $fields[0];
        $compName = $first->isImage() ? $first->uploaderComponentName() : $first->componentName;

        $content = <<<PHP
<?php

declare(strict_types=1);

use App\UI\Screens\Account\PersonalData;
use Tests\TestCase;

it('renders PersonalData screen for authenticated users', function () {
    /** @var TestCase \$this */
    \$user = \$this->createDefaultUser();
    \$this->actingAs(\$user);

    \$ui = uiScenario(\$this, PersonalData::class, ['reset' => true]);
    \$ui->component('{$compName}')->expect('visible')->toBeTrue();
    \$ui->assertNoIssues();
});
PHP;

        return new FieldPatchOutcome(
            label: 'Feature Test',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'tests/Feature/PersonalDataScreenTest.php',
            newContent: $content."\n",
        );
    }

    private function dtoPhpType(CrudFieldDescriptor $field): string
    {
        if ($field->isEnum() && $field->enumFqcn !== null) {
            $base = class_basename($field->enumFqcn);

            return $field->nullable ? "?{$base}" : $base;
        }

        return $field->nullable ? "?{$field->phpType}" : $field->phpType;
    }

    private function dtoDefaultExpr(CrudFieldDescriptor $field): string
    {
        if ($field->nullable) {
            return 'null';
        }
        if ($field->isEnum() && $field->enumFqcn !== null && enum_exists($field->enumFqcn)) {
            $cases = $field->enumFqcn::cases();
            if ($cases !== []) {
                return class_basename($field->enumFqcn).'::'.$cases[0]->name;
            }
        }

        return match ($field->phpType) {
            'int' => '0',
            'float' => '0.0',
            'bool' => 'false',
            'array' => '[]',
            default => "''",
        };
    }

    private function dtoFromArrayLine(CrudFieldDescriptor $field): string
    {
        $p = $field->property;
        $s = $field->snakeName;
        $lookup = $p === $s ? "(\$data['{$p}'] ?? null)" : "(\$data['{$p}'] ?? \$data['{$s}'] ?? null)";

        if ($field->isEnum() && $field->enumFqcn !== null) {
            $base = class_basename($field->enumFqcn);

            return $field->nullable
                ? "            {$p}: {$lookup} instanceof {$base} ? {$lookup} : (is_string({$lookup}) || is_int({$lookup}) ? {$base}::tryFrom({$lookup}) : null),"
                : "            {$p}: {$lookup} instanceof {$base} ? {$lookup} : ((is_string({$lookup}) || is_int({$lookup}) ? {$base}::tryFrom({$lookup}) : null) ?? {$this->dtoDefaultExpr($field)}),";
        }

        return match ($field->phpType) {
            'int' => $field->nullable
                ? "            {$p}: is_numeric({$lookup}) ? (int) {$lookup} : null,"
                : "            {$p}: is_numeric({$lookup}) ? (int) {$lookup} : 0,",
            'float' => $field->nullable
                ? "            {$p}: is_numeric({$lookup}) ? (float) {$lookup} : null,"
                : "            {$p}: is_numeric({$lookup}) ? (float) {$lookup} : 0.0,",
            'bool' => "            {$p}: (bool) ({$lookup} ?? false),",
            'array' => "            {$p}: is_array({$lookup}) ? array_values({$lookup}) : [],",
            default => $field->nullable
                ? "            {$p}: is_scalar({$lookup}) && (string) {$lookup} !== '' ? (string) {$lookup} : null,"
                : "            {$p}: is_scalar({$lookup}) ? (string) {$lookup} : '',",
        };
    }

    private function indent(string $block, string $spaces): string
    {
        $lines = explode("\n", str_replace("\r\n", "\n", $block));

        return implode("\n", array_map(static fn (string $l): string => $l === '' ? '' : $spaces.$l, $lines));
    }
}
