<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Controllers;

use Idei\Usim\Design\DesignCodeLocator;
use Idei\Usim\Design\DesignEditorLinker;
use Idei\Usim\Design\DesignScreenCatalog;
use Idei\Usim\Design\Map\DesignMapScaffolder;
use Idei\Usim\Design\Map\DesignMapScanner;
use Idei\Usim\Design\Map\DesignMapStore;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Local-only HTTP controller powering the interactive USIM Architecture Map (`/design`).
 */
final class DesignMapController
{
    public function __construct(
        private readonly DesignMapScanner $scanner,
        private readonly DesignMapStore $store,
        private readonly DesignMapScaffolder $scaffolder,
        private readonly DesignCodeLocator $codeLocator,
        private readonly DesignEditorLinker $editorLinker,
        private readonly Filesystem $filesystem,
    ) {}

    public function show(): View
    {
        return view('usim::design-map', [
            'apiBase' => url('/_usim/design/api/map'),
            'studioUrl' => url('/_usim/design'),
            'csrfToken' => csrf_token(),
            'extendTargets' => $this->scaffolder->availableExtendTargets(),
        ]);
    }

    public function graph(): JsonResponse
    {
        $scanned = $this->scanner->scan();
        $saved = $this->store->load();

        return response()->json($this->store->mergeWithGraph($scanned, $saved));
    }

    public function saveLayout(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $payload */
        $payload = [
            'viewport' => $request->input('viewport', []),
            'view' => $request->input('view', []),
            'folders' => $request->input('folders', []),
            'groups' => $request->input('groups', []),
            'nodes' => $request->input('nodes', []),
            'edge_labels' => $request->input('edge_labels', []),
            'edge_ports' => $request->input('edge_ports', []),
            'manual_edges' => $request->input('manual_edges', []),
            'manual_stores' => $request->input('manual_stores', []),
        ];

        $relativePath = $this->store->save($payload);

        return response()->json([
            'saved' => true,
            'map_file' => $relativePath,
        ]);
    }

    public function openCode(Request $request): JsonResponse
    {
        $rawFile = $request->input('file');
        if (! is_string($rawFile) || trim($rawFile) === '') {
            return response()->json(['error' => 'Missing required `file` parameter.'], 422);
        }

        $candidate = trim($rawFile);
        $baseReal = realpath(base_path());
        if ($baseReal === false) {
            return response()->json(['error' => 'Could not resolve application base path.'], 500);
        }

        $fullCandidate = str_starts_with($candidate, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $candidate) === 1
            ? $candidate
            : base_path($candidate);

        $resolved = realpath($fullCandidate);
        if ($resolved === false || ! $this->filesystem->isFile($resolved)) {
            return response()->json(['error' => "File not found: {$candidate}"], 404);
        }

        $relativeFile = DesignScreenCatalog::extractRelativePath($baseReal, $resolved);
        if ($relativeFile === null) {
            return response()->json(['error' => 'Access denied: file is outside the application directory.'], 403);
        }

        $location = null;
        $method = $request->input('method');
        $property = $request->input('property');
        $lineInput = $request->input('line');

        if (is_string($method) && trim($method) !== '') {
            $location = $this->codeLocator->locateMethod($resolved, trim($method));
        } elseif (is_string($property) && trim($property) !== '') {
            $location = $this->codeLocator->locateProperty($resolved, trim($property));
        }

        if ($location === null) {
            $explicitLine = is_numeric($lineInput) ? max(1, (int) $lineInput) : null;
            if ($explicitLine !== null) {
                $location = [
                    'file' => $resolved,
                    'line' => $explicitLine,
                    'column' => 1,
                ];
            } elseif (str_ends_with(strtolower($resolved), '.php')) {
                $location = $this->codeLocator->locateClass($resolved) ?? [
                    'file' => $resolved,
                    'line' => 1,
                    'column' => 1,
                ];
            } else {
                $location = [
                    'file' => $resolved,
                    'line' => 1,
                    'column' => 1,
                ];
            }
        }

        $editorUrl = $this->editorLinker->buildUrl($location['file'], $location['line'], $location['column']);
        $openResult = $this->editorLinker->open($location['file'], $location['line'], $location['column']);

        return response()->json([
            'file' => $location['file'],
            'relative_file' => $relativeFile,
            'line' => $location['line'],
            'column' => $location['column'],
            'editor_url' => $editorUrl,
            'opened_via' => $openResult['opened_via'],
            'open_url' => $openResult['opened_via'] === 'url',
            'remote_session' => $openResult['remote_session'],
        ]);
    }

    public function scaffold(Request $request): JsonResponse
    {
        $kind = $request->input('kind');
        $params = $request->input('params', []);
        if (! is_string($kind) || trim($kind) === '' || ! is_array($params)) {
            return response()->json(['error' => 'Invalid scaffold payload: `kind` and `params` are required.'], 422);
        }

        /** @var array<string, mixed> $typedParams */
        $typedParams = $params;

        try {
            $result = $this->scaffolder->create(strtolower(trim($kind)), $typedParams);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        $workerReload = 'not_needed';
        $octaneFlag = $_SERVER['LARAVEL_OCTANE'] ?? getenv('LARAVEL_OCTANE');
        if ($octaneFlag) {
            app()->terminating(static function (): void {
                rescue(static function (): void {
                    Artisan::call('octane:reload');
                }, report: false);
            });
            $workerReload = 'requested';
        }

        $scanned = $this->scanner->scan();
        $saved = $this->store->load();
        $graph = $this->store->mergeWithGraph($scanned, $saved);

        return response()->json([
            'created' => true,
            'kind' => $result['kind'],
            'message' => $result['message'],
            'files' => $result['files'],
            'graph' => $graph,
            'worker_reload' => $workerReload,
        ], 201);
    }
}
