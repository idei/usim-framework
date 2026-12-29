<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Extend;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\FieldSpecificationParser;
use Idei\Usim\Console\Commands\Support\Fields\FieldPatchOutcome;
use Idei\Usim\Persistence\Support\PhpArrayFileExporter;
use Idei\Usim\Support\UsimConfig;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\NullableType;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\ParserFactory;
use Throwable;

/**
 * Wires decoupled `UserProfile` fields across secondary lifecycle surfaces:
 * - `Auth/Register` (`register.layout.yaml`, `Register.php`, `RegisterRequest.php`, partial `lang/`, Pest OTP test)
 * - `Admin/UsersManager` (Vendor-First `UserProfileUsersManagerExtension` or inherited Screen override)
 */
final class UserProfileSurfacePatcher
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly FieldSpecificationParser $parser,
        private readonly UsimConfig $config,
    ) {}

    /**
     * Resolve a comma-separated surface field list (e.g. `"cuil:readonly,birth_date"` or `"cuil:string(13):unique"` or `"*"`).
     *
     * @param  list<CrudFieldDescriptor>|null  $availableFields
     * @return list<array{field: CrudFieldDescriptor, readonly: bool}>
     */
    public function resolveProfileFieldDescriptors(
        string $rawSpec,
        ?array $availableFields = null,
        bool $defaultReadonly = false,
    ): array {
        $trimmed = trim($rawSpec);
        if ($trimmed === '') {
            return [];
        }

        $indexedAvailable = [];
        $sourceFields = $availableFields ?? $this->inspectExistingProfileDtoFields();
        foreach ($sourceFields as $descriptor) {
            $indexedAvailable[strtolower($descriptor->property)] = $descriptor;
            $indexedAvailable[strtolower($descriptor->snakeName)] = $descriptor;
        }

        $normalized = strtolower($trimmed);
        if ($normalized === '*' || $normalized === 'all') {
            if ($sourceFields === []) {
                throw new InvalidArgumentException('No UserProfile fields found to wire. Pass explicit field specs like "cuil:string(13):unique" or run `usim:extend user` first.');
            }

            return array_map(
                static fn (CrudFieldDescriptor $f): array => ['field' => $f, 'readonly' => $defaultReadonly],
                $sourceFields,
            );
        }

        $segments = array_values(array_filter(array_map('trim', explode(',', $trimmed))));
        $resolved = [];
        $seen = [];

        foreach ($segments as $segment) {
            [$cleanSegment, $readonly] = $this->extractSurfaceReadonlyFlag($segment, $defaultReadonly);
            $hasTypeSpec = str_contains($cleanSegment, ':');
            $lookupName = strtolower(trim(explode(':', $cleanSegment, 2)[0]));

            if ($lookupName === '' || isset($seen[$lookupName])) {
                continue;
            }

            if (! $hasTypeSpec) {
                $matched = $indexedAvailable[$lookupName] ?? $indexedAvailable[strtolower(Str::snake($lookupName))] ?? null;
                if ($matched === null) {
                    $availableNames = array_values(array_unique(array_map(
                        static fn (CrudFieldDescriptor $d): string => $d->snakeName,
                        $sourceFields,
                    )));
                    $hint = $availableNames !== []
                        ? ' Available fields: '.implode(', ', $availableNames).'.'
                        : ' No UserProfileDTO found yet; include a type like "cuil:string(13):unique".';
                    throw new InvalidArgumentException("Unknown profile field [{$cleanSegment}].{$hint}");
                }

                $resolved[] = ['field' => $matched, 'readonly' => $readonly];
                $seen[$lookupName] = true;

                continue;
            }

            $parsedList = $this->parser->parse($cleanSegment, defaultWhenNull: null);
            foreach ($parsedList as $parsed) {
                $key = strtolower($parsed->snakeName);
                if (isset($seen[$key])) {
                    continue;
                }
                $resolved[] = ['field' => $parsed, 'readonly' => $readonly];
                $seen[$key] = true;
            }
        }

        return $resolved;
    }

    /**
     * Patch planned (or existing on-disk) `auth:register` outcomes to capture and persist profile fields.
     *
     * @param  list<FieldPatchOutcome>  $baseOutcomes
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<string>  $locales
     * @return list<FieldPatchOutcome>
     */
    public function patchRegisterOutcomes(
        array $baseOutcomes,
        array $fields,
        array $locales,
        bool $includeI18n,
        bool $includeTest,
    ): array {
        if ($fields === []) {
            return $includeTest
                ? array_merge($baseOutcomes, [$this->buildRegisterBaselineTestOutcome()])
                : $baseOutcomes;
        }

        $appScreensPath = rtrim($this->config->screensPath, '/\\');
        $screenPath = $appScreensPath.'/Auth/Register.php';
        $yamlPath = $appScreensPath.'/Auth/register.layout.yaml';
        $requestPath = $this->resolveRequestsPath().'/Auth/RegisterRequest.php';

        $updated = [];
        foreach ($baseOutcomes as $outcome) {
            $normPath = $this->normalizePath($outcome->path);
            if ($normPath === $this->normalizePath($yamlPath)) {
                $source = $outcome->newContent ?? ($this->filesystem->exists($yamlPath) ? $this->filesystem->get($yamlPath) : '');
                $patched = $this->patchRegisterLayoutYaml($source, $fields);
                $updated[] = new FieldPatchOutcome(
                    label: $outcome->label,
                    path: $outcome->path,
                    status: $patched !== $source ? ($this->filesystem->exists($yamlPath) ? 'patched' : 'created') : $outcome->status,
                    summary: $patched !== $source
                        ? 'Added profile field(s) to register.layout.yaml: '.implode(', ', $this->fieldNames($fields))
                        : $outcome->summary,
                    newContent: $patched !== $source ? $patched : $outcome->newContent,
                );
            } elseif ($normPath === $this->normalizePath($screenPath)) {
                $source = $outcome->newContent ?? ($this->filesystem->exists($screenPath) ? $this->filesystem->get($screenPath) : '');
                $patched = $this->patchRegisterScreenPhp($source, $fields);
                $updated[] = new FieldPatchOutcome(
                    label: $outcome->label,
                    path: $outcome->path,
                    status: $patched !== $source ? ($this->filesystem->exists($screenPath) ? 'patched' : 'created') : $outcome->status,
                    summary: $patched !== $source
                        ? 'Wired afterRegistrationSucceeded() for: '.implode(', ', $this->fieldNames($fields))
                        : $outcome->summary,
                    newContent: $patched !== $source ? $patched : $outcome->newContent,
                );
            } elseif ($normPath === $this->normalizePath($requestPath)) {
                $source = $outcome->newContent ?? ($this->filesystem->exists($requestPath) ? $this->filesystem->get($requestPath) : '');
                $patched = $this->patchRegisterRequestPhp($source, $fields);
                $updated[] = new FieldPatchOutcome(
                    label: $outcome->label,
                    path: $outcome->path,
                    status: $patched !== $source ? ($this->filesystem->exists($requestPath) ? 'patched' : 'created') : $outcome->status,
                    summary: $patched !== $source
                        ? 'Added validation rules for: '.implode(', ', $this->fieldNames($fields))
                        : $outcome->summary,
                    newContent: $patched !== $source ? $patched : $outcome->newContent,
                );
            } else {
                $updated[] = $outcome;
            }
        }

        if ($includeI18n) {
            foreach ($locales as $locale) {
                $updated[] = $this->buildRegisterPartialLangOutcome($fields, $locale);
            }
        }

        if ($includeTest) {
            $updated[] = $this->buildRegisterExtendedTestOutcome($fields);
        }

        return $updated;
    }

    /**
     * Baseline OTP Pest test for `usim:extend auth:register --test` (when no `--profile-fields` are specified).
     */
    public function buildRegisterBaselineTestOutcome(): FieldPatchOutcome
    {
        $path = base_path('tests/Feature/Auth/ExtendedRegisterScreenTest.php');
        $content = <<<'PHP'
<?php

declare(strict_types=1);

use App\Models\User;
use App\UI\Screens\Auth\Register;
use Idei\Usim\Support\RoleAndPermissionSyncService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

beforeEach(function (): void {
    app(RoleAndPermissionSyncService::class)->sync();
    Mail::fake();
});

it('registers a user via the extended Register screen with inline email OTP verification', function (): void {
    /** @var TestCase $this */
    $email = 'extended.register@example.com';

    $ui = uiScenario($this, Register::class, ['reset' => true]);
    $ui->verifyEmail('email', $email);

    $response = $ui->click('btn_submit_register', [
        'name' => 'Extended User',
        'email' => $email,
        'password' => 'StrongPass1!',
        'accept_terms' => true,
    ]);

    $response->assertOk();
    expect($response->json('toast.type'))->toBe('success');
    expect(User::query()->where('email', $email)->exists())->toBeTrue();
    $ui->assertNoIssues();
});
PHP;

        return new FieldPatchOutcome(
            label: 'Register Test',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'tests/Feature/Auth/ExtendedRegisterScreenTest.php',
            newContent: $content."\n",
        );
    }

    /**
     * Patch planned (or existing on-disk) `admin:users-manager` outcomes to show/search/edit profile fields.
     *
     * @param  list<FieldPatchOutcome>  $baseOutcomes
     * @param  list<array{field: CrudFieldDescriptor, readonly: bool}>  $fieldEntries
     * @param  list<string>  $locales
     * @return list<FieldPatchOutcome>
     */
    public function patchUsersManagerOutcomes(
        array $baseOutcomes,
        array $fieldEntries,
        array $locales,
        bool $includeI18n,
    ): array {
        if ($fieldEntries === []) {
            return $baseOutcomes;
        }

        $appScreensPath = rtrim($this->config->screensPath, '/\\');
        $screenPath = $appScreensPath.'/Admin/UsersManager.php';
        $yamlPath = $appScreensPath.'/Admin/users-manager.layout.yaml';

        $updated = [];
        foreach ($baseOutcomes as $outcome) {
            $normPath = $this->normalizePath($outcome->path);
            if ($normPath === $this->normalizePath($yamlPath)) {
                $source = $outcome->newContent ?? ($this->filesystem->exists($yamlPath) ? $this->filesystem->get($yamlPath) : '');
                $patched = $this->patchUsersManagerLayoutYaml($source, $fieldEntries);
                $updated[] = new FieldPatchOutcome(
                    label: $outcome->label,
                    path: $outcome->path,
                    status: $patched !== $source ? ($this->filesystem->exists($yamlPath) ? 'patched' : 'created') : $outcome->status,
                    summary: $patched !== $source
                        ? 'Added extended profile fields inside cnt_extended_profile'
                        : $outcome->summary,
                    newContent: $patched !== $source ? $patched : $outcome->newContent,
                );
            } elseif ($normPath === $this->normalizePath($screenPath)) {
                $source = $outcome->newContent ?? ($this->filesystem->exists($screenPath) ? $this->filesystem->get($screenPath) : '');
                $patched = $this->patchUsersManagerScreenPhp($source, $fieldEntries);
                $updated[] = new FieldPatchOutcome(
                    label: $outcome->label,
                    path: $outcome->path,
                    status: $patched !== $source ? ($this->filesystem->exists($screenPath) ? 'patched' : 'created') : $outcome->status,
                    summary: $patched !== $source
                        ? 'Wired afterHydrateDetail()/afterResetDetail() hooks'
                        : $outcome->summary,
                    newContent: $patched !== $source ? $patched : $outcome->newContent,
                );
            } else {
                $updated[] = $outcome;
            }
        }

        if ($includeI18n) {
            foreach ($locales as $locale) {
                $updated[] = $this->buildUsersManagerPartialLangOutcome($fieldEntries, $locale);
            }
        }

        $updated[] = $this->buildUsersManagerExtensionClassOutcome($fieldEntries, searchOnly: true);

        return $updated;
    }

    /**
     * Build `App\Services\Account\UserProfileUsersManagerExtension` implementing `UserDetailExtensionInterface`.
     *
     * When `$searchOnly` is `true` (used with `admin:users-manager` override), `detailFieldsFor()` returns `[]`
     * so declarative YAML fields own rendering while `searchUserIds()` still powers list search.
     *
     * @param  list<array{field: CrudFieldDescriptor, readonly: bool}>  $fieldEntries
     */
    public function buildUsersManagerExtensionClassOutcome(
        array $fieldEntries,
        bool $searchOnly = false,
    ): FieldPatchOutcome {
        $path = app_path('Services/Account/UserProfileUsersManagerExtension.php');

        $detailLines = [];
        $searchLines = [];

        foreach ($fieldEntries as $entry) {
            $field = $entry['field'];
            $col = $field->snakeName;
            $prop = $field->property;
            $label = addslashes($field->humanLabel());
            $htmlType = $this->resolveHtmlInputType($field);

            if (! $searchOnly) {
                $valueExpr = match (true) {
                    $field->isEnum() => $field->nullable
                        ? "\$profile->{$prop}?->value ?? ''"
                        : "\$profile->{$prop}->value",
                    $field->phpType === 'bool' => "\$profile->{$prop} ? '1' : '0'",
                    $field->nullable => "(string) (\$profile->{$prop} ?? '')",
                    default => "(string) \$profile->{$prop}",
                };

                $detailLines[] = <<<PHP
            '{$col}' => [
                'label' => \$this->translateLabel('{$col}', '{$label}'),
                'value' => {$valueExpr},
                'type' => '{$htmlType}',
            ],
PHP;
            }

            if ($field->phpType === 'string' && ! in_array($field->widget, ['password', 'image', 'color'], true)) {
                $searchLines[] = "                    ->orWhere('{$col}', 'like', \$needle)";
            }
        }

        if ($searchOnly || $detailLines === []) {
            $detailBody = '        return [];';
            $classMembers = '';
            $helperMethods = '';
        } else {
            $detailItems = implode("\n", $detailLines);
            $detailBody = <<<PHP
        if (! is_numeric(\$userId)) {
            return [];
        }

        \$profile = \$this->profileService->forUser((int) \$userId);

        return [
{$detailItems}
        ];
PHP;
            $classMembers = <<<'PHP'
    private readonly UserProfileService $profileService;

    public function __construct(?UserProfileService $profileService = null)
    {
        $this->profileService = $profileService ?? app(UserProfileService::class);
    }

PHP;
            $helperMethods = <<<'PHP'

    private function translateLabel(string $field, string $fallback): string
    {
        $key = "screens.account.personal_data.fields.{$field}.label";
        $translated = t($key);

        return $translated !== '' && $translated !== $key ? $translated : $fallback;
    }
PHP;
        }

        if ($searchLines === []) {
            $searchBody = '        return [];';
        } else {
            // Convert first ->orWhere to ->where for clean SQL grouping
            $searchLines[0] = (string) preg_replace('/->orWhere\(/', '->where(', $searchLines[0], 1);
            $whereBody = implode("\n", $searchLines);
            $searchBody = <<<PHP
        \$trimmed = trim(\$search);
        if (\$trimmed === '') {
            return [];
        }

        \$needle = '%' . \$trimmed . '%';
        \$ids = UserProfile::query()
            ->where(function (\$query) use (\$needle): void {
                \$query
{$whereBody};
            })
            ->pluck('user_id')
            ->all();

        \$normalized = [];
        foreach (\$ids as \$id) {
            if (is_int(\$id) || is_string(\$id)) {
                \$normalized[] = \$id;
            }
        }

        return \$normalized;
PHP;
        }

        $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\Services\Account;

use App\Models\UserProfile;
use Idei\Usim\Contracts\UserDetailExtensionInterface;

/**
 * Surfaces and searches decoupled `UserProfile` attributes inside Vendor-First `Admin/UsersManager`.
 * Automatically discovered and bound by `UsimServiceProvider`.
 */
class UserProfileUsersManagerExtension implements UserDetailExtensionInterface
{
{$classMembers}    /**
     * @return array<string, array{label: string, value: string, type?: string}>
     */
    public function detailFieldsFor(int|string \$userId): array
    {
{$detailBody}
    }

    /**
     * @return list<int|string>
     */
    public function searchUserIds(string \$search): array
    {
{$searchBody}
    }{$helperMethods}
}
PHP;

        return new FieldPatchOutcome(
            label: 'UsersManager Ext',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: $searchOnly
                ? 'App\\Services\\Account\\UserProfileUsersManagerExtension (search integration)'
                : 'App\\Services\\Account\\UserProfileUsersManagerExtension',
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function patchRegisterLayoutYaml(string $source, array $fields): string
    {
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $blocks = [];

        foreach ($fields as $field) {
            $name = $field->snakeName;
            if (preg_match('/^\s*-\s+'.preg_quote($name, '/').'\s*:/m', $source) === 1) {
                continue;
            }

            $htmlType = $this->resolveHtmlInputType($field);
            $required = $field->nullable ? 'false' : 'true';
            $lines = [
                "    - {$name}:",
                "        label: .{$name}.label",
                "        placeholder: .{$name}.placeholder",
                "        type: {$htmlType}",
                "        required: {$required}",
            ];
            if ($field->maxLength !== null) {
                $lines[] = "        maxlength: {$field->maxLength}";
            }
            $lines[] = '        autocomplete: "off"';
            $lines[] = '        width: full';
            $blocks[] = implode($newline, $lines);
        }

        if ($blocks === []) {
            return $source;
        }

        $insertBlock = implode($newline, $blocks).$newline;

        foreach (['email', 'password'] as $anchor) {
            $needle = "{$newline}    - {$anchor}:{$newline}";
            $pos = strpos($source, $needle);
            if ($pos !== false) {
                $offset = $pos + strlen($newline);

                return substr($source, 0, $offset).$insertBlock.substr($source, $offset);
            }
        }

        return rtrim($source).$newline.$insertBlock;
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function patchRegisterScreenPhp(string $source, array $fields): string
    {
        $propLines = [];
        $dtoArgs = [];
        $extractLines = [];
        $localFillLines = [];
        $neededImports = [
            'App\\DTOs\\Account\\UserProfileDTO',
            'App\\Services\\Account\\UserProfileService',
            'Idei\\Usim\\Components\\Input',
            'Idei\\Usim\\DTOs\\RegistrationResult',
            'Idei\\Usim\\Http\\Requests\\Auth\\RegisterRequest as BaseRegisterRequest',
            'Illuminate\\Database\\Eloquent\\Model',
        ];

        foreach ($fields as $field) {
            $name = $field->snakeName;
            $prop = $field->property;
            $propLines[] = "    protected Input \${$name};";

            if ($field->phpType === 'int') {
                $extractLines[] = "        \${$prop} = \$request->validated('{$name}');";
                $dtoArgs[] = $field->nullable
                    ? "            {$prop}: is_numeric(\${$prop}) ? (int) \${$prop} : null,"
                    : "            {$prop}: is_numeric(\${$prop}) ? (int) \${$prop} : 0,";
            } elseif ($field->phpType === 'float') {
                $extractLines[] = "        \${$prop} = \$request->validated('{$name}');";
                $dtoArgs[] = $field->nullable
                    ? "            {$prop}: is_numeric(\${$prop}) ? (float) \${$prop} : null,"
                    : "            {$prop}: is_numeric(\${$prop}) ? (float) \${$prop} : 0.0,";
            } elseif ($field->phpType === 'bool') {
                $extractLines[] = "        \${$prop} = \$request->validated('{$name}');";
                $dtoArgs[] = "            {$prop}: (bool) \${$prop},";
            } else {
                $extractLines[] = "        \${$prop} = \$request->validated('{$name}');";
                $dtoArgs[] = $field->nullable
                    ? "            {$prop}: is_string(\${$prop}) && \${$prop} !== '' ? \${$prop} : null,"
                    : "            {$prop}: is_string(\${$prop}) ? \${$prop} : '',";
            }

            if ($field->widget === 'date') {
                $localFillLines[] = "            \$this->{$name}->value('1990-01-01');";
            } elseif ($field->maxLength === 13) {
                $localFillLines[] = "            // Set a valid local sample value for {$name} if desired.";
            }
        }

        $hasCustomBody = str_contains($source, 'function afterRegistrationSucceeded(');
        if (! $hasCustomBody) {
            if ($localFillLines !== []) {
                $neededImports[] = 'Idei\\Usim\\Components\\Container';
                sort($neededImports);
                $localLines = implode("\n", $localFillLines);
                $startingUiBlock = <<<PHP

    protected function startingUI(): Container
    {
        \$container = parent::startingUI();

        if (config('app.env') === 'local') {
{$localLines}
        }

        return \$container;
    }
PHP;
            } else {
                sort($neededImports);
                $startingUiBlock = '';
            }

            $imports = implode("\n", array_map(static fn (string $f): string => "use {$f};", $neededImports));
            $props = implode("\n\n", $propLines);
            $extracts = implode("\n", $extractLines);
            $dtoBody = implode("\n", $dtoArgs);

            $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\UI\Screens\Auth;

{$imports}
use Idei\Usim\Screens\Auth\Register as BaseRegister;

/**
 * Application override for Idei\Usim\Screens\Auth\Register.
 *
 * Inherited properties, validation, and handlers continue to run from vendor.
 * Extended UserProfile fields are persisted cleanly in `afterRegistrationSucceeded()`.
 */
class Register extends BaseRegister
{
{$props}
{$startingUiBlock}

    /**
     * Keep BaseRegisterRequest as parameter type to preserve PHP LSP.
     * At runtime, \$request is your App\UI\Requests\Auth\RegisterRequest instance.
     *
     * @param  array{roles: list<string>, unit: string}  \$onboarding
     */
    protected function afterRegistrationSucceeded(
        BaseRegisterRequest \$request,
        RegistrationResult \$result,
        array \$onboarding,
    ): void {
        \$user = \$result->user;
        \$userId = \$user instanceof Model ? \$user->getKey() : null;

        if (! is_numeric(\$userId)) {
            return;
        }

{$extracts}

        app(UserProfileService::class)->saveForUser(
            (int) \$userId,
            new UserProfileDTO(
{$dtoBody}
            ),
        );
    }
}
PHP;

            return $content."\n";
        }

        // If the app already customized Register.php, inject any missing property declarations safely.
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $missingProps = [];
        foreach ($fields as $field) {
            $name = $field->snakeName;
            if (preg_match('/protected\s+Input\s+\$'.preg_quote($name, '/').'\s*;/', $source) !== 1) {
                $missingProps[] = "    protected Input \${$name};";
            }
        }
        if ($missingProps === []) {
            return $source;
        }

        return (string) preg_replace(
            '/(class\s+Register\s+extends\s+\w+\s*\{\r?\n)/',
            '$1'.implode($newline, $missingProps).$newline.$newline,
            $source,
            1,
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function patchRegisterRequestPhp(string $source, array $fields): string
    {
        $hasCustomProps = str_contains($source, 'public protected(set)');
        if (! $hasCustomProps && str_contains($source, '// \'custom_field\' => \'input_custom_field\',')) {
            $propLines = [];
            $mergeLines = [];
            $ruleLines = [];
            $messageLines = [];
            $attrLines = [];

            foreach ($fields as $field) {
                $name = $field->snakeName;
                $propType = $this->requestPropType($field);
                $default = $this->requestPropDefault($field);
                $propLines[] = "    public protected(set) {$propType} \${$name} = {$default};";

                if ($field->phpType === 'string') {
                    $mergeLines[] = "            '{$name}' => is_string(\$this->input('{$name}')) ? trim(\$this->input('{$name}')) : ".($field->nullable ? 'null' : "''").',';
                }

                $rules = $this->buildValidationRuleList($field, uniqueTable: 'user_profiles');
                $ruleLines[] = "            '{$name}' => {$rules}, // Add custom App\\Rules\\* here if needed";

                if ($field->unique) {
                    $messageLines[] = "            '{$name}.unique' => t('screens.auth.register.{$name}.taken'),";
                }

                $attrLines[] = "            '{$name}' => t('screens.auth.register.{$name}.label'),";
            }

            $propsBlock = implode("\n\n", $propLines);
            $rulesBlock = implode("\n", $ruleLines);
            $attrsBlock = implode("\n", $attrLines);

            $prepareBlock = '';
            if ($mergeLines !== []) {
                $merges = implode("\n", $mergeLines);
                $prepareBlock = <<<PHP

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        \$this->merge([
{$merges}
        ]);
    }
PHP;
            }

            $messagesBlock = '';
            if ($messageLines !== []) {
                $messages = implode("\n", $messageLines);
                $messagesBlock = <<<PHP

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return array_merge(parent::messages(), [
{$messages}
        ]);
    }
PHP;
            }

            $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\UI\Requests\Auth;

use Idei\Usim\Http\Requests\Auth\RegisterRequest as BaseRegisterRequest;

/**
 * Application override for Idei\Usim\Http\Requests\Auth\RegisterRequest.
 *
 * Automatically injected into the vendor Screen handler by UsimServiceProvider.
 * Extend `rules()`, `messages()`, or `attributes()` while preserving `parent::` entries.
 */
class RegisterRequest extends BaseRegisterRequest
{
{$propsBlock}
{$prepareBlock}

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_merge(parent::rules(), [
{$rulesBlock}
        ]);
    }
{$messagesBlock}

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return array_merge(parent::attributes(), [
{$attrsBlock}
        ]);
    }
}
PHP;

            return $content."\n";
        }

        return $source;
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildRegisterPartialLangOutcome(array $fields, string $locale): FieldPatchOutcome
    {
        $path = lang_path("{$locale}/screens/auth/register.php");
        $isEs = strtolower($locale) === 'es';
        $data = $this->filesystem->exists($path) ? PhpArrayFileExporter::load($path) : [];

        foreach ($fields as $field) {
            $name = $field->snakeName;
            if (array_key_exists($name, $data)) {
                continue;
            }
            $label = $field->humanLabel();
            $entry = [
                'label' => $label,
                'placeholder' => $isEs ? "Ingresa {$label}" : "Enter {$label}",
            ];
            if ($field->unique) {
                $entry['taken'] = $isEs
                    ? "Este {$label} ya está registrado."
                    : "This {$label} is already registered.";
            }
            $data[$name] = $entry;
        }

        return new FieldPatchOutcome(
            label: "Register Lang ({$locale})",
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: "Partial screens/auth/register.php ({$locale})",
            newContent: $this->exportArray($data),
        );
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     */
    private function buildRegisterExtendedTestOutcome(array $fields): FieldPatchOutcome
    {
        $path = base_path('tests/Feature/Auth/ExtendedRegisterScreenTest.php');
        $first = $fields[0];

        $extraParams = [];
        $assertions = [];
        foreach ($fields as $field) {
            $val = $this->sampleValidValuePhp($field, 1);
            $extraParams[] = "        '{$field->snakeName}' => {$val},";
            $assertions[] = "    expect(\$profile->{$field->snakeName})->toBe({$val});";
        }
        $extraParamsBody = implode("\n", $extraParams);
        $assertionsBody = implode("\n", $assertions);

        $uniqueTest = '';
        if ($first->unique) {
            $uniqueTest = <<<PHP


it('rejects duplicate {$first->snakeName} values on Register', function (): void {
    /** @var TestCase \$this */
    \$firstEmail = 'first.user@example.com';
    \$ui1 = uiScenario(\$this, Register::class, ['reset' => true]);
    \$ui1->verifyEmail('email', \$firstEmail);
    \$ui1->click('btn_submit_register', [
        'name' => 'First User',
        'email' => \$firstEmail,
        'password' => 'StrongPass1!',
        'accept_terms' => true,
{$extraParamsBody}
    ])->assertOk();

    \$secondEmail = 'second.user@example.com';
    \$ui2 = uiScenario(\$this, Register::class, ['reset' => true]);
    \$ui2->verifyEmail('email', \$secondEmail);
    \$res = \$ui2->click('btn_submit_register', [
        'name' => 'Second User',
        'email' => \$secondEmail,
        'password' => 'StrongPass1!',
        'accept_terms' => true,
{$extraParamsBody}
    ]);

    \$res->assertOk();
    expect(\$ui2->componentData('{$first->snakeName}')['error'] ?? null)->not->toBeEmpty();
    expect(User::query()->where('email', \$secondEmail)->exists())->toBeFalse();
});
PHP;
        }

        $requiredExpect = $first->nullable ? 'false' : 'true';
        $content = <<<PHP
<?php

declare(strict_types=1);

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

it('exposes extended {$first->snakeName} input on Register and persists UserProfile on submit', function (): void {
    /** @var TestCase \$this */
    \$email = 'extended.register@example.com';

    \$ui = uiScenario(\$this, Register::class, ['reset' => true]);
    \$ui->component('{$first->snakeName}')->expect('type')->toBe('input');
    \$ui->component('{$first->snakeName}')->expect('required')->toBe({$requiredExpect});

    \$ui->verifyEmail('email', \$email);

    \$response = \$ui->click('btn_submit_register', [
        'name' => 'Extended User',
        'email' => \$email,
        'password' => 'StrongPass1!',
        'accept_terms' => true,
{$extraParamsBody}
    ]);

    \$response->assertOk();
    expect(\$response->json('toast.type'))->toBe('success');

    \$user = User::query()->where('email', \$email)->first();
    expect(\$user)->not->toBeNull();

    \$profile = UserProfile::query()->where('user_id', \$user?->getKey())->first();
    expect(\$profile)->not->toBeNull();
{$assertionsBody}
    \$ui->assertNoIssues();
});{$uniqueTest}
PHP;

        return new FieldPatchOutcome(
            label: 'Register Test',
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: 'tests/Feature/Auth/ExtendedRegisterScreenTest.php',
            newContent: $content."\n",
        );
    }

    /**
     * @param  list<array{field: CrudFieldDescriptor, readonly: bool}>  $fieldEntries
     */
    private function patchUsersManagerLayoutYaml(string $source, array $fieldEntries): string
    {
        $newline = str_contains($source, "\r\n") ? "\r\n" : "\n";
        $lines = [];

        foreach ($fieldEntries as $entry) {
            $field = $entry['field'];
            $readonly = $entry['readonly'];
            $compName = $field->componentName;
            if (preg_match('/^\s*-\s+'.preg_quote($compName, '/').'\s*:/m', $source) === 1) {
                continue;
            }
            $htmlType = $this->resolveHtmlInputType($field);
            $roStr = $readonly ? 'true' : 'false';
            $lines[] = "                    - {$compName}: { span: 1, label: .fields.{$field->snakeName}.label, type: {$htmlType}, readonly: {$roStr}, width: full }";
        }

        if ($lines === []) {
            return $source;
        }

        $childrenBlock = implode($newline, $lines);

        if (preg_match('/(cnt_extended_profile:.*?grid:.*?children:\s*)\[\]/s', $source) === 1) {
            return (string) preg_replace(
                '/(cnt_extended_profile:.*?grid:.*?children:\s*)\[\]/s',
                '$1'.$newline.$childrenBlock,
                $source,
                1,
            );
        }

        if (preg_match('/(cnt_extended_profile:.*?grid:.*?children:\r?\n(?:[ \t]*- .*\r?\n)*)/s', $source) === 1) {
            return (string) preg_replace(
                '/(cnt_extended_profile:.*?grid:.*?children:\r?\n(?:[ \t]*- .*\r?\n)*)/s',
                '$1'.$childrenBlock.$newline,
                $source,
                1,
            );
        }

        return $source;
    }

    /**
     * @param  list<array{field: CrudFieldDescriptor, readonly: bool}>  $fieldEntries
     */
    private function patchUsersManagerScreenPhp(string $source, array $fieldEntries): string
    {
        $hasEditable = false;
        $propLines = [];
        $hydrateLines = [];
        $resetLines = [];
        $saveArgs = [];

        foreach ($fieldEntries as $entry) {
            $field = $entry['field'];
            $readonly = $entry['readonly'];
            $compName = $field->componentName;
            $prop = $field->property;

            $propLines[] = "    protected Input \${$compName};";
            $hydrateLines[] = $field->nullable
                ? "        \$this->{$compName}->value(\$profile->{$prop} !== null ? (string) \$profile->{$prop} : '');"
                : "        \$this->{$compName}->value((string) \$profile->{$prop});";
            $resetLines[] = "        \$this->{$compName}->value('');";

            if (! $readonly) {
                $hasEditable = true;
                $saveArgs[] = "            '{$prop}' => \$params['{$compName}'] ?? \$current->{$prop},";
            } else {
                $saveArgs[] = "            '{$prop}' => \$current->{$prop},";
            }
        }

        if (str_contains($source, 'function afterHydrateDetail(')) {
            return $source;
        }

        $props = implode("\n\n", $propLines);
        $hydrates = implode("\n", $hydrateLines);
        $resets = implode("\n", $resetLines);

        $saveMethod = '';
        if ($hasEditable) {
            $argsBody = implode("\n", $saveArgs);
            $saveMethod = <<<PHP

    /**
     * @param  array<string, mixed>  \$params
     */
    protected function afterSaveDetail(UserDetailDTO \$dto, array \$params): void
    {
        if (! is_numeric(\$dto->id)) {
            return;
        }

        \$service = app(UserProfileService::class);
        \$current = \$service->forUser((int) \$dto->id);
        \$updated = UserProfileDTO::fromArray(array_merge(\$current->toArray(), [
{$argsBody}
        ]));

        \$service->saveForUser((int) \$dto->id, \$updated);
    }
PHP;
        }

        $imports = [
            'App\\Services\\Account\\UserProfileService',
            'Idei\\Usim\\Components\\Input',
            'Idei\\Usim\\DTOs\\Admin\\UserDetailDTO',
            'Idei\\Usim\\Screens\\Admin\\UsersManager as BaseUsersManager',
        ];
        if ($hasEditable) {
            array_unshift($imports, 'App\\DTOs\\Account\\UserProfileDTO');
        }
        $importsBlock = implode("\n", array_map(static fn (string $f): string => "use {$f};", $imports));

        $content = <<<PHP
<?php

declare(strict_types=1);

namespace App\UI\Screens\Admin;

{$importsBlock}

/**
 * Application override for Idei\Usim\Screens\Admin\UsersManager.
 *
 * Inherited Master-Detail flow continues to run from vendor.
 * Extended UserProfile fields are hydrated inside `cnt_extended_profile`.
 */
class UsersManager extends BaseUsersManager
{
{$props}

    protected function afterHydrateDetail(UserDetailDTO \$dto): void
    {
        if (! is_numeric(\$dto->id)) {
            return;
        }

        \$profile = app(UserProfileService::class)->forUser((int) \$dto->id);
{$hydrates}
    }

    protected function afterResetDetail(): void
    {
{$resets}
    }
{$saveMethod}
}
PHP;

        return $content."\n";
    }

    /**
     * @param  list<array{field: CrudFieldDescriptor, readonly: bool}>  $fieldEntries
     */
    private function buildUsersManagerPartialLangOutcome(array $fieldEntries, string $locale): FieldPatchOutcome
    {
        $path = lang_path("{$locale}/screens/admin/users_manager.php");
        $data = $this->filesystem->exists($path) ? PhpArrayFileExporter::load($path) : [];
        $fields = is_array($data['fields'] ?? null) ? $data['fields'] : [];

        foreach ($fieldEntries as $entry) {
            $field = $entry['field'];
            if (! array_key_exists($field->snakeName, $fields)) {
                $fields[$field->snakeName] = ['label' => $field->humanLabel()];
            }
        }

        $data['fields'] = $fields;

        return new FieldPatchOutcome(
            label: "UsersManager Lang ({$locale})",
            path: $path,
            status: $this->filesystem->exists($path) ? 'patched' : 'created',
            summary: "Partial screens/admin/users_manager.php ({$locale})",
            newContent: $this->exportArray($data),
        );
    }

    /**
     * @return list<CrudFieldDescriptor>
     */
    private function inspectExistingProfileDtoFields(): array
    {
        $dtoPath = rtrim($this->config->dtosPath, '/\\').'/Account/UserProfileDTO.php';
        if (! $this->filesystem->exists($dtoPath)) {
            return [];
        }

        try {
            $parser = (new ParserFactory)->createForNewestSupportedVersion();
            $stmts = $parser->parse($this->filesystem->get($dtoPath));
        } catch (Throwable) {
            return [];
        }

        if ($stmts === null) {
            return [];
        }

        $body = $stmts;
        foreach ($stmts as $stmt) {
            if ($stmt instanceof Namespace_) {
                $body = $stmt->stmts;
                break;
            }
        }

        $fields = [];
        foreach ($body as $stmt) {
            if (! $stmt instanceof Class_) {
                continue;
            }
            foreach ($stmt->stmts as $member) {
                if (! $member instanceof ClassMethod || $member->name->toString() !== '__construct') {
                    continue;
                }
                foreach ($member->params as $param) {
                    if (! ($param->var instanceof Variable) || ! is_string($param->var->name)) {
                        continue;
                    }
                    $name = $param->var->name;
                    if ($name === 'id') {
                        continue;
                    }

                    $nullable = $param->type instanceof NullableType;
                    $baseType = $param->type instanceof NullableType ? $param->type->type : $param->type;
                    $typeName = $baseType instanceof Identifier ? $baseType->toString() : 'string';
                    $specToken = match ($typeName) {
                        'int' => 'int',
                        'float' => 'float',
                        'bool' => 'bool',
                        default => 'string',
                    };
                    if ($nullable && $specToken !== 'bool') {
                        $specToken .= '?';
                    }

                    foreach ($this->parser->parse("{$name}:{$specToken}", defaultWhenNull: null) as $parsed) {
                        $fields[] = $parsed;
                    }
                }
            }
        }

        return $fields;
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function extractSurfaceReadonlyFlag(string $segment, bool $defaultReadonly): array
    {
        $parts = array_map('trim', explode(':', $segment));
        $last = strtolower($parts[count($parts) - 1]);

        if (count($parts) > 1 && ($last === 'readonly' || $last === 'editable')) {
            array_pop($parts);

            return [implode(':', $parts), $last === 'readonly'];
        }

        return [$segment, $defaultReadonly];
    }

    private function resolveHtmlInputType(CrudFieldDescriptor $field): string
    {
        return match ($field->widget) {
            'email' => 'email',
            'password' => 'password',
            'url' => 'url',
            'tel' => 'tel',
            'date' => 'date',
            'datetime' => 'datetime-local',
            'time' => 'time',
            'color' => 'color',
            'number' => 'number',
            default => 'text',
        };
    }

    private function requestPropType(CrudFieldDescriptor $field): string
    {
        return $field->nullable ? "?{$field->phpType}" : $field->phpType;
    }

    private function requestPropDefault(CrudFieldDescriptor $field): string
    {
        if ($field->nullable) {
            return 'null';
        }

        return match ($field->phpType) {
            'int' => '0',
            'float' => '0.0',
            'bool' => 'false',
            'array' => '[]',
            default => "''",
        };
    }

    private function buildValidationRuleList(
        CrudFieldDescriptor $field,
        string $uniqueTable,
    ): string {
        $parts = array_values(array_filter(explode('|', $field->validationRules)));
        $encoded = array_map(static fn (string $p): string => "'{$p}'", $parts);
        if ($field->unique) {
            $encoded[] = "'unique:{$uniqueTable},{$field->snakeName}'";
        }

        return '['.implode(', ', $encoded).']';
    }

    private function sampleValidValuePhp(CrudFieldDescriptor $field, int $index): string
    {
        return match (true) {
            $field->widget === 'date' => "'199{$index}-05-1{$index}'",
            $field->widget === 'email' => "'sample{$index}@example.com'",
            $field->widget === 'tel' => "'+54-11-5555-000{$index}'",
            $field->phpType === 'int' => (string) (100 + $index),
            $field->phpType === 'float' => (string) (10.5 + $index),
            $field->phpType === 'bool' => 'true',
            $field->maxLength !== null => "'".str_pad((string) $index, $field->maxLength, 'A', STR_PAD_LEFT)."'",
            default => "'sample-{$index}'",
        };
    }

    /**
     * @param  list<CrudFieldDescriptor>  $fields
     * @return list<string>
     */
    private function fieldNames(array $fields): array
    {
        return array_map(static fn (CrudFieldDescriptor $f): string => $f->snakeName, $fields);
    }

    private function resolveRequestsPath(): string
    {
        $configured = config('usim.requests_namespace', 'App\\UI\\Requests');
        if (is_string($configured) && str_starts_with(ltrim($configured, '\\'), 'App\\')) {
            $relative = str_replace('\\', '/', substr(ltrim($configured, '\\'), 4));

            return app_path($relative);
        }

        return app_path('UI/Requests');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function exportArray(array $data): string
    {
        $temp = sys_get_temp_dir().'/usim_extend_lang_'.uniqid().'.php';
        PhpArrayFileExporter::write($temp, $data);
        $content = $this->filesystem->get($temp);
        $this->filesystem->delete($temp);

        return $content;
    }

    private function normalizePath(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
