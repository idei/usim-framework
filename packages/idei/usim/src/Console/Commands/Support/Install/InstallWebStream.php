<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Install;

/**
 * Lightweight file-backed activity stream shared between the local HTTP Web Installer
 * (`/_usim/install`) and the CLI terminal session (`php artisan usim:install --web`).
 */
final class InstallWebStream
{
    public function __construct(
        private readonly string $path = '',
    ) {}

    public function getPath(): string
    {
        if ($this->path !== '') {
            return $this->path;
        }

        return storage_path('framework/usim-install-web.log');
    }

    public function reset(): void
    {
        $path = $this->getPath();
        $dir = dirname($path);

        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        @file_put_contents($path, '', LOCK_EX);
        @chmod($path, 0600);
    }

    public function append(string $chunk): void
    {
        if ($chunk === '') {
            return;
        }

        $path = $this->getPath();
        $dir = dirname($path);

        if (! is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }

        @file_put_contents($path, $chunk, FILE_APPEND | LOCK_EX);
    }

    public function appendLine(string $line): void
    {
        $this->append($line.PHP_EOL);
    }

    public function currentSize(): int
    {
        $path = $this->getPath();
        clearstatcache(true, $path);

        if (! is_file($path)) {
            return 0;
        }

        $size = @filesize($path);

        return is_int($size) && $size > 0 ? $size : 0;
    }

    public function readFromOffset(int &$offset): string
    {
        $path = $this->getPath();
        clearstatcache(true, $path);

        if (! is_file($path)) {
            return '';
        }

        $size = @filesize($path);
        if (! is_int($size) || $size <= 0) {
            $offset = 0;

            return '';
        }

        // Handle stream reset/truncation between sessions
        if ($size < $offset) {
            $offset = 0;
        }

        if ($size === $offset) {
            return '';
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return '';
        }

        try {
            if ($offset > 0) {
                fseek($handle, $offset);
            }

            $chunk = stream_get_contents($handle);
            if (! is_string($chunk)) {
                return '';
            }

            $offset += strlen($chunk);

            return $chunk;
        } finally {
            fclose($handle);
        }
    }

    public static function stripAnsi(string $text): string
    {
        $stripped = preg_replace('/\e\[[0-9;]*[A-Za-z]/', '', $text);

        return is_string($stripped) ? $stripped : $text;
    }
}
