<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Support\DesignOverlayConfig;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Builds IDE deep-link URLs (`vscode://…`, `phpstorm://…`, etc.) or opens files
 * directly via a local or remote-session VS Code CLI command for the USIM In-App Design Overlay.
 */
final class DesignEditorLinker
{
    /** @var array<string, string> */
    private const PRESETS = [
        'vscode' => 'vscode://file{file}:{line}:{column}',
        'vscode-insiders' => 'vscode-insiders://file{file}:{line}:{column}',
        'cursor' => 'cursor://file{file}:{line}:{column}',
        'windsurf' => 'windsurf://file{file}:{line}:{column}',
        'antigravity' => 'antigravity://file{file}:{line}:{column}',
        'phpstorm' => 'phpstorm://open?file={file_encoded}&line={line}',
        'idea' => 'idea://open?file={file_encoded}&line={line}',
        'sublime' => 'subl://open?url=file://{file_encoded}&line={line}',
    ];

    /** @var array<string, array{binary: string, style: 'goto'|'line_flag'|'colon'}> */
    private const LOCAL_CLI_PRESETS = [
        'vscode' => ['binary' => 'code', 'style' => 'goto'],
        'vscode-insiders' => ['binary' => 'code-insiders', 'style' => 'goto'],
        'cursor' => ['binary' => 'cursor', 'style' => 'goto'],
        'windsurf' => ['binary' => 'windsurf', 'style' => 'goto'],
        'antigravity' => ['binary' => 'antigravity', 'style' => 'goto'],
        'phpstorm' => ['binary' => 'phpstorm', 'style' => 'line_flag'],
        'idea' => ['binary' => 'idea', 'style' => 'line_flag'],
        'sublime' => ['binary' => 'subl', 'style' => 'colon'],
    ];

    /**
     * @param  list<string>|null  $remoteCliGlobs
     * @param  list<string>|null  $localCliDirs  When non-null, restricts local CLI lookup to these dirs (`[]` disables lookup).
     */
    public function __construct(
        private readonly ?string $ipcSocketGlob = null,
        private readonly ?array $remoteCliGlobs = null,
        private readonly ?array $localCliDirs = null,
    ) {}

    public function buildUrl(string $file, int $line = 1, int $column = 1): string
    {
        $mapped = $this->applyPathMap($file);
        $normalized = str_replace('\\', '/', $mapped);
        $urlFile = str_starts_with($normalized, '/') ? $normalized : '/'.$normalized;

        $template = DesignOverlayConfig::editorUrlTemplate()
            ?? (self::PRESETS[DesignOverlayConfig::editor()] ?? self::PRESETS['vscode']);

        return strtr($template, [
            '{file}' => $urlFile,
            '{file_encoded}' => rawurlencode($mapped),
            '{line}' => (string) max(1, $line),
            '{column}' => (string) max(1, $column),
        ]);
    }

