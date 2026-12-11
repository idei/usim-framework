<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

/**
 * Applies `--visibility` and `--layout` declarations to imperative PHP screen stubs
 * while staying compatible with custom user-published overrides in `stubs/usim/`.
 */
final class ImperativeScreenPatcher
{
    public function patch(string $content, string $visibilityEnum, LayoutDeclaration $layout): string
    {
        $patched = $this->applyVisibility($content, $visibilityEnum);
        $patched = $this->applyLayoutImport($patched, $layout->import);

        return $this->applyLayoutDeclaration($patched, $visibilityEnum, $layout->declaration);
    }

    private function applyVisibility(string $content, string $visibilityEnum): string
    {
        if ($visibilityEnum === 'PUBLIC') {
            return $content;
        }

        return str_replace(
            'public static Visibility $visibility = Visibility::PUBLIC;',
            "public static Visibility \$visibility = Visibility::{$visibilityEnum};",
            $content,
        );
    }

    private function applyLayoutImport(string $content, ?string $layoutImport): string
    {
        if ($layoutImport === null || str_contains($content, "use {$layoutImport};")) {
            return $content;
        }

        return str_replace(
            "use Idei\\Usim\\Screen;\n",
            "use {$layoutImport};\nuse Idei\\Usim\\Screen;\n",
            $content,
        );
    }

    private function applyLayoutDeclaration(string $content, string $visibilityEnum, ?string $declaration): string
    {
        if ($declaration === null) {
            return $content;
        }

        if (str_contains($content, "public static ?string \$layout = 'default';")) {
            return str_replace("public static ?string \$layout = 'default';", $declaration, $content);
        }

        if (str_contains($content, 'public static ?string $layout')) {
            return $content;
        }

        $visibilityLine = "public static Visibility \$visibility = Visibility::{$visibilityEnum};";

        return str_replace($visibilityLine, "{$visibilityLine}\n\n    {$declaration}", $content);
    }
}
