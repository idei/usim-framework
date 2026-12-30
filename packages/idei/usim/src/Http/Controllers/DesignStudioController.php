<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Controllers;

use Idei\Usim\Design\DesignAssetCatalog;
use Idei\Usim\Design\DesignCodeLocator;
use Idei\Usim\Design\DesignComponentPalette;
use Idei\Usim\Design\DesignDiffGenerator;
use Idei\Usim\Design\DesignEditorLinker;
use Idei\Usim\Design\DesignHistoryManager;
use Idei\Usim\Design\DesignPhpSynchronizer;
use Idei\Usim\Design\DesignPreviewCompiler;
use Idei\Usim\Design\DesignSaveOrchestrator;
use Idei\Usim\Design\DesignScreenCatalog;
use Idei\Usim\Design\DesignSessionManager;
use Idei\Usim\Design\DesignTranslationCatalog;
use Idei\Usim\Design\LayoutAstNormalizer;
use Idei\Usim\DTOs\ClientContext;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Local-only HTTP controller backing USIM Layout Studio (`php artisan usim:design`).
 */
final class DesignStudioController
{
    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly DesignSessionManager $sessions,
        private readonly DesignScreenCatalog $catalog,
        private readonly DesignComponentPalette $palette,
        private readonly LayoutAstNormalizer $normalizer,
        private readonly DesignPreviewCompiler $previewCompiler,
        private readonly DesignPhpSynchronizer $phpSynchronizer,
        private readonly DesignDiffGenerator $diffGenerator,
        private readonly DesignSaveOrchestrator $saveOrchestrator,
        private readonly DesignHistoryManager $history,
        private readonly DesignAssetCatalog $assets,
        private readonly DesignCodeLocator $codeLocator,
        private readonly DesignEditorLinker $editorLinker,
        private readonly DesignTranslationCatalog $translations,
    ) {}

    public function show(Request $request): View
    {
        $initialScreen = $request->query('screen');
        $token = $this->sessions->extractTokenFromRequest($request) ?? '';

        return view('usim::design', [
            'initialScreen' => is_string($initialScreen) ? trim($initialScreen) : '',
            'designToken' => $token,
        ]);
    }

    public function screens(Request $request): JsonResponse
    {
        $includeVendor = filter_var($request->query('include_vendor', false), FILTER_VALIDATE_BOOLEAN);

        return response()->json([
            'screens' => $this->catalog->listScreens(includeVendor: $includeVendor),
            'has_undo' => $this->history->peek() !== null,
        ]);
    }

    public function createScreen(Request $request): JsonResponse
    {
        $rawName = $request->input('name');
        if (! is_string($rawName) || trim($rawName) === '') {
            return response()->json(['error' => 'Missing required `name` parameter.'], 422);
        }

        $normalizedName = trim(str_replace('\\', '/', trim($rawName)), '/');
        if (preg_match('/^[A-Za-z][A-Za-z0-9_]*(\/[A-Za-z][A-Za-z0-9_]*)*$/', $normalizedName) !== 1) {
            return response()->json([
                'error' => "Invalid screen name '{$normalizedName}'. Use StudlyCase segments separated by '/' (e.g. Orders/OrderSummary).",
            ], 422);
        }

        $allowedTypes = ['basic', 'workspace', 'modal', 'kiosk'];
        $rawType = $request->input('type', 'basic');
        $type = is_string($rawType) && trim($rawType) !== '' ? strtolower(trim($rawType)) : 'basic';
        if (! in_array($type, $allowedTypes, true)) {
            return response()->json(['error' => 'Invalid `type` parameter. Must be one of: '.implode(', ', $allowedTypes).'.'], 422);
        }

        $allowedVisibilities = ['public', 'authenticated', 'guest'];
        $rawVisibility = $request->input('visibility', 'public');
        $visibility = is_string($rawVisibility) && trim($rawVisibility) !== '' ? strtolower(trim($rawVisibility)) : 'public';
        if (! in_array($visibility, $allowedVisibilities, true)) {
            return response()->json(['error' => 'Invalid `visibility` parameter. Must be one of: '.implode(', ', $allowedVisibilities).'.'], 422);
        }

        /** @var array<string, mixed> $args */
        $args = [
            'name' => $normalizedName,
            '--yaml' => true,
            '--discover' => true,
            '--type' => $type,
            '--visibility' => $visibility,
        ];

        $layout = $request->input('layout');
        if (is_string($layout) && trim($layout) !== '') {
            $args['--layout'] = trim($layout);
        }

        $slots = $request->input('slots');
        if (is_string($slots) && trim($slots) !== '') {
            $args['--slots'] = trim($slots);
        }

        if (filter_var($request->input('request', false), FILTER_VALIDATE_BOOLEAN)) {
            $args['--request'] = true;
        }
        if (filter_var($request->input('i18n', true), FILTER_VALIDATE_BOOLEAN)) {
            $args['--i18n'] = true;
        }
        if (filter_var($request->input('force', false), FILTER_VALIDATE_BOOLEAN)) {
            $args['--force'] = true;
        }

        $exitCode = Artisan::call('usim:screen', $args);
        $output = trim(Artisan::output());
        if ($exitCode !== 0) {
            return response()->json([
                'error' => $output !== '' ? $output : 'Failed to scaffold new screen.',
            ], 422);
        }

        $screen = $this->catalog->resolveScreen($normalizedName, includeVendor: false);
        if ($screen === null) {
            return response()->json([
                'error' => "Screen '{$normalizedName}' was scaffolded but could not be resolved.",
            ], 500);
        }

        $workerReload = $this->requestWorkerReloadIfNeeded([$screen['screen_path']]);

        return response()->json([
            'created' => true,
            'screen' => $screen,
            'url' => url($screen['slug']),
            'worker_reload' => $workerReload,
        ], 201);
    }

    public function extendScreen(Request $request): JsonResponse
    {
        $rawScreen = $request->input('screen');
        if (! is_string($rawScreen) || trim($rawScreen) === '') {
            return response()->json(['error' => 'Missing required `screen` parameter.'], 422);
        }

        $vendorMeta = $this->catalog->resolveScreen(trim($rawScreen), includeVendor: true);
        if ($vendorMeta === null) {
            return response()->json(['error' => "Screen '{$rawScreen}' was not found."], 404);
        }

        if ($vendorMeta['editable'] || $vendorMeta['source'] !== 'vendor') {
            return response()->json(['error' => "Screen '{$vendorMeta['id']}' is already editable in your application."], 422);
        }

        $relativeId = str_starts_with($vendorMeta['id'], 'vendor/')
            ? substr($vendorMeta['id'], 7)
            : $vendorMeta['id'];

        /** @var array<string, mixed> $args */
        $args = [
            'target' => 'screen:'.$relativeId,
            '--discover' => true,
        ];
        if (filter_var($request->input('with_service', false), FILTER_VALIDATE_BOOLEAN)) {
            $args['--with-service'] = true;
        }

        $exitCode = Artisan::call('usim:extend', $args);
        $output = trim(Artisan::output());
        if ($exitCode !== 0) {
            return response()->json([
                'error' => $output !== '' ? $output : 'Failed to extend vendor screen.',
            ], 422);
        }

        $appScreen = $this->catalog->resolveScreen($relativeId, includeVendor: false);
        if ($appScreen === null) {
            return response()->json([
                'error' => "Vendor screen '{$relativeId}' was extended but could not be resolved as an app screen.",
            ], 500);
        }

        $workerReload = $this->requestWorkerReloadIfNeeded([$appScreen['screen_path']]);

        return response()->json([
            'extended' => true,
            'screen' => $appScreen,
            'output' => $output,
            'worker_reload' => $workerReload,
        ], 201);
    }

    public function document(Request $request): JsonResponse
    {
        $screenId = $request->query('screen');
        if (! is_string($screenId) || trim($screenId) === '') {
            return response()->json(['error' => 'Missing required `screen` query parameter.'], 422);
        }

        $screen = $this->catalog->resolveScreen(trim($screenId), includeVendor: true);
        if ($screen === null) {
            return response()->json(['error' => "Declarative screen '{$screenId}' was not found."], 404);
        }

        $slot = is_string($request->query('slot')) && trim((string) $request->query('slot')) !== ''
            ? trim((string) $request->query('slot'))
            : 'main';
        $showHidden = filter_var($request->query('show_hidden', true), FILTER_VALIDATE_BOOLEAN);
        $isolateIds = filter_var($request->query('isolate_ids', false), FILTER_VALIDATE_BOOLEAN);

        $rawYaml = $this->filesystem->get($screen['layout_path']);
        $ast = $this->normalizer->parseYamlToAst($rawYaml);
        $previewUi = $this->previewCompiler->compileSlot(
            ast: $ast,
            slot: $slot,
            callingContext: $screen['screen_class'],
            baseDir: dirname($screen['layout_path']),
            showHidden: $showHidden,
            isolateIds: $isolateIds,
        );
        $syncPlan = $this->phpSynchronizer->analyze($ast, $screen['screen_path'], $screen['request_path'], $ast);
        $i18n = [
            'prefix' => $this->translations->screenPrefix($screen['screen_class']),
            'locales' => $this->translations->localeOptions(),
            'active_locale' => app()->getLocale(),
            'translatable_props' => $this->translations->translatableProps(),
            'auto_mode' => $this->translations->isAutoI18n($ast),
            'auto_keys' => $this->translations->autoKeysForAst($ast, $screen['screen_class']),
            'entries' => $this->translations->entriesForAst($ast, $screen['screen_class']),
        ];

        return response()->json([
            'screen' => $screen,
            'ast' => $ast,
            'palette' => $this->palette->all(),
            'preview_ui' => $previewUi,
            'yaml' => $rawYaml,
            'canonical_yaml' => $this->normalizer->serializeAstToYaml($ast),
            'sync_plan' => $syncPlan,
            'i18n' => $i18n,
            'has_undo' => $this->history->peek() !== null,
        ]);
    }

    public function preview(Request $request): JsonResponse
    {
        $screenId = $request->input('screen');
        $ast = $request->input('ast');
        if (! is_string($screenId) || trim($screenId) === '' || ! is_array($ast)) {
            return response()->json(['error' => 'Invalid preview payload: `screen` and `ast` are required.'], 422);
        }

        $screen = $this->catalog->resolveScreen(trim($screenId), includeVendor: true);
        if ($screen === null) {
            return response()->json(['error' => "Declarative screen '{$screenId}' was not found."], 404);
        }

        $slot = is_string($request->input('slot')) && trim((string) $request->input('slot')) !== ''
            ? trim((string) $request->input('slot'))
            : 'main';
        $showHidden = filter_var($request->input('show_hidden', true), FILTER_VALIDATE_BOOLEAN);
        $isolateIds = filter_var($request->input('isolate_ids', false), FILTER_VALIDATE_BOOLEAN);

        $validLocales = $this->translations->locales();
        $rawLocale = $request->input('locale');
        $locale = is_string($rawLocale) && in_array($rawLocale, $validLocales, true)
            ? $rawLocale
            : app()->getLocale();

        /** @var array<string, array<string, string>> $draftTranslations */
        $draftTranslations = $this->normalizeDraftTranslations($request->input('translations'));

        $rawClientContext = $request->input('client_context');
        $simulatedClientContext = null;
        if (is_array($rawClientContext)) {
            /** @var array<string, mixed> $typedClientContext */
            $typedClientContext = $rawClientContext;
            $simulatedClientContext = ClientContext::fromArray($typedClientContext);
        }

        /** @var array<string, mixed> $typedAst */
        $typedAst = $ast;

        try {
            $previewAst = $this->translations->applyDraftTexts(
                $typedAst,
                $screen['screen_class'],
                $draftTranslations,
                $locale,
            );
            $previewUi = $this->translations->withLocale(
                $locale,
                fn (): array => $this->previewCompiler->compileSlot(
                    ast: $previewAst,
                    slot: $slot,
                    callingContext: $screen['screen_class'],
                    baseDir: dirname($screen['layout_path']),
                    showHidden: $showHidden,
                    isolateIds: $isolateIds,
                    clientContext: $simulatedClientContext,
                ),
            );
            $draftYaml = $this->normalizer->serializeAstToYaml($typedAst);
            $originalYaml = $this->filesystem->get($screen['layout_path']);
            $previousAst = null;
            try {
                $previousAst = $this->normalizer->parseYamlToAst($originalYaml);
            } catch (\Throwable) {
                $previousAst = null;
            }
            $diff = $this->diffGenerator->diff($originalYaml, $draftYaml);
            $validationErrors = $this->saveOrchestrator->validateAst($typedAst);
            $syncPlan = $this->phpSynchronizer->analyze($typedAst, $screen['screen_path'], $screen['request_path'], $previousAst);
            $translationChanges = $this->translations->describeChanges($draftTranslations, $screen['screen_class']);
            $translationWarnings = $this->translations->translationWarnings($draftTranslations, $screen['screen_class']);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'Preview compilation failed: '.$e->getMessage(),
            ], 422);
        }

        return response()->json([
            'preview_ui' => $previewUi,
            'yaml' => $draftYaml,
            'diff' => $diff,
            'validation_errors' => $validationErrors,
            'sync_plan' => $syncPlan,
            'translation_changes' => $translationChanges,
            'translation_warnings' => $translationWarnings,
        ]);
    }

    public function save(Request $request): JsonResponse
    {
        $screenId = $request->input('screen');
        $ast = $request->input('ast');
        if (! is_string($screenId) || trim($screenId) === '' || ! is_array($ast)) {
            return response()->json(['error' => 'Invalid save payload: `screen` and `ast` are required.'], 422);
        }

        $screen = $this->catalog->resolveScreen(trim($screenId), includeVendor: true);
        if ($screen === null) {
            return response()->json(['error' => "Declarative screen '{$screenId}' was not found."], 404);
        }

        /** @var array<string, mixed> $typedAst */
        $typedAst = $ast;
        $syncProps = filter_var($request->input('sync_php_properties', true), FILTER_VALIDATE_BOOLEAN);
        $syncHandlers = filter_var($request->input('sync_php_handlers', true), FILTER_VALIDATE_BOOLEAN);
        $syncRequest = filter_var($request->input('sync_ui_request', true), FILTER_VALIDATE_BOOLEAN);
        $syncRemoveOrphans = filter_var($request->input('sync_remove_orphaned_properties', true), FILTER_VALIDATE_BOOLEAN);
        $rawTranslations = $request->input('translations');
        /** @var array<string, mixed> $translationsInput */
        $translationsInput = is_array($rawTranslations) ? $rawTranslations : [];

        try {
            $result = $this->saveOrchestrator->save(
                screenMeta: $screen,
                ast: $typedAst,
                syncPhpProperties: $syncProps,
                syncPhpHandlers: $syncHandlers,
                syncUiRequest: $syncRequest,
                syncRemoveOrphanedProperties: $syncRemoveOrphans,
                translations: $translationsInput,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $workerReload = $this->requestWorkerReloadIfNeeded($result['updated_files']);

        return response()->json([
            'saved' => true,
            'history_id' => $result['history_id'],
            'updated_files' => $result['updated_files'],
            'yaml' => $result['yaml'],
            'has_undo' => $this->history->peek() !== null,
            'worker_reload' => $workerReload,
        ]);
    }

    public function codeTarget(Request $request): JsonResponse
    {
        $screenId = $request->input('screen');
        $target = $request->input('target');
        $component = $request->input('component');
        $action = $request->input('action');
        $createIfMissing = filter_var($request->input('create_if_missing', true), FILTER_VALIDATE_BOOLEAN);

        if (! is_string($screenId) || trim($screenId) === '') {
            return response()->json(['error' => 'Missing required `screen` parameter.'], 422);
        }

        $allowedTargets = ['handler', 'property', 'request_rule', 'yaml', 'screen'];
        if (! is_string($target) || ! in_array($target, $allowedTargets, true)) {
            return response()->json(['error' => 'Invalid `target` parameter. Must be one of: '.implode(', ', $allowedTargets).'.'], 422);
        }

        $componentName = is_string($component) ? trim($component) : '';
        if ($target !== 'screen' && $componentName === '') {
            return response()->json(['error' => "Missing required `component` parameter for target '{$target}'."], 422);
        }

        $actionName = is_string($action) ? trim($action) : '';
        if ($target === 'handler' && $actionName === '') {
            return response()->json(['error' => "Missing required `action` parameter for target 'handler'."], 422);
        }

        $screen = $this->catalog->resolveScreen(trim($screenId), includeVendor: true);
        if ($screen === null) {
            return response()->json(['error' => "Declarative screen '{$screenId}' was not found."], 404);
        }

        $created = false;
        $updatedFiles = [];
        $location = null;

        if ($target === 'handler') {
            $method = 'on'.Str::studly($actionName);
            $location = $this->codeLocator->locateMethod($screen['screen_path'], $method);

            if ($location === null && $createIfMissing) {
                if (! $screen['editable']) {
                    return response()->json([
                        'error' => "Handler {$method}() not found in read-only vendor screen ".basename($screen['screen_path']).'.',
                    ], 422);
                }

                $patched = $this->phpSynchronizer->ensureHandler($screen['screen_path'], $actionName, $componentName);
                if ($patched !== null) {
                    $snap = $this->history->captureSnapshot($screen['screen_path']);
                    $this->filesystem->put($screen['screen_path'], $patched);
                    clearstatcache(true, $screen['screen_path']);
                    if (function_exists('opcache_invalidate')) {
                        @opcache_invalidate($screen['screen_path'], true);
                    }
                    $record = $this->history->buildFileRecord(
                        label: basename($screen['screen_path']),
                        path: $screen['screen_path'],
                        writtenContent: $patched,
                        existedBefore: $snap['existed'],
                        previousContent: $snap['content'],
                    );
                    $this->history->record(
                        screen: "usim:design {$screen['id']} (handler {$method})",
                        files: [$record],
                        discovered: false,
                    );
                    $created = true;
                    $updatedFiles[] = $screen['screen_path'];
                    $location = $this->codeLocator->locateMethod($screen['screen_path'], $method);
                }
            }

            if ($location === null) {
                return response()->json([
                    'error' => "Handler {$method}() not found in ".basename($screen['screen_path']).'.',
                ], 404);
            }
        } elseif ($target === 'property') {
            $location = $this->codeLocator->locateProperty($screen['screen_path'], $componentName);
            if ($location === null) {
                return response()->json([
                    'error' => "'{$componentName}' not found in ".basename($screen['screen_path']).'. Save the layout first.',
                ], 404);
            }
        } elseif ($target === 'yaml') {
            $location = $this->codeLocator->locateYamlNode($screen['layout_path'], $componentName);
            if ($location === null) {
                return response()->json([
                    'error' => "'{$componentName}' not found in ".basename($screen['layout_path']).'. Save the layout first.',
                ], 404);
            }
        } elseif ($target === 'request_rule') {
            if ($screen['request_path'] === null) {
                return response()->json([
                    'error' => "Screen '{$screen['id']}' has no linked UIRequest class.",
                ], 422);
            }

            $location = $this->codeLocator->locateRequestField($screen['request_path'], $componentName);
            if ($location === null) {
                return response()->json([
                    'error' => "'{$componentName}' not found in ".basename($screen['request_path']).'. Save the layout first.',
                ], 404);
            }
        } else {
            $location = $this->codeLocator->locateClass($screen['screen_path']);
            if ($location === null) {
                return response()->json([
                    'error' => 'Screen class not found in '.basename($screen['screen_path']).'.',
                ], 404);
            }
        }

        $basePath = rtrim(str_replace('\\', '/', base_path()), '/').'/';
        $normalizedFile = str_replace('\\', '/', $location['file']);
        $relativeFile = str_starts_with($normalizedFile, $basePath)
            ? substr($normalizedFile, strlen($basePath))
            : basename($normalizedFile);

        $editorUrl = $this->editorLinker->buildUrl($location['file'], $location['line'], $location['column']);
        $openResult = $this->editorLinker->open($location['file'], $location['line'], $location['column']);
        $workerReload = $created ? $this->requestWorkerReloadIfNeeded($updatedFiles) : 'not_needed';

        return response()->json([
            'file' => $location['file'],
            'relative_file' => $relativeFile,
            'line' => $location['line'],
            'column' => $location['column'],
            'editor_url' => $editorUrl,
            'created' => $created,
            'opened_via' => $openResult['opened_via'],
            'open_url' => $openResult['opened_via'] === 'url',
            'remote_session' => $openResult['remote_session'],
            'worker_reload' => $workerReload,
        ]);
    }

    /**
     * @param  list<string>  $updatedFiles
     */
    private function requestWorkerReloadIfNeeded(array $updatedFiles): string
    {
        $hasPhpChange = false;
        foreach ($updatedFiles as $file) {
            if (str_ends_with(strtolower($file), '.php')) {
                $hasPhpChange = true;
                break;
            }
        }

        if (! $hasPhpChange) {
            return 'not_needed';
        }

        $octaneFlag = $_SERVER['LARAVEL_OCTANE'] ?? getenv('LARAVEL_OCTANE');
        if (! $octaneFlag) {
            return 'not_needed';
        }

        app()->terminating(static function (): void {
            rescue(static function (): void {
                Artisan::call('octane:reload');
            }, report: false);
        });

        return 'requested';
    }

    public function translationsLookup(Request $request): JsonResponse
    {
        $screenId = $request->input('screen');
        $keys = $request->input('keys');
        if (! is_string($screenId) || trim($screenId) === '' || ! is_array($keys)) {
            return response()->json(['error' => 'Invalid lookup payload: `screen` and `keys` are required.'], 422);
        }

        $screen = $this->catalog->resolveScreen(trim($screenId), includeVendor: true);
        if ($screen === null) {
            return response()->json(['error' => "Declarative screen '{$screenId}' was not found."], 404);
        }

        $entries = [];
        foreach ($keys as $key) {
            if (! is_string($key) || trim($key) === '') {
                continue;
            }
            $trimmed = trim($key);
            $fullKey = str_starts_with($trimmed, '.') || str_starts_with($trimmed, 't:')
                ? $this->translations->fullKeyFor($trimmed, $screen['screen_class'])
                : $trimmed;
            if ($fullKey === null || ! str_contains($fullKey, '.')) {
                continue;
            }

            $looked = $this->translations->lookup($fullKey, $screen['screen_class']);
            $entries[$fullKey] = [
                'full_key' => $fullKey,
                'relative' => null,
                'values' => $looked['values'],
                'files' => $looked['files'],
                'missing' => $looked['missing'],
                'usage' => $this->translations->usage($fullKey),
            ];
        }

        return response()->json(['entries' => $entries]);
    }

    public function translationsSuggestKey(Request $request): JsonResponse
    {
        $screenId = $request->input('screen');
        $component = $request->input('component');
        $prop = $request->input('prop');
        $text = $request->input('text');

        if (! is_string($screenId) || trim($screenId) === '') {
            return response()->json(['error' => 'Missing required `screen` parameter.'], 422);
        }
        if (! is_string($component) || preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', trim($component)) !== 1) {
            return response()->json(['error' => 'Invalid `component` identifier.'], 422);
        }
        if (! is_string($prop) || ! in_array($prop, $this->translations->translatableProps(), true)) {
            return response()->json(['error' => 'Invalid or non-translatable `prop` parameter.'], 422);
        }
        $textStr = is_string($text) ? $text : '';

        $screen = $this->catalog->resolveScreen(trim($screenId), includeVendor: true);
        if ($screen === null) {
            return response()->json(['error' => "Declarative screen '{$screenId}' was not found."], 404);
        }

        try {
            $suggested = $this->translations->suggestKey($screen['screen_class'], trim($component), $prop, $textStr);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $looked = $this->translations->lookup($suggested['full_key'], $screen['screen_class']);

        return response()->json([
            'relative' => $suggested['relative'],
            'full_key' => $suggested['full_key'],
            'entry' => [
                'full_key' => $suggested['full_key'],
                'relative' => $suggested['relative'],
                'values' => $looked['values'],
                'files' => $looked['files'],
                'missing' => $looked['missing'],
                'usage' => $this->translations->usage($suggested['full_key']),
            ],
        ]);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function normalizeDraftTranslations(mixed $input): array
    {
        if (! is_array($input)) {
            return [];
        }

        $normalized = [];
        foreach ($input as $fullKey => $localeValues) {
            if (! is_string($fullKey) || ! is_array($localeValues)) {
                continue;
            }
            $row = [];
            foreach ($localeValues as $locale => $value) {
                if (is_string($locale) && is_string($value)) {
                    $row[$locale] = $value;
                }
            }
            if ($row !== []) {
                $normalized[$fullKey] = $row;
            }
        }

        return $normalized;
    }

    public function images(Request $request): JsonResponse
    {
        $storage = $request->query('storage');
        $storageDir = is_string($storage) && trim($storage) !== '' ? trim($storage) : null;

        return response()->json([
            'images' => $this->assets->listImages($storageDir),
        ]);
    }

    public function undo(Request $request): JsonResponse
    {
        $force = filter_var($request->input('force', false), FILTER_VALIDATE_BOOLEAN);
        $result = $this->saveOrchestrator->undoLast(force: $force);

        return response()->json([
            'reverted' => $result['reverted'],
            'message' => $result['message'],
            'restored_files' => $result['restored_files'],
            'has_undo' => $this->history->peek() !== null,
        ], $result['reverted'] ? 200 : 422);
    }
}
