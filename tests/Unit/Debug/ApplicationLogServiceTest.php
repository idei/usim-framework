<?php

declare(strict_types=1);

use Idei\Usim\Services\Debug\ApplicationLogService;

function makeTempLogDir(): string
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'usim_log_test_'.bin2hex(random_bytes(6));
    mkdir($dir, 0775, true);

    return $dir;
}

function removeTempLogDir(string $dir): void
{
    if (! is_dir($dir)) {
        return;
    }

    $items = scandir($dir);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir.DIRECTORY_SEPARATOR.$item;
            if (is_dir($path)) {
                removeTempLogDir($path);
            } else {
                @unlink($path);
            }
        }
    }

    @rmdir($dir);
}

it('lists only .log files and sorts laravel.log first', function () {
    $dir = makeTempLogDir();

    try {
        file_put_contents($dir.'/queue-worker.log', "INFO worker started\n");
        touch($dir.'/queue-worker.log', time() + 10);
        file_put_contents($dir.'/laravel.log', "[2026-12-29 10:00:00] local.INFO: hello\n");
        touch($dir.'/laravel.log', time() - 100);
        file_put_contents($dir.'/reverb.log', "READY\n");
        touch($dir.'/reverb.log', time() - 50);
        file_put_contents($dir.'/.gitignore', "*\n");
        file_put_contents($dir.'/notes.txt', "ignore me\n");

        $service = new ApplicationLogService($dir);
        $files = $service->listLogFiles();
        $names = array_column($files, 'name');

        expect($names)->toBe(['laravel.log', 'queue-worker.log', 'reverb.log'])
            ->and($files[0]['label'])->toContain('laravel.log (')
            ->and($files[0]['size_bytes'])->toBeGreaterThan(0);
    } finally {
        removeTempLogDir($dir);
    }
});

it('rejects path traversal and non-.log filenames', function () {
    $dir = makeTempLogDir();

    try {
        mkdir($dir.'/sub', 0775, true);
        file_put_contents($dir.'/sub/nested.log', "nested\n");
        file_put_contents($dir.'/plain.txt', "text\n");
        file_put_contents($dir.'/valid.log', "ok\n");

        $service = new ApplicationLogService($dir);

        expect($service->resolveSafeLogPath('../.env'))->toBeNull()
            ->and($service->resolveSafeLogPath('/etc/passwd'))->toBeNull()
            ->and($service->resolveSafeLogPath('sub/nested.log'))->toBeNull()
            ->and($service->resolveSafeLogPath('plain.txt'))->toBeNull()
            ->and($service->resolveSafeLogPath("valid.log\0.txt"))->toBeNull()
            ->and($service->resolveSafeLogPath(''))->toBeNull()
            ->and($service->resolveSafeLogPath('missing.log'))->toBeNull()
            ->and($service->resolveSafeLogPath('valid.log'))->not->toBeNull();
    } finally {
        removeTempLogDir($dir);
    }
});

it('parses Monolog entries, preserves stack traces under parent level, and counts accurately', function () {
    $dir = makeTempLogDir();

    try {
        $log = implode("\n", [
            '[2026-12-29 10:00:00] local.DEBUG: Query executed',
            '[2026-12-29 10:00:01] local.INFO: User signed in',
            '[2026-12-29 10:00:02] local.NOTICE: Cache warmed',
            '[2026-12-29 10:00:03] local.WARNING: Slow query detected',
            '[2026-12-29 10:00:04] local.ERROR: Boom occurred {"user":1}',
            '[stacktrace]',
            '#0 /app/Test.php(10): explode()',
            '#1 {main}',
            '[2026-12-29 10:00:05] local.CRITICAL: Database unavailable',
            '[2026-12-29 10:00:06] local.INFO: Recovered',
        ])."\n";

        file_put_contents($dir.'/laravel.log', $log);

        $service = new ApplicationLogService($dir);
        $all = $service->readLog('laravel.log', 200, 'all');

        expect($all['exists'])->toBeTrue()
            ->and($all['counts']['debug'])->toBe(1)
            ->and($all['counts']['info'])->toBe(2)
            ->and($all['counts']['notice'])->toBe(1)
            ->and($all['counts']['warning'])->toBe(1)
            ->and($all['counts']['error'])->toBe(2)
            ->and($all['total_lines_read'])->toBe(10);

        $errorsOnly = $service->readLog('laravel.log', 200, 'error');
        expect($errorsOnly['lines'])->toHaveCount(5)
            ->and($errorsOnly['lines'][0]['raw_level'])->toBe('ERROR')
            ->and($errorsOnly['lines'][1]['is_continuation'])->toBeTrue()
            ->and($errorsOnly['lines'][2]['raw'])->toContain('#0 /app/Test.php')
            ->and($errorsOnly['lines'][2]['level'])->toBe('error')
            ->and($errorsOnly['lines'][3]['raw'])->toContain('#1 {main}')
            ->and($errorsOnly['lines'][4]['raw_level'])->toBe('CRITICAL');
    } finally {
        removeTempLogDir($dir);
    }
});

