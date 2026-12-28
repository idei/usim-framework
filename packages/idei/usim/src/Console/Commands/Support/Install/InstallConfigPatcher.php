<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Install;

use Illuminate\Filesystem\Filesystem;

/**
 * Surgically patches a published `config/usim.php` file according to an `InstallPlan`,
 * updating `env()` defaults, `default_registering_role`, `units.structure`, `roles`,
 * and `permissions` while preserving comments and valid PHP syntax.
 */
final class InstallConfigPatcher
{
    /** @var array<string, string> */
    private const KNOWN_CLASS_IMPORTS = [
        'App\\UI\\Screens\\Home' => 'Home',
        'Idei\\Usim\\Screens\\Admin\\UsersManager' => 'UsersManager',
        'Idei\\Usim\\Screens\\Admin\\TranslateManager' => 'TranslateManager',
        'Idei\\Usim\\Screens\\Device\\KioskScreen' => 'KioskScreen',
        'Idei\\Usim\\Screens\\Registered' => 'Registered',
    ];

    public function __construct(
        private readonly Filesystem $files = new Filesystem,
    ) {}

    public function patch(string $configPath, InstallPlan $plan): void
    {
        if (! $this->files->isFile($configPath)) {
            return;
        }

        $contents = $this->files->get($configPath);
        $contents = $this->patchEnvDefaults($contents, $plan);
        $contents = $this->patchDefaultRegisteringRole($contents, $plan->defaultRegisteringRole());

        $usedImports = [];

        $structureCode = $this->formatPhpArray($plan->unitStructure(), 2, $usedImports);
        $contents = $this->replaceArrayValue($contents, ['units', 'structure'], $structureCode);

        if ($plan->roles !== []) {
            $rolesCode = $this->formatPhpArray($plan->roles, 1, $usedImports);
            $contents = $this->replaceArrayValue($contents, ['roles'], $rolesCode);
        }

        if ($plan->permissions !== []) {
            $permissionsCode = $this->formatPhpArray($plan->permissions, 1, $usedImports);
            $contents = $this->replaceArrayValue($contents, ['permissions'], $permissionsCode);
        }

        $contents = $this->ensureImports($contents, array_values(array_unique($usedImports)));

        $this->files->put($configPath, $contents);
    }

    private function patchEnvDefaults(string $contents, InstallPlan $plan): string
    {
        $boolDefaults = [
            'USIM_USERNAME_ENABLED' => $plan->usernameEnabled,
            'USIM_UNITS_ENABLED' => $plan->unitsEnabled(),
            'USIM_UNITS_ALLOW_ADMIN_MANAGEMENT' => $plan->unitsEnabled(),
            'USIM_UNITS_PREDEFINED' => $plan->unitsPredefined(),
            'USIM_SELF_MANAGED_UNITS_ENABLED' => $plan->selfManagedUnitsEnabled(),
            'USIM_DEVICES_ENABLED' => $plan->devicesEnabled,
            'USIM_DEVICES_API_KEYS_ENABLED' => $plan->deviceApiKeysEnabled,
            'USIM_DEVICES_PERSONAL_ENABLED' => $plan->personalDevicesEnabled,
            'USIM_I18N_MANAGEMENT_ENABLED' => $plan->i18nManagementEnabled,
            'USIM_INVITATIONS_ENABLED' => $plan->invitationsEnabled,
        ];

        foreach ($boolDefaults as $envKey => $value) {
            $literal = $value ? 'true' : 'false';
            $pattern = "/env\\('".preg_quote($envKey, '/')."',\\s*(?:true|false)\\)/";
            $updated = preg_replace($pattern, "env('{$envKey}', {$literal})", $contents);
            if (is_string($updated)) {
                $contents = $updated;
            }
        }

        $stringDefaults = [
            'USIM_REGISTRATION_MODE' => $plan->registrationMode(),
            'USIM_DEFAULT_UNIT' => $plan->defaultUnit(),
            'USIM_DEFAULT_DIRECT_ROLE' => $plan->defaultDirectRole(),
            'USIM_UNIT_MEMBERSHIP_POLICY' => $plan->membershipPolicy,
        ];

        foreach ($stringDefaults as $envKey => $value) {
            $escaped = addslashes($value);
            $pattern = "/env\\('".preg_quote($envKey, '/')."',\\s*'[^']*'\\)/";
            $updated = preg_replace($pattern, "env('{$envKey}', '{$escaped}')", $contents);
            if (is_string($updated)) {
                $contents = $updated;
            }
        }

        return $contents;
    }

