<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Open Graph (usado por WhatsApp, Facebook, LinkedIn) --}}
    <meta property="og:title" content="{{ ucfirst(str_replace('-', ' ', $screen)) }}" />
    <meta property="og:description" content="USIM — UI Services Implementation Model {{ $screen }}" />
    <meta property="og:image" content="{{ asset('vendor/idei/usim/images/default-image.png') }}" />
    <meta property="og:url" content="{{ url()->current() }}" />
    <meta property="og:type" content="website" />

    {{-- Twitter Card (fallback adicional) --}}
    <meta name="twitter:card" content="summary_large_image" />
    <meta name="twitter:image" content="{{ asset('vendor/idei/usim/images/default-image.png') }}" />

    <title>{{ ucfirst(str_replace('-', ' ', $screen)) }}</title>
    <script>
        (function applyInitialUsimTheme() {
            try {
                var defaultTheme = @json((string) config('usim.default_theme', 'dark'));
                var storageKey = sessionStorage.getItem('__usim_storage_key__') || @json((string) config('usim.front_store_key', 'usim'));
                var pref = null;
                var localRaw = localStorage.getItem(storageKey);
                if (localRaw) {
                    var localObj = JSON.parse(localRaw);
                    if (localObj && typeof localObj.local_theme === 'string') pref = localObj.local_theme;
                }
                if (!pref) {
                    var sessionRaw = sessionStorage.getItem(storageKey);
                    if (sessionRaw) {
                        var sessionObj = JSON.parse(sessionRaw);
                        if (sessionObj && typeof sessionObj.store_theme === 'string') pref = sessionObj.store_theme;
                    }
                }
                var normalized = (pref || defaultTheme || 'dark').toLowerCase().trim();
                var effective = normalized === 'system'
                    ? (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
                    : (normalized === 'light' || normalized === 'dark' ? normalized : 'dark');
                document.documentElement.setAttribute('data-theme', effective);
                document.documentElement.setAttribute('data-theme-preference', normalized);
                document.documentElement.style.colorScheme = effective;
            } catch (_e) {}
        })();
    </script>
    @php
        $usimAssetVersion = static function (string $relativePath): int {
            $absolutePath = public_path($relativePath);
            return file_exists($absolutePath) ? (int) filemtime($absolutePath) : time();
        };
    @endphp
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/ui-theme-tokens.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/ui-theme-tokens.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/ui-components.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/ui-components.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/uploader/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/uploader/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/carousel/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/carousel/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/image-crop-editor/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/image-crop-editor/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/textarea/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/textarea/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/rich-text/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/rich-text/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/split/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/split/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/container/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/container/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/item-list/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/item-list/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/item-card/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/item-card/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/card-grid/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/card-grid/index.css') }}">
    <link rel="stylesheet"
        href="{{ asset('vendor/idei/usim/css/components/nav-tree/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/nav-tree/index.css') }}">
    @php
        $usimDesignOverlay = \Idei\Usim\Support\DesignOverlayConfig::enabled();
    @endphp
    @if ($usimDesignOverlay)
        <link rel="stylesheet"
            href="{{ asset('vendor/idei/usim/css/design-studio.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/design-studio.css') }}">
        <link rel="stylesheet"
            href="{{ asset('vendor/idei/usim/css/design-overlay.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/design-overlay.css') }}">
    @endif
</head>

<body>
    <main id="main"></main>
    <div id="modal-root"></div>

    @php
        // Obtener todos los parámetros de ruta automáticamente
        $route = request()->route();
        $routeParams = $route ? $route->parameters() : [];

        // Crear un array con prefijo "route_" para diferenciarlos de query params
        $prefixedRouteParams = [];
        foreach ($routeParams as $key => $value) {
            if ($key === 'screen') {
                continue;
            }
            $prefixedRouteParams["route_$key"] = $value;
        }

        // Combinar con params manuales si existen (para compatibilidad)
        $allParams = array_merge($prefixedRouteParams, $params ?? []);
        $usimBroadcastConfig = \Idei\Usim\Support\UsimBroadcastClientConfig::resolve();
    @endphp

    <script>
        // Pass service name from Laravel to JavaScript
        window.SCREEN_NAME = @json($screen);
        window.RESET_STATE = {{ $reset ? 'true' : 'false' }};
        window.PARAMS = @json($allParams);
        window.QUERY_PARAMS = new URLSearchParams(window.location.search);
        window.USIM_ICONS = @json(app(\Idei\Usim\Support\UsimIconRegistry::class)->getManifest());
        window.USIM_ASSET_BASE = @json(rtrim(asset('vendor/idei/usim'), '/'));
        window.USIM_BROADCAST_CONFIG = @json($usimBroadcastConfig);
    </script>
    @if ($usimBroadcastConfig['enabled'] === true)
        <script
            src="{{ asset('vendor/idei/usim/js/vendor/pusher.min.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/vendor/pusher.min.js') }}">
        </script>
        <script
            src="{{ asset('vendor/idei/usim/js/vendor/echo.iife.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/vendor/echo.iife.js') }}">
        </script>
        <script
            src="{{ asset('vendor/idei/usim/js/usim-echo.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/usim-echo.js') }}">
        </script>
    @endif
    <script
        src="{{ asset('vendor/idei/usim/js/component-registry.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/component-registry.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/shared/client-context.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/shared/client-context.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/ui-renderer.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/ui-renderer.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/shared/ui-event.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/shared/ui-event.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/shared/content-render.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/shared/content-render.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/container/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/container/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/label/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/label/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/button/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/button/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/input/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/input/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/select/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/select/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/checkbox/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/checkbox/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/storage/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/storage/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/card/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/card/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/menudropdown/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/menudropdown/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/table/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/table/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/tableheaderrow/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/tableheaderrow/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/tablerow/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/tablerow/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/tablecell/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/tablecell/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/tableheadercell/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/tableheadercell/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/image-crop-editor/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/image-crop-editor/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/image/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/image/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/uploader/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/uploader/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/calendar/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/calendar/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/carousel/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/carousel/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/textarea/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/textarea/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/rich-text/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/rich-text/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/split/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/split/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/timer/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/timer/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/item-list/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/item-list/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/item-card/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/item-card/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/card-grid/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/card-grid/index.js') }}">
    </script>
    <script
        src="{{ asset('vendor/idei/usim/js/components/nav-tree/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/nav-tree/index.js') }}">
    </script>
    @if ($usimDesignOverlay)
        <script>
            window.USIM_DESIGN_OVERLAY = {
                apiBase: @json(url('/_usim/design/api')),
            };
        </script>
        <script
            src="{{ asset('vendor/idei/usim/js/design-studio.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/design-studio.js') }}">
        </script>
        <script
            src="{{ asset('vendor/idei/usim/js/design-overlay.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/design-overlay.js') }}">
        </script>
    @endif
</body>

</html>
