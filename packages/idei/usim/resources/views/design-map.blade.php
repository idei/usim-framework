<!DOCTYPE html>
<html lang="en" data-theme="dark" class="usim-dm-html">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ $csrfToken }}">
    <title>USIM Architecture Map</title>
    @php
        $usimDesignAssetBase = rtrim((string) ($assetBase ?? url('/_usim/design/assets')), '/');
        $usimAssetVersion = static function (string $relativePath): int {
            $packagePath = dirname(__DIR__, 2).'/resources/assets/'.ltrim($relativePath, '/');
            if (file_exists($packagePath)) {
                return (int) filemtime($packagePath);
            }
            $publicPath = public_path('vendor/idei/usim/'.ltrim($relativePath, '/'));
            return file_exists($publicPath) ? (int) filemtime($publicPath) : time();
        };
    @endphp
    <link rel="stylesheet" href="{{ $usimDesignAssetBase }}/ui-theme-tokens.css?v={{ $usimAssetVersion('css/ui-theme-tokens.css') }}">
    <link rel="stylesheet" href="{{ $usimDesignAssetBase }}/ui-components.css?v={{ $usimAssetVersion('css/ui-components.css') }}">
    <link rel="stylesheet" href="{{ $usimDesignAssetBase }}/design-map.css?v={{ $usimAssetVersion('css/design-map.css') }}">
</head>