it('classifies unstructured queue/reverb log lines heuristically', function () {
    $dir = makeTempLogDir();

    try {
        $content = implode("\n", [
            '2026-12-29 10:00:00 App\\Jobs\\SendMail RUNNING',
            '2026-12-29 10:00:01 App\\Jobs\\SendMail DONE',
            '2026-12-29 10:00:02 DEPRECATED method call',
            '2026-12-29 10:00:03 App\\Jobs\\BrokenJob FAILED with exception',
            'plain unstructured line',
        ])."\n";

        file_put_contents($dir.'/queue-worker.log', $content);

        $service = new ApplicationLogService($dir);
        $data = $service->readLog('queue-worker.log', 200, 'all');

        expect($data['lines'][0]['level'])->toBe('info')
            ->and($data['lines'][1]['level'])->toBe('info')
            ->and($data['lines'][2]['level'])->toBe('warning')
            ->and($data['lines'][3]['level'])->toBe('error')
            ->and($data['lines'][4]['level'])->toBe('other');
    } finally {
        removeTempLogDir($dir);
    }
});

it('applies maxLines tail limit and marks large files as truncated', function () {
    $dir = makeTempLogDir();

    try {
        $lines = [];
        for ($i = 1; $i <= 120; $i++) {
            $lines[] = sprintf('[2026-12-29 10:00:00] local.INFO: Line %03d', $i);
        }
        file_put_contents($dir.'/tail.log', implode("\n", $lines)."\n");

        $service = new ApplicationLogService($dir);
        $data = $service->readLog('tail.log', 50, 'all');

        expect($data['matched_lines'])->toBe(120)
            ->and($data['lines'])->toHaveCount(50)
            ->and($data['lines'][0]['message'])->toBe('Line 071')
            ->and($data['lines'][49]['message'])->toBe('Line 120')
            ->and($data['truncated_by_size'])->toBeFalse();
    } finally {
        removeTempLogDir($dir);
    }
});

it('escapes HTML/XSS payloads and outputs level CSS classes', function () {
    $dir = makeTempLogDir();

    try {
        $log = implode("\n", [
            '[2026-12-29 10:00:00] local.ERROR: <script>alert(1)</script> & "quote"',
            '[2026-12-29 10:00:01] local.WARNING: warn',
            '[2026-12-29 10:00:02] local.NOTICE: note',
            '[2026-12-29 10:00:03] local.INFO: info',
            '[2026-12-29 10:00:04] local.DEBUG: dbg',
        ])."\n";

        file_put_contents($dir.'/xss.log', $log);

        $service = new ApplicationLogService($dir);
        $data = $service->readLog('xss.log', 50, 'all');
        $html = $service->renderColoredHtml($data, 'Empty');

        expect($html)->not->toContain('<script>')
            ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
            ->and($html)->toContain('usim-log-level-error')
            ->and($html)->toContain('usim-log-level-warning')
            ->and($html)->toContain('usim-log-level-notice')
            ->and($html)->toContain('usim-log-level-info')
            ->and($html)->toContain('usim-log-level-debug');
    } finally {
        removeTempLogDir($dir);
    }
});

it('truncates log file in-place without deleting it', function () {
    $dir = makeTempLogDir();

    try {
        $path = $dir.'/queue-worker.log';
        file_put_contents($path, "ERROR something failed\nINFO another line\n");
        $inodeBefore = fileinode($path);

        $service = new ApplicationLogService($dir);
        expect($service->clearLog('queue-worker.log'))->toBeTrue()
            ->and(file_exists($path))->toBeTrue()
            ->and(filesize($path))->toBe(0)
            ->and(fileinode($path))->toBe($inodeBefore)
            ->and($service->clearLog('../secret.log'))->toBeFalse();
    } finally {
        removeTempLogDir($dir);
    }
});