    /**
     * Open a file in the configured editor, automatically using VS Code's remote-cli
     * over a live IPC socket inside devcontainers / Remote-SSH / WSL, or a local editor
     * CLI binary available on PATH when in `auto` mode.
     *
     * @return array{opened_via: 'cli'|'url'|'none', remote_session: bool}
     */
    public function open(string $file, int $line = 1, int $column = 1): array
    {
        $mode = DesignOverlayConfig::editorOpenMode();
        $safeLine = max(1, $line);
        $safeColumn = max(1, $column);

        if ($mode === 'url') {
            return ['opened_via' => 'url', 'remote_session' => false];
        }

        $remote = $this->detectRemoteCli();
        $cliTemplate = DesignOverlayConfig::editorCli();
        $hasCustomTemplate = $cliTemplate !== DesignOverlayConfig::DEFAULT_EDITOR_CLI;

        if ($hasCustomTemplate && ($mode === 'cli' || $remote === null)) {
            $env = $remote !== null ? ['VSCODE_IPC_HOOK_CLI' => $remote['socket']] : null;
            $ok = $this->runShellCli($cliTemplate, $file, $safeLine, $safeColumn, $env);

            if ($ok || $mode === 'cli') {
                return [
                    'opened_via' => $ok ? 'cli' : ($remote !== null ? 'none' : 'url'),
                    'remote_session' => $remote !== null,
                ];
            }
        }

        if ($remote !== null) {
            try {
                $process = new Process(
                    [$remote['binary'], '--goto', "{$file}:{$safeLine}:{$safeColumn}"],
                    null,
                    ['VSCODE_IPC_HOOK_CLI' => $remote['socket']],
                );
                $process->setTimeout(5);
                $process->run();

                return [
                    'opened_via' => $process->isSuccessful() ? 'cli' : 'none',
                    'remote_session' => true,
                ];
            } catch (\Throwable) {
                return ['opened_via' => 'none', 'remote_session' => true];
            }
        }

        $localArgs = $this->buildLocalCliCommand($file, $safeLine, $safeColumn);
        if ($localArgs !== null) {
            try {
                $process = new Process($localArgs);
                $process->setTimeout(5);
                $process->run();

                if ($process->isSuccessful()) {
                    return ['opened_via' => 'cli', 'remote_session' => false];
                }
            } catch (\Throwable) {
                // Fall through to shell CLI or URL fallback
            }
        }

        if ($mode === 'cli') {
            $ok = $this->runShellCli($cliTemplate, $file, $safeLine, $safeColumn, null);

            return [
                'opened_via' => $ok ? 'cli' : 'url',
                'remote_session' => false,
            ];
        }

        return ['opened_via' => 'url', 'remote_session' => false];
    }

    /**
     * Detect a local editor CLI binary matching `USIM_EDITOR` and build its argv list.
     *
     * @return list<string>|null
     */
    private function buildLocalCliCommand(string $file, int $line, int $column): ?array
    {
        $editor = DesignOverlayConfig::editor();
        $preset = self::LOCAL_CLI_PRESETS[$editor] ?? self::LOCAL_CLI_PRESETS['vscode'];
        $binary = $this->findLocalCliBinary($preset['binary']);
        if ($binary === null) {
            return null;
        }

        return match ($preset['style']) {
            'goto' => [$binary, '--goto', "{$file}:{$line}:{$column}"],
            'line_flag' => [$binary, '--line', (string) $line, $file],
            'colon' => [$binary, "{$file}:{$line}:{$column}"],
        };
    }

    private function findLocalCliBinary(string $name): ?string
    {
        if ($this->localCliDirs !== null) {
            if ($this->localCliDirs === []) {
                return null;
            }

            $extensions = [''];
            if (PHP_OS_FAMILY === 'Windows') {
                $pathExt = getenv('PATHEXT');
                $rawExt = is_string($pathExt) && $pathExt !== '' ? $pathExt : '.EXE;.CMD;.BAT;.COM';
                foreach (explode(';', $rawExt) as $ext) {
                    $trimmed = trim($ext);
                    if ($trimmed !== '') {
                        $extensions[] = strtolower($trimmed);
                        $extensions[] = $trimmed;
                    }
                }
                $extensions = array_values(array_unique($extensions));
            }

            foreach ($this->localCliDirs as $dir) {
                $cleanDir = rtrim($dir, '/\\');
                foreach ($extensions as $ext) {
                    $candidate = $cleanDir.DIRECTORY_SEPARATOR.$name.$ext;
                    if (is_file($candidate) && (PHP_OS_FAMILY === 'Windows' || is_executable($candidate))) {
                        return $candidate;
                    }
                }
            }

            return null;
        }

        return (new ExecutableFinder)->find($name);
    }

    /**
     * Detect a VS Code remote-cli binary paired with a live IPC socket.
     *
     * @return array{binary: string, socket: string}|null
     */
    public function detectRemoteCli(): ?array
    {
        $binary = $this->findRemoteCliBinary();
        if ($binary === null) {
            return null;
        }

        $socket = $this->findLiveIpcSocket();
        if ($socket === null) {
            return null;
        }

        return [
            'binary' => $binary,
            'socket' => $socket,
        ];
    }