    private function patchDefaultRegisteringRole(string $contents, string $role): string
    {
        $escaped = addslashes($role);
        $updated = preg_replace(
            "/('default_registering_role'\\s*=>\\s*)'[^']*'/",
            "\${1}'{$escaped}'",
            $contents,
            1
        );

        return is_string($updated) ? $updated : $contents;
    }

    /**
     * Replace the balanced `[...]` array literal assigned to the given nested key path
     * inside the root `return [...]` array of a PHP config file.
     *
     * @param  list<string>  $keyPath
     */
    private function replaceArrayValue(string $contents, array $keyPath, string $replacement): string
    {
        $tokens = token_get_all($contents);
        $offsets = $this->computeTokenOffsets($tokens);

        $rootBracketIdx = $this->findRootReturnArrayOpenBracket($tokens);
        if ($rootBracketIdx === null) {
            return $contents;
        }

        $span = $this->findNestedArraySpan($tokens, $rootBracketIdx, $keyPath);
        if ($span === null) {
            return $contents;
        }

        [$openIdx, $closeIdx] = $span;
        $startByte = $offsets[$openIdx];
        $closeToken = $tokens[$closeIdx];
        $closeLength = is_array($closeToken) ? strlen($closeToken[1]) : strlen($closeToken);
        $endByte = $offsets[$closeIdx] + $closeLength;

        return substr($contents, 0, $startByte).$replacement.substr($contents, $endByte);
    }

    /**
     * @param  list<string|array{0: int, 1: string, 2: int}>  $tokens
     * @return list<int>
     */
    private function computeTokenOffsets(array $tokens): array
    {
        $offsets = [];
        $pos = 0;
        foreach ($tokens as $token) {
            $offsets[] = $pos;
            $pos += is_array($token) ? strlen($token[1]) : strlen($token);
        }

        return $offsets;
    }

    /**
     * @param  list<string|array{0: int, 1: string, 2: int}>  $tokens
     */
    private function findRootReturnArrayOpenBracket(array $tokens): ?int
    {
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $tok = $tokens[$i];
            if (! is_array($tok) || $tok[0] !== T_RETURN) {
                continue;
            }

            $next = $this->nextSignificantTokenIndex($tokens, $i + 1);
            if ($next !== null && $tokens[$next] === '[') {
                return $next;
            }
        }

