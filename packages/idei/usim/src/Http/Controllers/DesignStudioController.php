<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Controllers;

use Idei\Usim\Design\DesignAssetCatalog;
use Idei\Usim\Design\DesignComponentPalette;
use Idei\Usim\Design\DesignDiffGenerator;
use Idei\Usim\Design\DesignHistoryManager;
use Idei\Usim\Design\DesignPhpSynchronizer;
use Idei\Usim\Design\DesignPreviewCompiler;
use Idei\Usim\Design\DesignSaveOrchestrator;
use Idei\Usim\Design\DesignScreenCatalog;
use Idei\Usim\Design\DesignSessionManager;
use Idei\Usim\Design\LayoutAstNormalizer;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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

        $rawYaml = $this->filesystem->get($screen['layout_path']);
        $ast = $this->normalizer->parseYamlToAst($rawYaml);
        $previewUi = $this->previewCompiler->compileSlot(
            ast: $ast,
            slot: $slot,
            callingContext: $screen['screen_class'],
            baseDir: dirname($screen['layout_path']),
            showHidden: $showHidden,
        );
        $syncPlan = $this->phpSynchronizer->analyze($ast, $screen['screen_path'], $screen['request_path'], $ast);

        return response()->json([
            'screen' => $screen,
            'ast' => $ast,
            'palette' => $this->palette->all(),
            'preview_ui' => $previewUi,
            'yaml' => $rawYaml,
            'canonical_yaml' => $this->normalizer->serializeAstToYaml($ast),
            'sync_plan' => $syncPlan,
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

        /** @var array<string, mixed> $typedAst */
        $typedAst = $ast;

        try {
            $previewUi = $this->previewCompiler->compileSlot(
                ast: $typedAst,
                slot: $slot,
                callingContext: $screen['screen_class'],
                baseDir: dirname($screen['layout_path']),
                showHidden: $showHidden,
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

        try {
            $result = $this->saveOrchestrator->save(
                screenMeta: $screen,
                ast: $typedAst,
                syncPhpProperties: $syncProps,
                syncPhpHandlers: $syncHandlers,
                syncUiRequest: $syncRequest,
                syncRemoveOrphanedProperties: $syncRemoveOrphans,
            );
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'saved' => true,
            'history_id' => $result['history_id'],
            'updated_files' => $result['updated_files'],
            'yaml' => $result['yaml'],
            'has_undo' => $this->history->peek() !== null,
        ]);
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
