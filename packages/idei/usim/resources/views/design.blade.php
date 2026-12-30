<!DOCTYPE html>
<html lang="en" data-theme="dark" class="usim-design-html">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>USIM Layout Studio</title>
    @php
        $usimAssetVersion = static function (string $relativePath): int {
            $absolutePath = public_path($relativePath);
            return file_exists($absolutePath) ? (int) filemtime($absolutePath) : time();
        };
    @endphp
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/ui-theme-tokens.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/ui-theme-tokens.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/ui-components.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/ui-components.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/uploader/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/uploader/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/carousel/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/carousel/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/textarea/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/textarea/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/rich-text/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/rich-text/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/split/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/split/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/container/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/container/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/item-list/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/item-list/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/item-card/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/item-card/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/card-grid/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/card-grid/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/components/nav-tree/index.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/components/nav-tree/index.css') }}">
    <link rel="stylesheet" href="{{ asset('vendor/idei/usim/css/design-studio.css') }}?v={{ $usimAssetVersion('vendor/idei/usim/css/design-studio.css') }}">
</head>

<body class="usim-design-body">
    <div id="design-studio-app" class="usim-ds-shell">
        <header class="usim-ds-topbar">
            <div class="usim-ds-topbar-left">
                <span class="usim-ds-brand">⚡ USIM Studio</span>
                <select id="ds-screen-select" class="usim-ds-select" aria-label="Select screen"></select>
                <button type="button" id="ds-new-screen-btn" class="usim-ds-btn" title="Create a new declarative screen">+ New</button>
                <label class="usim-ds-inline-check" title="Show built-in vendor screens in read-only mode">
                    <input type="checkbox" id="ds-include-vendor">
                    <span>Vendor</span>
                </label>
                <span id="ds-readonly-badge" class="usim-ds-pill is-warning" hidden>Read-only</span>
                <button type="button" id="ds-extend-screen-btn" class="usim-ds-btn is-primary" title="Create an inheritance override in app/ so you can edit this vendor screen" hidden>✨ Extend in App</button>
                <span id="ds-dirty-badge" class="usim-ds-pill is-dirty" hidden>● Unsaved</span>
            </div>

            <div class="usim-ds-topbar-center">
                <div class="usim-ds-segmented" id="ds-viewport-group" role="group" aria-label="Viewport size">
                    <button type="button" class="usim-ds-seg-btn is-active" data-viewport="desktop" title="Desktop (1280×800)">💻 Desktop</button>
                    <button type="button" class="usim-ds-seg-btn" data-viewport="tablet" title="Tablet (768×1024)">📱 Tablet</button>
                    <button type="button" class="usim-ds-seg-btn" data-viewport="mobile" title="Mobile (390×844)">📱 Mobile</button>
                </div>
                <button type="button" id="ds-orientation-btn" class="usim-ds-btn is-ghost" title="Toggle Portrait / Landscape orientation" disabled>↻ Landscape</button>
                <span id="ds-viewport-meta" class="usim-ds-pill" title="Simulated ClientContext classes">expanded · medium-h</span>
                <label class="usim-ds-inline-check" title="Show components with visible: false">
                    <input type="checkbox" id="ds-show-hidden" checked>
                    <span>Hidden</span>
                </label>
                <select id="ds-locale-select" class="usim-ds-select is-compact" title="Preview language" aria-label="Preview language" hidden></select>
                <button type="button" id="ds-theme-toggle" class="usim-ds-btn is-ghost" title="Toggle Dark/Light theme">🌙</button>
            </div>

            <div class="usim-ds-topbar-right">
                <button type="button" id="ds-undo-btn" class="usim-ds-btn" title="Undo unsaved edit (Ctrl+Z)" disabled>↩</button>
                <button type="button" id="ds-redo-btn" class="usim-ds-btn" title="Redo unsaved edit (Ctrl+Y)" disabled>↪</button>
                <button type="button" id="ds-disk-undo-btn" class="usim-ds-btn" title="Rollback last saved files on disk" disabled>⟲ Rollback</button>
                <button type="button" id="ds-diff-btn" class="usim-ds-btn">Diff YAML</button>
                <button type="button" id="ds-save-btn" class="usim-ds-btn is-primary" disabled>💾 Save</button>
            </div>
        </header>

        <div class="usim-ds-slots-bar">
            <div class="usim-ds-slots-tabs" id="ds-slots-tabs"></div>
            <div class="usim-ds-slots-actions">
                <select id="ds-add-slot-select" class="usim-ds-select is-compact" aria-label="Add layout slot">
                    <option value="">+ Add slot…</option>
                    <option value="top_bar">top_bar</option>
                    <option value="left_panel">left_panel</option>
                    <option value="right_panel">right_panel</option>
                    <option value="bottom_panel">bottom_panel</option>
                    <option value="status_bar">status_bar</option>
                </select>
                <span id="ds-meta-info" class="usim-ds-meta-info"></span>
            </div>
        </div>

        <div class="usim-ds-workspace">
            <aside class="usim-ds-left">
                <div class="usim-ds-pane-tabs">
                    <button type="button" class="usim-ds-pane-tab is-active" data-left-tab="palette">Palette</button>
                    <button type="button" class="usim-ds-pane-tab" data-left-tab="outline">Outline</button>
                </div>
                <div id="ds-palette-panel" class="usim-ds-pane-body"></div>
                <div id="ds-outline-panel" class="usim-ds-pane-body" hidden></div>
            </aside>

            <div class="usim-ds-resize-handle" id="ds-resize-left" data-resize-panel="left" role="separator" aria-orientation="vertical" title="Drag to resize · double-click to reset"></div>

            <main class="usim-ds-stage">
                <div id="ds-validation-bar" class="usim-ds-validation-bar" hidden></div>
                <div class="usim-ds-viewport-wrap" id="ds-viewport-wrap" data-viewport="desktop">
                    <div id="design-canvas-mount" class="usim-ds-canvas-mount"></div>
                    <div id="ds-selection-bar" class="usim-ds-selection-bar" hidden>
                        <span id="ds-selection-tag" class="usim-ds-selection-tag"></span>
                        <button type="button" data-sel-act="up" title="Move up">↑</button>
                        <button type="button" data-sel-act="down" title="Move down">↓</button>
                        <button type="button" data-sel-act="span-dec" title="Decrease span">−span</button>
                        <button type="button" data-sel-act="span-inc" title="Increase span">+span</button>
                        <button type="button" data-sel-act="duplicate" title="Duplicate">⧉</button>
                        <button type="button" data-sel-act="delete" title="Delete" class="is-danger">🗑</button>
                    </div>
                </div>
            </main>

            <div class="usim-ds-resize-handle" id="ds-resize-right" data-resize-panel="right" role="separator" aria-orientation="vertical" title="Drag to resize · double-click to reset"></div>

            <aside class="usim-ds-right">
                <div class="usim-ds-pane-header">
                    <span>Inspector</span>
                    <span id="ds-inspector-type" class="usim-ds-pill"></span>
                </div>
                <div id="ds-inspector-body" class="usim-ds-pane-body">
                    <div class="usim-ds-empty-hint">Select any component on the canvas or outline to edit its properties.</div>
                </div>
            </aside>
        </div>
    </div>

    <div id="ds-diff-modal" class="usim-ds-modal-overlay" hidden>
        <div class="usim-ds-modal">
            <div class="usim-ds-modal-header">
                <h3>YAML Diff &amp; Code Synchronization</h3>
                <button type="button" id="ds-diff-close" class="usim-ds-btn is-ghost">✕</button>
            </div>
            <div class="usim-ds-modal-body">
                <div id="ds-sync-summary" class="usim-ds-sync-box"></div>
                <div id="ds-diff-lines" class="usim-ds-diff-view"></div>
            </div>
            <div class="usim-ds-modal-footer">
                <div class="usim-ds-sync-toggles">
                    <label class="usim-ds-inline-check">
                        <input type="checkbox" id="ds-sync-props" checked>
                        <span>Sync Screen PHP properties</span>
                    </label>
                    <label class="usim-ds-inline-check">
                        <input type="checkbox" id="ds-sync-handlers" checked>
                        <span>Sync button <code>onXxx()</code> stubs</span>
                    </label>
                    <label class="usim-ds-inline-check" id="ds-sync-remove-orphans-wrap">
                        <input type="checkbox" id="ds-sync-remove-orphans" checked>
                        <span>Remove unused orphaned PHP properties</span>
                    </label>
                    <label class="usim-ds-inline-check" id="ds-sync-request-wrap">
                        <input type="checkbox" id="ds-sync-request" checked>
                        <span>Sync linked <code>UIRequest</code> rules</span>
                    </label>
                </div>
                <div class="usim-ds-modal-actions">
                    <button type="button" id="ds-diff-cancel" class="usim-ds-btn">Close</button>
                    <button type="button" id="ds-modal-save-btn" class="usim-ds-btn is-primary">💾 Confirm &amp; Save</button>
                </div>
            </div>
        </div>
    </div>

    <div id="ds-new-screen-modal" class="usim-ds-modal-overlay" hidden>
        <div class="usim-ds-modal is-compact">
            <div class="usim-ds-modal-header">
                <h3>New Declarative Screen</h3>
                <button type="button" id="ds-new-screen-close" class="usim-ds-btn is-ghost">✕</button>
            </div>
            <div class="usim-ds-modal-body">
                <div class="usim-ds-prop-row">
                    <label for="ds-new-screen-name">Screen Name</label>
                    <input type="text" id="ds-new-screen-name" placeholder="Orders/OrderSummary">
                </div>
                <div class="usim-ds-prop-row">
                    <label for="ds-new-screen-type">Preset</label>
                    <select id="ds-new-screen-type">
                        <option value="basic">basic</option>
                        <option value="workspace">workspace</option>
                        <option value="modal">modal</option>
                        <option value="kiosk">kiosk</option>
                    </select>
                </div>
                <div class="usim-ds-prop-row">
                    <label for="ds-new-screen-visibility">Visibility</label>
                    <select id="ds-new-screen-visibility">
                        <option value="public">public</option>
                        <option value="authenticated">authenticated</option>
                        <option value="guest">guest</option>
                    </select>
                </div>
                <label class="usim-ds-prop-check">
                    <input type="checkbox" id="ds-new-screen-request">
                    <span>Scaffold matching <code>UIRequest</code></span>
                </label>
                <label class="usim-ds-prop-check">
                    <input type="checkbox" id="ds-new-screen-i18n" checked>
                    <span>Generate EN/ES lang files (<code>--i18n</code>)</span>
                </label>
            </div>
            <div class="usim-ds-modal-footer">
                <div class="usim-ds-modal-actions">
                    <button type="button" id="ds-new-screen-cancel" class="usim-ds-btn">Cancel</button>
                    <button type="button" id="ds-new-screen-submit" class="usim-ds-btn is-primary">✨ Create Screen</button>
                </div>
            </div>
        </div>
    </div>

    <div id="ds-toast" class="usim-ds-toast" hidden></div>

    <script>
        window.USIM_DISABLE_AUTO_BOOT = true;
        window.USIM_ICONS = @json(app(\Idei\Usim\Support\UsimIconRegistry::class)->getManifest());
        window.USIM_ASSET_BASE = @json(rtrim(asset('vendor/idei/usim'), '/'));
        window.USIM_DESIGN_BOOT = {
            initialScreen: @json($initialScreen),
            token: @json($designToken),
            apiBase: @json(url('/_usim/design/api')),
            csrfToken: @json(csrf_token()),
        };
    </script>
    <script src="{{ asset('vendor/idei/usim/js/component-registry.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/component-registry.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/ui-renderer.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/ui-renderer.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/shared/ui-event.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/shared/ui-event.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/shared/content-render.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/shared/content-render.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/container/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/container/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/label/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/label/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/button/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/button/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/input/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/input/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/select/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/select/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/checkbox/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/checkbox/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/card/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/card/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/table/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/table/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/tableheaderrow/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/tableheaderrow/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/tablerow/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/tablerow/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/tablecell/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/tablecell/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/tableheadercell/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/tableheadercell/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/image/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/image/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/uploader/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/uploader/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/textarea/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/textarea/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/rich-text/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/rich-text/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/split/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/split/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/item-list/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/item-list/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/item-card/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/item-card/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/components/card-grid/index.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/components/card-grid/index.js') }}"></script>
    <script src="{{ asset('vendor/idei/usim/js/design-studio.js') }}?v={{ $usimAssetVersion('vendor/idei/usim/js/design-studio.js') }}"></script>
</body>

</html>