        return null;
    }

    /**
     * @param  list<string|array{0: int, 1: string, 2: int}>  $tokens
     * @param  list<string>  $keyPath
     * @return array{0: int, 1: int}|null
     */
    private function findNestedArraySpan(array $tokens, int $arrayOpenIdx, array $keyPath): ?array
    {
        $currentOpen = $arrayOpenIdx;

        foreach ($keyPath as $segment) {
            $valueOpen = $this->findDirectArrayValueBracket($tokens, $currentOpen, $segment);
            if ($valueOpen === null) {
                return null;
            }
            $currentOpen = $valueOpen;
        }

        $closeIdx = $this->findMatchingCloseBracket($tokens, $currentOpen);
        if ($closeIdx === null) {
            return null;
        }

        return [$currentOpen, $closeIdx];
    }

    /**
     * @param  list<string|array{0: int, 1: string, 2: int}>  $tokens
     */
    private function findDirectArrayValueBracket(array $tokens, int $arrayOpenIdx, string $targetKey): ?int
    {
        $closeIdx = $this->findMatchingCloseBracket($tokens, $arrayOpenIdx);
        if ($closeIdx === null) {
            return null;
        }

        $depth = 0;
        for ($i = $arrayOpenIdx + 1; $i < $closeIdx; $i++) {
            $tok = $tokens[$i];
            if ($tok === '[' || $tok === '(') {
                $depth++;

                continue;
            }
            if ($tok === ']' || $tok === ')') {
                $depth--;

                continue;
            }
            if ($depth !== 0) {
                continue;
            }

            if (! is_array($tok) || $tok[0] !== T_CONSTANT_ENCAPSED_STRING) {
                continue;
            }

            $key = $this->unquotePhpString($tok[1]);
            if ($key !== $targetKey) {
                continue;
            }

            $arrowIdx = $this->nextSignificantTokenIndex($tokens, $i + 1);
            if ($arrowIdx === null || ! is_array($tokens[$arrowIdx]) || $tokens[$arrowIdx][0] !== T_DOUBLE_ARROW) {
                continue;
            }

            $valueIdx = $this->nextSignificantTokenIndex($tokens, $arrowIdx + 1);
            if ($valueIdx !== null && $tokens[$valueIdx] === '[') {
                return $valueIdx;
            }
        }

        return null;
    }

    /**
     * @param  list<string|array{0: int, 1: string, 2: int}>  $tokens
     */
    private function findMatchingCloseBracket(array $tokens, int $openIdx): ?int
    {
        $count = count($tokens);
        $depth = 0;
        for ($i = $openIdx; $i < $count; $i++) {
            $tok = $tokens[$i];
            if ($tok === '[') {
                $depth++;
            } elseif ($tok === ']') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string|array{0: int, 1: string, 2: int}>  $tokens
     */
    private function nextSignificantTokenIndex(array $tokens, int $start): ?int
    {
        $count = count($tokens);
        for ($i = $start; $i < $count; $i++) {
            $tok = $tokens[$i];
            if (is_array($tok) && in_array($tok[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return $i;
        }

        return null;
    }

    private function unquotePhpString(string $literal): string
    {
        if (strlen($literal) < 2) {
            return $literal;
        }

        $quote = $literal[0];
        $inner = substr($literal, 1, -1);

        return $quote === "'"
            ? str_replace(["\\'", '\\\\'], ["'", '\\'], $inner)
            : stripcslashes($inner);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $usedImports
     */
    private function formatPhpArray(array $data, int $indentLevel, array &$usedImports): string
    {
        if ($data === []) {
            return '[]';
        }

        $isList = array_is_list($data);
        $indent = str_repeat('    ', $indentLevel);
        $childIndent = str_repeat('    ', $indentLevel + 1);

        // Keep short scalar lists on one line for readability
        if ($isList && $this->isShortScalarList($data)) {
            $items = array_map(
                fn (mixed $v): string => $this->formatPhpValue($v, $indentLevel + 1, $usedImports),
                $data
            );

            return '['.implode(', ', $items).']';
        }

        $lines = ['['];
        foreach ($data as $key => $value) {
            $formattedValue = $this->formatPhpValue($value, $indentLevel + 1, $usedImports);
            if ($isList) {
                $lines[] = "{$childIndent}{$formattedValue},";
            } else {
                $formattedKey = is_int($key) ? (string) $key : "'".addcslashes($key, "'\\")."'";
                $lines[] = "{$childIndent}{$formattedKey} => {$formattedValue},";
            }
        }
        $lines[] = "{$indent}]";

        return implode("\n", $lines);
    }

    /**
     * @param  list<string>  $usedImports
     */
    private function formatPhpValue(mixed $value, int $indentLevel, array &$usedImports): string
    {
        if (is_array($value)) {
            return $this->formatPhpArray($value, $indentLevel, $usedImports);
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        if ($value === null) {
            return 'null';
        }

        if (is_string($value)) {
            if (isset(self::KNOWN_CLASS_IMPORTS[$value])) {
                $usedImports[] = $value;

                return self::KNOWN_CLASS_IMPORTS[$value].'::class';
            }

            return "'".addcslashes($value, "'\\")."'";
        }

        return 'null';
    }

    /**
     * @param  list<mixed>  $data
     */
    private function isShortScalarList(array $data): bool
    {
        if (count($data) > 4) {
            return false;
        }

        $totalLength = 0;
        foreach ($data as $item) {
            if (is_array($item) || is_object($item)) {
                return false;
            }
            $pieceLen = match (true) {
                is_string($item) => strlen($item),
                is_int($item), is_float($item) => strlen((string) $item),
                is_bool($item) => $item ? 4 : 5,
                default => 4,
            };
            $totalLength += $pieceLen + 4;
        }

        return $totalLength <= 72;
    }

    /**
     * @param  list<string>  $fqcnList
     */
    private function ensureImports(string $contents, array $fqcnList): string
    {
        $missing = [];
        foreach ($fqcnList as $fqcn) {
            $statement = "use {$fqcn};";
            if (! str_contains($contents, $statement)) {
                $missing[] = $statement;
            }
        }

        if ($missing === []) {
            return $contents;
        }

        sort($missing);
        $importBlock = implode("\n", $missing)."\n";

        $updated = preg_replace('/(\nreturn\s*\[)/', "\n{$importBlock}$1", $contents, 1);

        return is_string($updated) ? $updated : $contents;
    }
}