<body class="usim-dm-body">
    <div id="design-map-app" class="usim-dm-shell">
        <header class="usim-dm-topbar">
            <div class="usim-dm-topbar-row is-primary">
                <div class="usim-dm-topbar-group">
                    <span class="usim-dm-brand">🗺 USIM Architecture Map</span>
                    <a href="/_usim/install?mode=day2" id="dm-open-install-studio" class="usim-dm-btn" title="Configure features, roles, devices &amp; use cases">🧩 Access &amp; Features</a>
                    <input type="search" id="dm-search" class="usim-dm-input is-search" placeholder="Search classes, folders, tables…">
                    <div class="usim-dm-segmented" id="dm-perspective-mode" role="group" aria-label="View perspective">
                        <span class="usim-dm-seg-label">View</span>
                        <button type="button" class="usim-dm-seg-btn is-active" data-perspective="layered" title="5-layer architecture matrix grouped by feature swimlanes">Layered</button>
                        <button type="button" class="usim-dm-seg-btn" data-perspective="flow" title="Screen-to-screen navigation and modals">User Flow</button>
                        <button type="button" class="usim-dm-seg-btn" data-perspective="slice" title="Isolated end-to-end vertical slice for one screen or feature">Slice</button>
                        <button type="button" class="usim-dm-seg-btn" data-perspective="classes" title="UML Class Diagram with stereotypes, attributes, methods, inheritance &amp; associations">Classes</button>
                        <button type="button" class="usim-dm-seg-btn" data-perspective="data_model" title="Relational Data Model (ERD) with tables, PK/FK columns &amp; cardinality">Data Model</button>
                        <button type="button" class="usim-dm-seg-btn" data-perspective="free" title="Manual 2D canvas using saved usim-map.yaml positions">Free</button>
                    </div>
                </div>

                <div class="usim-dm-topbar-group is-sticky-right">
                    <button type="button" id="dm-zoom-out" class="usim-dm-btn" title="Zoom out">−</button>
                    <span id="dm-zoom-label" class="usim-dm-zoom-label">100%</span>
                    <button type="button" id="dm-zoom-in" class="usim-dm-btn" title="Zoom in">+</button>
                    <button type="button" id="dm-fit-btn" class="usim-dm-btn" title="Fit map to view">Fit</button>
                    <button type="button" id="dm-autolayout-btn" class="usim-dm-btn" title="Reset column positions">Auto</button>
                    <button type="button" id="dm-theme-toggle" class="usim-dm-btn is-ghost" title="Toggle Dark/Light theme">🌙</button>
                    <button type="button" id="dm-refresh-btn" class="usim-dm-btn" title="Rescan application">↻</button>

                    <div class="usim-dm-divider"></div>

                    <span id="dm-dirty-badge" class="usim-dm-pill is-dirty" hidden>● Unsaved</span>
                    <span id="dm-save-status" class="usim-dm-save-status" aria-live="polite" hidden></span>
                    <button type="button" id="dm-save-btn" class="usim-dm-btn is-primary" title="Save layout to usim-map.yaml (Ctrl+S)" disabled>💾 Save</button>
                </div>
            </div>

            <div class="usim-dm-topbar-row is-secondary">
                <div class="usim-dm-topbar-group usim-dm-filters" id="dm-filters">
                    <button type="button" class="usim-dm-filter is-active" data-layer="screen">Screens</button>
                    <button type="button" class="usim-dm-filter is-active" data-layer="request">Requests</button>
                    <button type="button" class="usim-dm-filter is-active" data-layer="dto" data-auxiliary="true" title="Toggle DTOs (shown as contract badges in Layered view)">DTOs</button>
                    <button type="button" class="usim-dm-filter is-active" data-layer="enum" data-auxiliary="true" title="Toggle Enums (shown as selection-list domain badges in Layered view)">Enums</button>
                    <button type="button" class="usim-dm-filter is-active" data-layer="service">Services</button>
                    <button type="button" class="usim-dm-filter is-active" data-layer="provider" data-auxiliary="true" title="Toggle Providers (shown as wiring badges in Layered view)">Providers</button>
                    <button type="button" class="usim-dm-filter is-active" data-layer="repository">Repositories</button>
                    <button type="button" class="usim-dm-filter is-active" data-layer="datastore">Data Stores</button>
                </div>

                <div class="usim-dm-topbar-group">
                    <div class="usim-dm-segmented" id="dm-vendor-mode" role="group" aria-label="Vendor visibility">
                        <span class="usim-dm-seg-label">Vendor</span>
                        <button type="button" class="usim-dm-seg-btn is-active" data-vendor-mode="hidden" title="Hide vendor classes">Hidden</button>
                        <button type="button" class="usim-dm-seg-btn" data-vendor-mode="referenced" title="Show only vendor classes referenced by your app">Referenced</button>
                        <button type="button" class="usim-dm-seg-btn" data-vendor-mode="all" title="Show all vendor classes">All</button>
                    </div>

                    <div class="usim-dm-divider"></div>

                    <button type="button" id="dm-toggle-folders" class="usim-dm-filter is-active" title="Group elements by folder as UML packages">📁 Folders</button>
                    <button type="button" id="dm-collapse-all" class="usim-dm-btn is-compact" title="Collapse all folder packages">⊟</button>
                    <button type="button" id="dm-expand-all" class="usim-dm-btn is-compact" title="Expand all folder packages">⊞</button>
                    <button type="button" id="dm-toggle-testing" class="usim-dm-filter" title="Show/hide Testing folders">🧪 Testing</button>
                    <button type="button" id="dm-toggle-spotlight" class="usim-dm-filter is-active" title="Dim unrelated elements on selection">🔦 Focus</button>
                    <button type="button" id="dm-toggle-snap" class="usim-dm-filter is-active" title="Snap nodes to 24px grid in Free mode (hold Alt to bypass)" hidden>🧲 Snap</button>
                </div>
            </div>
        </header>

        <div class="usim-dm-workspace">
            <aside class="usim-dm-left">
                <div class="usim-dm-section">
                    <div class="usim-dm-section-title">Tool</div>
                    <div class="usim-dm-tool-group">
                        <button type="button" id="dm-tool-select" class="usim-dm-tool-btn is-active">↖ Select / Drag</button>
                        <button type="button" id="dm-tool-connect" class="usim-dm-tool-btn">🔗 Connect Edge</button>
                    </div>
                </div>

                <div class="usim-dm-section">
                    <div class="usim-dm-section-header">
                        <div class="usim-dm-section-title">Folders / Domains</div>
                        <button type="button" id="dm-new-folder-btn" class="usim-dm-btn is-compact" title="Create a reusable folder/domain in usim-map.yaml">+ New</button>
                    </div>
                    <div id="dm-folders-list" class="usim-dm-folders-list"></div>
                </div>

                <div class="usim-dm-section">
                    <div class="usim-dm-section-title">Create Artifact</div>
                    <div class="usim-dm-palette">
                        <button type="button" class="usim-dm-palette-btn" data-create="screen"><span>🖥</span> Screen</button>
                        <button type="button" class="usim-dm-palette-btn" data-create="crud"><span>🧩</span> Master-Detail CRUD</button>
                        <button type="button" class="usim-dm-palette-btn" data-create="extend"><span>🧬</span> Extend Feature</button>
                        <button type="button" class="usim-dm-palette-btn" data-create="dto"><span>📦</span> DTO</button>
                        <button type="button" class="usim-dm-palette-btn" data-create="enum"><span>🏷</span> Enum</button>
                        <button type="button" class="usim-dm-palette-btn" data-create="request"><span>🛡</span> UIRequest</button>
                        <button type="button" class="usim-dm-palette-btn" data-create="service"><span>⚙</span> Service</button>
                        <button type="button" class="usim-dm-palette-btn" data-create="repository"><span>🗄</span> Repository</button>
                        <button type="button" class="usim-dm-palette-btn" data-create="external_store"><span>☁</span> External Store</button>
                    </div>
                </div>

                <div class="usim-dm-section">
                    <div class="usim-dm-section-title">Summary</div>
                    <div id="dm-summary" class="usim-dm-summary">Loading…</div>
                </div>
            </aside>

            <div class="usim-dm-resize-handle" id="dm-resize-left" data-resize-panel="left" role="separator" aria-orientation="vertical" title="Drag to resize · double-click to reset"></div>

            <main class="usim-dm-stage" id="dm-stage">
                <div id="dm-slice-banner" class="usim-dm-slice-banner" hidden></div>
                <div class="usim-dm-world" id="dm-world">
                    <div class="usim-dm-backdrop-layer" id="dm-backdrop-layer"></div>
                    <div class="usim-dm-groups-layer" id="dm-groups-layer"></div>
                    <svg class="usim-dm-edges-svg" id="dm-edges-svg">
                        <defs>
                            <marker id="dm-arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                <path d="M 0 1 L 10 5 L 0 9 z" fill="currentColor"></path>
                            </marker>
                            <marker id="dm-arrow-active" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                <path d="M 0 1 L 10 5 L 0 9 z" fill="#3b82f6"></path>
                            </marker>
                            <marker id="dm-arrow-vendor" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="5" markerHeight="5" orient="auto-start-reverse">
                                <path d="M 0 1 L 10 5 L 0 9 z" fill="currentColor"></path>
                            </marker>
                            <marker id="dm-arrow-upstream" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                <path d="M 0 1 L 10 5 L 0 9 z" fill="#10b981"></path>
                            </marker>
                            <marker id="dm-arrow-skip" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                <path d="M 0 1 L 10 5 L 0 9 z" fill="#f59e0b"></path>
                            </marker>
                            <marker id="dm-arrow-modal" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                <path d="M 0 1 L 10 5 L 0 9 z" fill="#a855f7"></path>
                            </marker>
                            <marker id="dm-arrow-uml-hollow" viewBox="0 0 12 12" refX="11" refY="6" markerWidth="8" markerHeight="8" orient="auto-start-reverse">
                                <path d="M 1 1 L 11 6 L 1 11 z" fill="var(--ui-surface, #161b22)" stroke="#10b981" stroke-width="1.6"></path>
                            </marker>
                            <marker id="dm-arrow-erd" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="6" markerHeight="6" orient="auto-start-reverse">
                                <path d="M 0 1 L 10 5 L 0 9 z" fill="#06b6d4"></path>
                            </marker>
                        </defs>
                    </svg>
                    <div class="usim-dm-nodes-layer" id="dm-nodes-layer"></div>
                </div>
                <div id="dm-arch-bar" class="usim-dm-arch-bar"></div>
                <div id="dm-hint-bar" class="usim-dm-hint-bar" hidden></div>
            </main>

            <div class="usim-dm-resize-handle" id="dm-resize-right" data-resize-panel="right" role="separator" aria-orientation="vertical" title="Drag to resize · double-click to reset"></div>

            <aside class="usim-dm-right">
                <div class="usim-dm-inspector-header">
                    <span>Inspector</span>
                    <span id="dm-inspector-badge" class="usim-dm-pill"></span>
                </div>
                <div id="dm-inspector-body" class="usim-dm-inspector-body">
                    <div class="usim-dm-empty">Click any node, package, or edge to inspect details. Double-click a Screen to open the Designer, a package header to collapse/expand, or any Service/method to jump to code.</div>
                </div>
            </aside>
        </div>
    </div>

    <div id="dm-designer-modal" class="usim-dm-modal-overlay" hidden>
        <div class="usim-dm-designer-shell">
            <div class="usim-dm-designer-bar">
                <button type="button" id="dm-designer-back" class="usim-dm-btn">← Back to Architecture Map</button>
                <span id="dm-designer-title" class="usim-dm-designer-title"></span>
                <a id="dm-designer-live-link" href="#" target="_blank" rel="noopener" class="usim-dm-btn">↗ Open Live Screen</a>
            </div>
            <iframe id="dm-designer-frame" class="usim-dm-designer-frame" src="about:blank" title="USIM Screen Designer"></iframe>
        </div>
    </div>

    <div id="dm-scaffold-modal" class="usim-dm-modal-overlay" hidden>
        <div class="usim-dm-modal">
            <div class="usim-dm-modal-header">
                <h3 id="dm-scaffold-title">Create Artifact</h3>
                <button type="button" id="dm-scaffold-close" class="usim-dm-btn is-ghost">✕</button>
            </div>
            <div class="usim-dm-modal-body" id="dm-scaffold-fields"></div>
            <div class="usim-dm-modal-footer">
                <button type="button" id="dm-scaffold-cancel" class="usim-dm-btn">Cancel</button>
                <button type="button" id="dm-scaffold-submit" class="usim-dm-btn is-primary">Create</button>
            </div>
        </div>
    </div>

    <div id="dm-toast" class="usim-dm-toast" hidden></div>

    <script>
        window.USIM_DESIGN_MAP_BOOT = {
            apiBase: @json($apiBase),
            studioUrl: @json($studioUrl),
            csrfToken: @json($csrfToken),
            extendTargets: @json($extendTargets ?? []),
        };
    </script>
    <script src="{{ $usimDesignAssetBase }}/design-map.js?v={{ $usimAssetVersion('js/design-map.js') }}"></script>
</body>

</html>
