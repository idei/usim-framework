<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

/**
 * Resolves visibility enums and vendor-first page layout declarations for scaffolded Screens.
 */
class ScreenLayoutResolver
{
    /**
     * Supported visibility values for `--visibility=...` matching `Idei\Usim\Enums\Visibility`.
     *
     * @var array<string, string>
     */
    public const VISIBILITY_ENUM_MAP = [
        'public' => 'PUBLIC',
        'authenticated' => 'AUTHENTICATED',
        'auth' => 'AUTHENTICATED',
        'guest' => 'GUEST',
    ];

    public function resolveVisibilityEnum(string $visibility): ?string
    {
        $normalized = strtolower(trim($visibility));

        return self::VISIBILITY_ENUM_MAP[$normalized] ?? null;
    }

    /**
     * Normalize a `--layout=...` option into its PHP declaration and optional `use` import.
     */
    public function resolve(?string $rawLayout, string $type): LayoutDeclaration
    {
        if ($rawLayout === null || trim($rawLayout) === '') {
            return $this->resolveDefaultForType($type);
        }

        return $this->resolveExplicit(trim($rawLayout));
    }

    private function resolveDefaultForType(string $type): LayoutDeclaration
    {
        return match ($type) {
            'workspace' => new LayoutDeclaration(
                declaration: "public static ?string \$layout = 'workbench';",
                import: null,
                normalized: 'workbench',
            ),
            'modal', 'kiosk' => new LayoutDeclaration(
                declaration: 'public static ?string $layout = null;',
                import: null,
                normalized: 'none',
            ),
            default => new LayoutDeclaration(
                declaration: "public static ?string \$layout = 'default';",
                import: null,
                normalized: 'default',
            ),
        };
    }

    private function resolveExplicit(string $trimmed): LayoutDeclaration
    {
        $lower = strtolower($trimmed);

        return match ($lower) {
            'none', 'null' => new LayoutDeclaration(
                declaration: 'public static ?string $layout = null;',
                import: null,
                normalized: 'none',
            ),
            'default', 'workbench', 'main' => new LayoutDeclaration(
                declaration: "public static ?string \$layout = '{$lower}';",
                import: null,
                normalized: $lower,
            ),
            default => $this->resolveCustomClass($trimmed),
        };
    }

    private function resolveCustomClass(string $rawClass): LayoutDeclaration
    {
        $fqcn = ltrim($rawClass, '\\');
        $shortName = class_basename($fqcn);

        return new LayoutDeclaration(
            declaration: "public static ?string \$layout = {$shortName}::class;",
            import: $fqcn,
            normalized: $fqcn,
        );
    }
}
