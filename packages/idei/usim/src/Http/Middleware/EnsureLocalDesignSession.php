<?php

declare(strict_types=1);

namespace Idei\Usim\Http\Middleware;

use Closure;
use Idei\Usim\Design\DesignSessionManager;
use Idei\Usim\Support\DesignOverlayConfig;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Local-only security guard for USIM Layout Studio and In-App Design Overlay routes:
 * 1. Application environment must be `local` or `testing`.
 * 2. Request must originate from loopback/private local interface.
 * 3. Request must carry a valid ephemeral CLI token from `php artisan usim:design`,
 *    unless the In-App Design Overlay is enabled (`DesignOverlayConfig::enabled()`),
 *    in which case state-changing POSTs remain protected by `web` CSRF middleware.
 */
final class EnsureLocalDesignSession
{
    public function __construct(
        private readonly DesignSessionManager $sessions,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->environment(['local', 'testing'])) {
            abort(404);
        }

        if (! $this->sessions->isLoopbackRequest($request)) {
            abort(403, 'USIM Layout Studio is restricted to local development requests.');
        }

        $token = $this->sessions->extractTokenFromRequest($request);
        if (! $this->sessions->isValidToken($token) && ! DesignOverlayConfig::enabled()) {
            if ($request->expectsJson() || str_contains($request->path(), '/api/')) {
                return response()->json([
                    'error' => 'Invalid or expired USIM Layout Studio session token. Run `php artisan usim:design` to start a new session.',
                ], 403);
            }

            abort(403, 'Invalid or expired USIM Layout Studio session token. Run `php artisan usim:design` to start a new session.');
        }

        /** @var Response $response */
        $response = $next($request);

        $queryToken = $request->query('token');
        if (is_string($queryToken) && trim($queryToken) !== '' && $token !== null) {
            $response->headers->setCookie(
                cookie(
                    name: DesignSessionManager::COOKIE_NAME,
                    value: $token,
                    minutes: 240,
                    path: '/_usim/design',
                    secure: $request->isSecure(),
                    httpOnly: true,
                    sameSite: 'strict',
                )
            );
        }

        return $response;
    }
}
