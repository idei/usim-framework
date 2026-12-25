<?php

declare(strict_types=1);

use Idei\Usim\Http\Controllers\DesignMapController;
use Idei\Usim\Http\Controllers\DesignStudioController;
use Idei\Usim\Http\Middleware\EnsureLocalDesignSession;
use Illuminate\Support\Facades\Route;

// Local-only interactive USIM Architecture Map (`/design`, never loaded in production/staging)
Route::middleware(['web', EnsureLocalDesignSession::class])
    ->get('/design', [DesignMapController::class, 'show'])
    ->name('usim.design.map');

// Local-only USIM Layout Studio routes (never loaded in production/staging)
Route::middleware(['web', EnsureLocalDesignSession::class])
    ->prefix('_usim/design')
    ->name('usim.design.')
    ->group(function (): void {
        Route::get('/', [DesignStudioController::class, 'show'])->name('show');
        Route::get('/api/screens', [DesignStudioController::class, 'screens'])->name('api.screens');
        Route::post('/api/screens', [DesignStudioController::class, 'createScreen'])->name('api.screens.create');
        Route::post('/api/extend-screen', [DesignStudioController::class, 'extendScreen'])->name('api.extend-screen');
        Route::get('/api/document', [DesignStudioController::class, 'document'])->name('api.document');
        Route::get('/api/assets/images', [DesignStudioController::class, 'images'])->name('api.assets.images');
        Route::post('/api/preview', [DesignStudioController::class, 'preview'])->name('api.preview');
        Route::post('/api/save', [DesignStudioController::class, 'save'])->name('api.save');
        Route::post('/api/undo', [DesignStudioController::class, 'undo'])->name('api.undo');
        Route::post('/api/code-target', [DesignStudioController::class, 'codeTarget'])->name('api.code-target');
        Route::post('/api/translations/lookup', [DesignStudioController::class, 'translationsLookup'])->name('api.translations.lookup');
        Route::post('/api/translations/suggest-key', [DesignStudioController::class, 'translationsSuggestKey'])->name('api.translations.suggest-key');
        Route::get('/api/map', [DesignMapController::class, 'graph'])->name('api.map.graph');
        Route::post('/api/map/layout', [DesignMapController::class, 'saveLayout'])->name('api.map.layout');
        Route::post('/api/map/open-code', [DesignMapController::class, 'openCode'])->name('api.map.open-code');
        Route::post('/api/map/scaffold', [DesignMapController::class, 'scaffold'])->name('api.map.scaffold');
    });