    private function findRemoteCliBinary(): ?string
    {
        $explicit = DesignOverlayConfig::editorRemoteCli();
        if ($explicit !== null) {
            return is_file($explicit) && is_executable($explicit) ? $explicit : null;
        }

        $home = $_SERVER['HOME'] ?? getenv('HOME');
        $homeDir = is_string($home) && $home !== '' ? rtrim($home, '/') : '/root';

        $globs = $this->remoteCliGlobs ?? [
            '/vscode/vscode-server/bin/*/*/bin/remote-cli/code',
            "{$homeDir}/.vscode-server/bin/*/bin/remote-cli/code",
            "{$homeDir}/.vscode-server/cli/servers/*/server/bin/remote-cli/code",
            '/vscode/vscode-server-insiders/bin/*/*/bin/remote-cli/code-insiders',
            "{$homeDir}/.vscode-server-insiders/bin/*/bin/remote-cli/code-insiders",
        ];

        $candidates = [];
        foreach ($globs as $pattern) {
            $matches = glob($pattern);
            if (! is_array($matches)) {
                continue;
            }
            foreach ($matches as $path) {
                if (is_file($path) && is_executable($path)) {
                    $commitDir = dirname($path, 3);
                    $mtime = @filemtime($commitDir);
                    $candidates[] = [
                        'path' => $path,
                        'mtime' => is_int($mtime) ? $mtime : 0,
                    ];
                }
            }
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, static fn (array $a, array $b): int => $b['mtime'] <=> $a['mtime']);

        return $candidates[0]['path'];
    }

    private function findLiveIpcSocket(): ?string
    {
        $envHook = getenv('VSCODE_IPC_HOOK_CLI');
        if (! is_string($envHook) || $envHook === '') {
            $serverHook = $_SERVER['VSCODE_IPC_HOOK_CLI'] ?? null;
            $envHook = is_string($serverHook) ? $serverHook : '';
        }

        if ($envHook !== '' && $this->isLiveSocket($envHook)) {
            return $envHook;
        }

        $pattern = $this->ipcSocketGlob ?? '/tmp/vscode-ipc-*.sock';
        $matches = glob($pattern);
        if (! is_array($matches) || $matches === []) {
            return null;
        }

        $sockets = [];
        foreach ($matches as $socketPath) {
            $mtime = @filemtime($socketPath);
            $sockets[] = [
                'path' => $socketPath,
                'mtime' => is_int($mtime) ? $mtime : 0,
            ];
        }

        usort($sockets, static fn (array $a, array $b): int => $b['mtime'] <=> $a['mtime']);

        foreach ($sockets as $socket) {
            if ($this->isLiveSocket($socket['path'])) {
                return $socket['path'];
            }
        }

        return null;
    }

    private function isLiveSocket(string $path): bool
    {
        if (! file_exists($path)) {
            return false;
        }

        $errno = 0;
        $errstr = '';
        $conn = @stream_socket_client('unix://'.$path, $errno, $errstr, 0.2);
        if (is_resource($conn)) {
            fclose($conn);

            return true;
        }

        return false;
    }

    /**
     * @param  array<string, string>|null  $env
     */
    private function runShellCli(string $template, string $file, int $line, int $column, ?array $env): bool
    {
        $command = strtr($template, [
            '{path}:{line}:{column}' => escapeshellarg("{$file}:{$line}:{$column}"),
            '{path}:{line}' => escapeshellarg("{$file}:{$line}"),
            '{path}' => escapeshellarg($file),
            '{line}' => (string) $line,
            '{column}' => (string) $column,
        ]);

        try {
            $process = Process::fromShellCommandline($command, null, $env);
            $process->setTimeout(5);
            $process->run();

            return $process->isSuccessful();
        } catch (\Throwable) {
            return false;
        }
    }

    private function applyPathMap(string $file): string
    {
        $map = DesignOverlayConfig::editorPathMap();
        foreach ($map as $from => $to) {
            if (str_starts_with($file, $from)) {
                return $to.substr($file, strlen($from));
            }
        }

        return $file;
    }
}
