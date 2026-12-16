<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Controllers;

use Idei\Usim\Support\UsimConfig;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UsimAppController
{
    public function __invoke(Request $request, UsimConfig $usimConfig, ?string $screen = 'home'): View|JsonResponse
    {
        if ($screen === 'favicon.ico') {
            abort(404);
        }

        if ($usimConfig->headlessMode) {
            return response()->json([
                'error' => 'Headless mode enabled',
                'message' => 'USIM is running in headless mode. Use /api/ui endpoints directly.',
                'api_documentation' => 'Consume GET /api/ui/{screen} for initial load and POST /api/ui-event for interactions.',
            ], 406);
        }

        $screenRoute = $screen ?? 'home';
        $reset = (bool) $request->query('reset', false);

        return view('usim::app', [
            'screen' => $screenRoute,
            'reset' => $reset,
        ]);
    }
}
