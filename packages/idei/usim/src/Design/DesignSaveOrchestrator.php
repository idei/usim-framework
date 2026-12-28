<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Coordinates AST validation, LIFO rollback snapshot recording, atomic `.layout.yaml`
 * persistence, optional Screen PHP / UIRequest synchronization, and rollback.
 */
final class DesignSaveOrchestrator
{
    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly LayoutAstNormalizer $normalizer = new LayoutAstNormalizer,
        private readonly DesignPhpSynchronizer $phpSynchronizer = new DesignPhpSynchronizer,
        private readonly DesignHistoryManager $history = new DesignHistoryManager,
        private readonly ?DesignLangPatcher $langPatcher = null,
    ) {}

    /**
     * Validate a draft AST and return a list of validation error strings (empty = valid).
     *
     * @param  array<string, mixed>  $ast
     * @return list<string>
     */
    public function validateAst(array $ast): array
    {
        $errors = [];
        $nodes = $this->normalizer->flattenNodes($ast);
        $seen = [];

        foreach ($nodes as $node) {
            $name = $node['name'];
            if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name) !== 1) {
                $errors[] = "Invalid component name '{$name}': must be a valid PHP identifier (letters, numbers, underscore).";

                continue;
            }

            if (isset($seen[$name])) {
                $errors[] = "Duplicate component name '{$name}' across layout.";
            }
            $seen[$name] = true;
        }

        return $errors;
    }

    /**
     * Persist draft AST to disk with LIFO snapshot and optional Screen PHP / UIRequest sync.
     *
     * @param  array{
     *     id: string,
     *     screen_class: string,
     *     screen_path: string,
     *     layout_path: string,
     *     request_path: ?string,
     *     editable: bool
     * }  $screenMeta
     * @param  array<string, mixed>  $ast
     * @param  array<string, mixed>  $translations
     * @return array{
     *     yaml: string,
     *     history_id: string,
     *     updated_files: list<string>
     * }
     */
    public function save(
        array $screenMeta,
        array $ast,
        bool $syncPhpProperties = true,
        bool $syncPhpHandlers = true,
        bool $syncUiRequest = true,
        bool $syncRemoveOrphanedProperties = true,
        array $translations = [],
    ): array {
        if (! $screenMeta['editable']) {
            throw new InvalidArgumentException('Vendor/package screens are read-only in USIM Layout Studio.');
        }

        $errors = $this->validateAst($ast);
        if ($errors !== []) {
            throw new InvalidArgumentException(implode(' ', $errors));
        }

        $yamlPath = $screenMeta['layout_path'];
        $screenPath = $screenMeta['screen_path'];
        $requestPath = $screenMeta['request_path'];

        $currentYaml = $this->filesystem->exists($yamlPath) ? $this->filesystem->get($yamlPath) : '';
        $previousAst = null;
        if ($currentYaml !== '') {
            try {
                $previousAst = $this->normalizer->parseYamlToAst($currentYaml);
            } catch (\Throwable) {
                $previousAst = null;
            }
        }

        $newYaml = $this->normalizer->serializeAstToYaml($ast);
        $patchedScreen = ($syncPhpProperties || $syncPhpHandlers || $syncRemoveOrphanedProperties)
            ? $this->phpSynchronizer->buildPatchedScreenPhp(
                ast: $ast,
                screenPhpPath: $screenPath,
                syncProperties: $syncPhpProperties,
                syncHandlers: $syncPhpHandlers,
                previousAst: $previousAst,
                removeOrphanedProperties: $syncRemoveOrphanedProperties,
            )
            : null;
        $patchedRequest = $syncUiRequest
            ? $this->phpSynchronizer->buildPatchedRequestPhp($ast, $screenPath, $requestPath)
            : null;

        /** @var array<string, string> $writes */
        $writes = [];
        if ($newYaml !== $currentYaml) {
            $writes[$yamlPath] = $newYaml;
        }
        if ($patchedScreen !== null) {
            $writes[$screenPath] = $patchedScreen;
        }
        if ($patchedRequest !== null && $requestPath !== null) {
            $writes[$requestPath] = $patchedRequest;
        }
        if ($translations !== []) {
            $patcher = $this->langPatcher ?? new DesignLangPatcher(new DesignTranslationCatalog($this->filesystem), $this->filesystem);
            foreach ($patcher->buildWrites($translations, $screenMeta['screen_class']) as $langFile => $langContent) {
                $writes[$langFile] = $langContent;
            }
        }

        if ($writes === []) {
            return [
                'yaml' => $newYaml,
                'history_id' => '',
                'updated_files' => [],
            ];
        }

        $fileRecords = [];
        foreach ($writes as $path => $content) {
            $snap = $this->history->captureSnapshot($path);
            $this->filesystem->ensureDirectoryExists(dirname($path));
            $this->filesystem->put($path, $content);
            $fileRecords[] = $this->history->buildFileRecord(
                label: basename($path),
                path: $path,
                writtenContent: $content,
                existedBefore: $snap['existed'],
                previousContent: $snap['content'],
            );
        }

        $this->invalidatePhpCaches(array_keys($writes));

        $this->history->record(
            screen: "usim:design {$screenMeta['id']}",
            files: $fileRecords,
            discovered: false,
        );

        $entry = $this->history->peek();
        $historyId = $entry !== null ? $entry['id'] : '';

        try {
            Cache::flush();
        } catch (\Throwable) {
            // Non-fatal in isolated environments
        }

        return [
            'yaml' => $newYaml,
            'history_id' => $historyId,
            'updated_files' => array_keys($writes),
        ];
    }

    /**
     * Undo the most recent design save from the LIFO history stack.
     *
     * @return array{reverted: bool, message: string, restored_files: list<string>}
     */
    public function undoLast(bool $force = false): array
    {
        $entry = $this->history->peek();
        if ($entry === null) {
            return [
                'reverted' => false,
                'message' => 'No design history entry to undo.',
                'restored_files' => [],
            ];
        }

        $modified = $this->history->detectModifiedFiles($entry);
        if ($modified !== [] && ! $force) {
            return [
                'reverted' => false,
                'message' => 'Files were modified externally since last design save. Pass force=true to overwrite.',
                'restored_files' => [],
            ];
        }

        $result = $this->history->revertEntry($entry, dryRun: false);
        $this->invalidatePhpCaches(array_values(array_merge($result['restored'], $result['deleted'])));
        $this->history->pop();

        try {
            Cache::flush();
        } catch (\Throwable) {
            // Non-fatal
        }

        return [
            'reverted' => true,
            'message' => "Reverted {$entry['screen']} ({$entry['id']}).",
            'restored_files' => $result['restored'],
        ];
    }

    /**
     * Invalidate filesystem stat cache, OPcache, and Laravel's in-memory translator
     * cache for modified PHP files so subsequent reads immediately see disk state.
     *
     * @param  list<string>  $paths
     */
    private function invalidatePhpCaches(array $paths): void
    {
        $hasPhp = false;
        foreach ($paths as $path) {
            clearstatcache(true, $path);
            if (str_ends_with(strtolower($path), '.php')) {
                $hasPhp = true;
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($path, true);
                }
            }
        }

        if ($hasPhp) {
            try {
                if (app()->bound('translator')) {
                    $translator = app('translator');
                    if (method_exists($translator, 'setLoaded')) {
                        $translator->setLoaded([]);
                    }
                }
            } catch (\Throwable) {
                // Non-fatal in isolated environments
            }
        }
    }
}
