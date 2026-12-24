<?php

declare(strict_types=1);

namespace Idei\Usim\Support;

/**
 * Typed access to local-only USIM Design Overlay and editor deep-link settings (`config('usim.design')`).
 */
final class DesignOverlayConfig
{
    public const DEFAULT_EDITOR_CLI = 'code --goto {path}:{line}:{column}';

    public static function enabled(): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        $configured = config('usim.design.overlay');
        if ($configured === null) {
            return app()->environment('local');
        }

        return (bool) $configured;
    }

    public static function editor(): string
    {
        $editor = config('usim.design.editor', 'vscode');
        if (! is_string($editor) || trim($editor) === '') {
            return 'vscode';
        }

        return strtolower(trim($editor));
    }

    public static function editorUrlTemplate(): ?string
    {
        $template = config('usim.design.editor_url_template');
        if (! is_string($template) || trim($template) === '') {
            return null;
        }

        return trim($template);
    }

    /**
     * @return array<string, string>
     */
    public static function editorPathMap(): array
    {
        $raw = config('usim.design.editor_path_map');
        if (! is_string($raw) || trim($raw) === '') {
            return [];
        }

        $map = [];
        foreach (explode(',', $raw) as $pair) {
            if (! str_contains($pair, '=')) {
                continue;
            }
            [$from, $to] = explode('=', $pair, 2);
            $from = trim($from);
            $to = trim($to);
            if ($from === '' || $to === '') {
                continue;
            }
            $map[$from] = $to;
        }

        return $map;
    }

    /**
     * @return 'auto'|'url'|'cli'
     */
    public static function editorOpenMode(): string
    {
        $mode = config('usim.design.editor_open_mode', 'auto');
        if (is_string($mode)) {
            $normalized = strtolower(trim($mode));
            if ($normalized === 'url' || $normalized === 'cli') {
                return $normalized;
            }
        }

        return 'auto';
    }

    public static function editorCli(): string
    {
        $cli = config('usim.design.editor_cli', self::DEFAULT_EDITOR_CLI);
        if (! is_string($cli) || trim($cli) === '') {
            return self::DEFAULT_EDITOR_CLI;
        }

        return trim($cli);
    }

    public static function editorRemoteCli(): ?string
    {
        $binary = config('usim.design.editor_remote_cli');
        if (! is_string($binary) || trim($binary) === '') {
            return null;
        }

        return trim($binary);
    }
}
