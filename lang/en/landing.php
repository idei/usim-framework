<?php

return [
    // Legacy keys (backwards compatibility)
    'badge' => 'USIM v5.2 · Server-Driven UI for Laravel 13+',
    'lead' => 'Build complete web, mobile, and IoT applications in pure PHP using declarative Screens, .layout.yaml files, and incremental delta diffs. Ships with a Vendor-First Auth/Admin/Units suite, 10 hexagonal persistence ports, a WYSIWYG designer, and an interactive Architecture Map.',
    'actions' => [
        'open_app' => 'Open app',
        'documentation' => 'Documentation',
    ],
    'highlights' => [
        'screen_backend_title' => 'Screen-based backend UI',
        'screen_backend_text' => 'Define full pages in PHP + .layout.yaml with deterministic component IDs.',
        'incremental_title' => 'Incremental updates',
        'incremental_text' => 'Send only UI diffs after each event for fast, predictable interactions.',
        'auth_i18n_title' => 'Vendor-First Suite & i18n',
        'auth_i18n_text' => 'Built-in inline OTP Auth, unit-scoped roles, Devices v2, and locale switching.',
    ],
    'quickstart' => [
        'title' => 'Quick Start',
        'steps' => [
            'first' => 'Define your Screen in app/UI/Screens alongside its .layout.yaml.',
            'second' => 'Trigger typed actions with on<ActionName>(UIRequest) handlers.',
            'third' => 'Keep the single source of truth in backend state.',
        ],
    ],

    // Internal navigation
    'nav' => [
        'whats_new' => "What's New",
        'architecture' => 'Architecture',
        'design_tools' => 'Design Tools',
        'commands' => 'Commands',
        'examples' => 'Examples',
        'getting_started' => 'Getting Started',
        'institutes' => 'Institutes',
        'github' => 'GitHub',
        'open_app' => 'Open app',
        'arch_map' => 'Map /design',
    ],

    // Hero
    'hero' => [
        'title' => 'Modern interfaces, 100% from PHP.',
        'subtitle_accent' => 'Server-Driven UI for Laravel 13+.',
        'cta_start' => 'Get started',
        'cta_architecture' => 'Explore architecture',
        'cta_commands' => 'Browse commands',
        'cta_github' => 'View on GitHub',
        'stats' => [
            'version_value' => 'v5.5.1',
            'version_label' => 'PHP 8.5.x · Laravel 13+',
            'ports_value' => '10 Ports',
            'ports_label' => 'eloquent · file · memory',
            'cli_value' => '11 Commands',
            'cli_label' => 'With --dry-run & LIFO --undo',
            'js_value' => 'Zero JS',
            'js_label' => 'PHP Screens + .layout.yaml',
        ],
        'tabs' => [
            'screen' => 'OrderOverview.php',
            'layout' => 'order-overview.layout.yaml',
            'terminal' => 'Terminal',
        ],
    ],

    // What's new v4.5 – v5.2
    'whats_new' => [
        'tag' => "What's New · v4.5 – v5.2",
        'title' => 'Everything a modern system needs, ready for production',
        'lead' => 'From live WYSIWYG layout editing, client-agnostic ClientContext protocol, and UML actors/devices modeling to Day-2 field evolution and secure IoT device delegation.',
        'items' => [
            'studio' => [
                'version' => 'v4.6 – v5.2',
                'title' => 'Layout Studio & In-App Overlay',
                'desc' => 'Visually edit .layout.yaml with drag-and-drop, Portrait/Landscape orientation preview, direct VS Code/Cursor code jumps, inline lang/ translation editing, and one-click "Extend in App" for vendor screens.',
                'meta' => 'usim:design · ⚡ Design (Alt+Shift+D)',
            ],
            'map' => [
                'version' => 'v4.7 – v4.8.5',
                'title' => 'USIM Architecture Map (/design)',
                'desc' => 'Four perspectives (Layered, User Flow, Vertical Slice, and Free with 24px snap-to-grid & 8 ports). Surfaces DTO/DI badges, detects layer skips, and saves to usim-map.yaml.',
                'meta' => 'GET /design · local-only',
            ],
            'installer' => [
                'version' => 'v4.9',
                'title' => 'Modular Installer & Web Modeler',
                'desc' => 'Configure apps at /_usim/install with 4 archetype presets and a live Actors/Devices/Use-Cases UML diagram. Features implicit single-unit mode (main) and 404 isFeatureEnabled() gating.',
                'meta' => 'usim:install --web · /_usim/install',
            ],
            'evolution' => [
                'version' => 'v4.5 & v4.10',
                'title' => 'Day-2 Evolution & Unified usim:extend',
                'desc' => 'Add or remove fields across YAML, Screen, DTO, UIRequest, Repo, Model, Migration, and i18n. Extend users with string(13):unique, --on-register, --in-users-manager, and atomic rollback.',
                'meta' => 'usim:field · usim:extend user',
            ],
            'devices' => [
                'version' => 'v4.9',
                'title' => 'Devices v2: IoT API Keys & Delegation',
                'desc' => 'Hashed API keys with rotation and usim.device middleware for headless IoT. Personal devices (VR, accessibility) enforce scoped delegation and block forbidden scopes even for root.',
                'meta' => 'PersonalDevicesDialog · usim.device',
            ],
            'hexagonal' => [
                'version' => 'v3.8 – v4.1',
                'title' => '10 Ports, Live Refresh & AI Jobs',
                'desc' => 'Swappable persistence (eloquent, file, memory, or custom), 5-level live refresh (hasDataChanged, on_focus, Timer, BroadcastChannel, Reverb/Echo), inline usim:jobs tracking, and @username.',
                'meta' => 'Zero-SQL · Reverb · Laravel 13 AI',
            ],
        ],
    ],

    // Architecture
    'architecture' => [
        'tag' => 'Architecture',
        'title' => 'A 5-layer pipeline, decoupled and client-agnostic',
        'lead' => 'The server owns state, authorization, and business rules as the single source of truth. Any client renders the JSON contract and applies only incremental UI deltas.',
        'diagram' => [
            'clients_title' => 'Agnostic Clients',
            'web_client' => 'Web SPA Renderer',
            'web_sub' => 'HTML · CSS · Modular JS',
            'headless_client' => 'Headless / Mobile / IoT',
            'headless_sub' => 'USIM_HEADLESS_MODE · usim.device',
            'ai_client' => 'AI Agents / MCP',
            'ai_sub' => 'Screen::getAgentContext()',
            'protocol_badge' => 'SDUI JSON Contract + Incremental Diffs',
            'protocol_sub' => 'GET /api/ui/{screen}  ·  POST /api/ui-event  ·  X-USIM-Client-Context  ·  X-USIM-Storage  ·  Reverb / Echo',
            'core_label' => 'Laravel Backend · 5-Layer USIM Pipeline',
            'layer_1' => '1. Presentation',
            'layer_1_sub' => 'Screens · .layout.yaml',
            'layer_2' => '2. Boundary',
            'layer_2_sub' => 'UIRequest · Auth · Guard',
            'layer_3' => '3. Application',
            'layer_3_sub' => 'Services · DTOs · Jobs',
            'layer_4' => '4. Persistence',
            'layer_4_sub' => '10 Hexagonal Ports',
            'layer_5' => '5. Data Stores',
            'layer_5_sub' => 'Eloquent | File | Memory',
            'tooling_title' => 'Local-Only Visual Tooling (APP_ENV=local)',
            'tooling_items' => 'Layout Studio (/_usim/design)  ·  In-App Overlay (Alt+Shift+D)  ·  Architecture Map (/design)  ·  Web Installer (/_usim/install)',
        ],
        'pillars' => [
            'vendor_first' => [
                'badge' => 'Zero-Copy',
                'title' => 'Extensible Vendor-First Suite',
                'desc' => 'Auth (Login, Register, Profile, OTP, ChangeEmail/PasswordDialog), Registered, Admin/*, Units/*, Device/*, and layouts ship from vendor/idei/usim. Override only when needed via inheritance with usim:extend.',
            ],
            'hexagonal' => [
                'badge' => 'SOLID · DIP',
                'title' => '10 Hexagonal Ports',
                'desc' => 'users, roles, permissions, units, unit_invitations, invitations, languages, translations, devices, and jobs sit behind pure PHP contracts. Mix SQL, git-tracked files, or memory in one app.',
            ],
            'live_refresh' => [
                'badge' => '5 Levels',
                'title' => 'Live Refresh & Real-Time',
                'desc' => 'Scale progressively: hasDataChanged(), refresh: YAML with on_focus, adaptive Timer with backoff, cross-tab BroadcastChannel, and vendor-first Reverb/Echo (Signal-then-Sync).',
            ],
            'runtime' => [
                'badge' => 'Production',
                'title' => 'Client-Agnostic, Octane & Fast Tests',
                'desc' => 'Semantic ClientContext protocol (width/height/orientation), persistent local_* storage, system theme, API-only mode (USIM_HEADLESS_MODE=true), and RoadRunner/Octane-safe execution. Test full interactive flows with ScreenTestHarness, uiScenario(), and verifyEmail() in Pest.',
            ],
        ],
    ],

    // Visual screen design tools
    'design_tools' => [
        'tag' => 'Screen Design Tools',
        'title' => 'Design, inspect, and evolve your screens visually',
        'lead' => 'Four integrated local tools for editing .layout.yaml files, live screens, architecture diagrams, and feature permissions without leaving your project.',
        'local_note' => 'Direct buttons to /design, /_usim/design, and /_usim/install are only rendered in local (localhost) mode and are automatically hidden in production and staging.',
        'tabs' => [
            'studio' => [
                'tab_label' => 'Layout Studio',
                'badge' => 'v4.6 – v4.8',
                'title' => '3-pane WYSIWYG .layout.yaml designer',
                'desc' => 'Drag components from the palette, tune CSS Grid tracks and slots, preview Desktop/Tablet/Mobile viewports, and save with an atomic YAML diff plus LIFO rollback.',
                'cta' => 'Open Layout Studio',
                'code_title' => 'Terminal · Layout Studio',
                'mockup_label' => '/_usim/design · Orders/OrderSummary',
                'highlights' => [
                    '14-widget palette, drag-and-drop Outline, and contextual Inspector with light/dark theme.',
                    'Opt-in PHP sync via nikic/php-parser (properties, onXxx() stubs, and UIRequest rules).',
                    'One-click "✨ Extend in App" to inherit vendor screens on demand.',
                ],
            ],
            'overlay' => [
                'tab_label' => 'In-App Overlay',
                'badge' => 'v4.7+',
                'title' => 'Edit the real Screen while browsing your app',
                'desc' => 'Press ⚡ Design or Alt+Shift+D in local mode to dock the designer over the active screen, jump straight to VS Code/Cursor, or edit translations inline with F2.',
                'cta' => 'Open with ?usim_design=1',
                'code_title' => '.env · Overlay Shortcuts',
                'mockup_label' => 'Live app · Alt+Shift+D',
                'highlights' => [
                    'Isolated preview IDs (900M+) and capture-phase guards prevent live action side effects.',
                    'Auto-detects remote IDE CLI (devcontainer / SSH / WSL) for accurate code jumps.',
                    'Inline lang/{es,en} editing (F2) with shared-key warnings and atomic rollback.',
                ],
            ],
            'map' => [
                'tab_label' => 'Architecture Map',
                'badge' => 'v4.7 – v4.8.5',
                'title' => 'Interactive architecture map with 4 perspectives',
                'desc' => 'Inspect Screens, UIRequests, DTOs, Services, Repositories, and Data Stores across Layered (5 tiers), User Flow, Vertical Slice, or Free with 24px snap-to-grid and 8 ports.',
                'cta' => 'Open Architecture Map',
                'code_title' => 'usim-map.yaml (persistence)',
                'mockup_label' => '/design · Layered | User Flow | Slice | Free',
                'highlights' => [
                    'Transitive upstream/downstream focus, DTO/DI contract badges, and layer-skip detection.',
                    'Vendor visibility switcher (Hidden / Referenced / All) and UML folder packages.',
                    'Debounced auto-save to usim-map.yaml and direct jump to source code.',
                ],
            ],
            'modeler' => [
                'tab_label' => 'Web Modeler',
                'badge' => 'v4.9',
                'title' => 'Web Installer & Actors / Devices Modeler',
                'desc' => 'Configure your app in the browser on Day-0 or Day-2 with 4 presets, a live UML diagram of actors, IoT/personal devices, use cases, and reproducible CLI export.',
                'cta' => 'Open Web Modeler',
                'code_title' => 'Terminal · Web Modeler',
                'mockup_label' => '/_usim/install?mode=day2 · Access & Features',
                'highlights' => [
                    '4 archetype presets: Simple App, Collaborative Teams, Institutional + Approval, and IoT.',
                    'Interactive permission matrix, live .env preview, and reproducible Artisan command output.',
                    'Linked from /design as "🧩 Access & Features" for post-install evolution.',
                ],
            ],
        ],
    ],

    // CLI Commands
    'commands' => [
        'tag' => 'Artisan CLI · 11 Commands',
        'title' => 'Safe scaffolding, Day-2 evolution & LIFO rollback',
        'lead' => 'Every generator supports --dry-run previews, --discover manifest/permission sync, and --undo rollback without leaving orphaned files behind.',
        'copy' => 'Copy',
        'copied' => 'Copied ✓',
        'filters' => [
            'all' => 'All',
            'setup' => 'Install & Visual',
            'scaffold' => 'Scaffolding',
            'evolution' => 'Day-2 Evolution',
            'sync' => 'Sync & Ops',
        ],
        'items' => [
            'install' => [
                'name' => 'usim:install',
                'badge' => 'v4.9',
                'category' => 'setup',
                'summary' => 'Modular interactive or web-visual installer with presets for units, @username, approval, Devices v2, i18n, roles, and permissions.',
                'snippet' => "php artisan usim:install --web\nphp artisan usim:install --user-mode=collaborative --with-username --membership-policy=invitation\nphp artisan usim:install --user-mode=none --without-devices --without-i18n-management",
            ],
            'design' => [
                'name' => 'usim:design',
                'badge' => 'v4.8',
                'category' => 'setup',
                'summary' => 'Launch the WYSIWYG Layout Studio at /_usim/design, list declarative screens, or scaffold and immediately open a new screen.',
                'snippet' => "php artisan usim:design --list --vendor\nphp artisan usim:design Orders/OrderSummary --new --type=workspace --request --i18n\nphp artisan usim:design --undo",
            ],
            'screen' => [
                'name' => 'usim:screen',
                'badge' => 'Core',
                'category' => 'scaffold',
                'summary' => 'Scaffold a declarative Screen (basic, workspace, modal, kiosk) with layout, slots, live refresh, inline jobs, i18n, and Pest test.',
                'snippet' => "php artisan usim:screen Dashboard/Metrics --layout=workbench \\\n  --slots=top_bar,right_panel --on-focus --topics=crud.order --i18n --test --discover\nphp artisan usim:screen Sales/LiveBoard --poll=10 --jobs --discover",
            ],
            'crud' => [
                'name' => 'usim:crud',
                'badge' => 'Master-Detail',
                'category' => 'scaffold',
                'summary' => 'Generate a full Screen → Service → Repository + DTO stack from an Eloquent model or mock persistence (json/session/memory).',
                'snippet' => "php artisan usim:crud --model=Product --list=grid --poll=15 --jobs --discover\nphp artisan usim:crud Catalog/ItemManager --with-stack=json \\\n  --fields=\"image:image_1_1?,sku:string,name:string,price:float,active:bool\" --discover",
            ],
            'field' => [
                'name' => 'usim:field',
                'badge' => 'v4.5',
                'category' => 'evolution',
                'summary' => 'List, add, or remove fields while keeping .layout.yaml, Screen, DTO, UIRequest, Repo, Model, additive migration, and lang/ in sync.',
                'snippet' => "php artisan usim:field list Catalog/ProductManager\nphp artisan usim:field add Catalog/ProductManager \"barcode:string?,weight:float?\" --after=sku --migration\nphp artisan usim:field remove Catalog/ProductManager legacy_code --dry-run",
            ],
            'extend' => [
                'name' => 'usim:extend',
                'badge' => 'v4.10',
                'category' => 'evolution',
                'summary' => 'Extend entities (1:1 user profile with length/:unique) wired into Register & UsersManager, or inherit any vendor screen.',
                'snippet' => "php artisan usim:extend user --fields=\"cuil:string(13):unique,birth_date:date?\" \\\n  --on-register=\"cuil\" --in-users-manager=\"cuil:readonly\" --with-request --test --discover\nphp artisan usim:extend auth:registered --discover\nphp artisan usim:extend --undo",
            ],
            'jobs' => [
                'name' => 'usim:jobs',
                'badge' => 'v3.9',
                'category' => 'evolution',
                'summary' => 'Instrument inline async Job monitoring (Mode B), adaptive polling, opt-in email alerts, and Laravel 13 AI job templates.',
                'snippet' => "php artisan usim:jobs Editorial/BlogManager --job=GenerateBlogCoverJob --ai --test\nphp artisan usim:jobs Support/AiChat --subject=ai.chat --discover\nphp artisan usim:jobs --undo",
            ],
            'dto_request' => [
                'name' => 'usim:dto · usim:request',
                'badge' => 'Typed',
                'category' => 'scaffold',
                'summary' => 'Scaffold typed DTOs from models or field specs and validated UIRequests with built-in i18n dictionary generation.',
                'snippet' => "php artisan usim:dto --model=Product\nphp artisan usim:dto Billing/Invoice --fields=\"number:string,total:float,paid:bool\"\nphp artisan usim:request Orders/SaveOrderRequest --i18n",
            ],
            'discover_sync' => [
                'name' => 'usim:discover · usim:sync',
                'badge' => 'Ops',
                'category' => 'sync',
                'summary' => 'Rebuild the cached Screen manifest and synchronize units, roles, permissions, languages, and seed users from config/usim.php.',
                'snippet' => "php artisan usim:discover --manifest-only\nphp artisan config:clear && php artisan usim:sync\nphp artisan usim:sync roles --discover",
            ],
        ],
    ],

    // Practical Examples
    'examples' => [
        'tag' => 'Practical Examples',
        'title' => 'Clean, declarative code built for production',
        'lead' => 'See how PHP Screens, .layout.yaml files, extension contracts, background jobs, and hexagonal persistence fit together.',
        'tabs' => [
            'declarative' => [
                'tab_label' => 'Screen + YAML',
                'badge' => 'Declarative UI',
                'title' => 'Keep visual geometry in .layout.yaml and reactive logic in PHP',
                'desc' => 'Protected properties mount automatically to matching YAML slots, while buttons dispatch typed UIRequest handlers and return minimal UI diffs.',
                'file_left' => 'app/UI/Screens/Orders/OrderSummary.php',
                'file_right' => 'app/UI/Screens/Orders/order-summary.layout.yaml',
                'tips' => [
                    'No manual Laravel routes: USIM maps URL ↔ Screen by namespace convention.',
                    'Two-level i18n: explicit t:/ .key lookups or zero-boilerplate i18n: auto hydration.',
                    'Fully editable visually in real time via php artisan usim:design.',
                ],
            ],
            'crud_field' => [
                'tab_label' => 'CRUD + usim:field',
                'badge' => 'Master-Detail',
                'title' => 'Scaffold Master-Detail modules and evolve fields across every layer',
                'desc' => 'usim:crud generates the Screen → Service → Repository + DTO stack with live refresh and dirty-form editing protection. usim:field evolves every layer together.',
                'file_left' => 'Terminal (scaffold & Day-2)',
                'file_right' => 'app/Models/Project.php (auto-detected relations)',
                'tips' => [
                    'Supports --list=panel (ItemList), --list=grid (CardGrid), or --list=table presentations.',
                    'Automatically inspects BackedEnum, BelongsTo (Select), and BelongsToMany (ItemList).',
                    'Use --dry-run to preview diffs before touching disk, or --undo to roll back.',
                ],
            ],
            'user_extend' => [
                'tab_label' => 'Extend v4.10 + OTP',
                'badge' => 'v4.10.0',
                'title' => 'Extend the user lifecycle and test inline OTP in a single line',
                'desc' => 'usim:extend user creates a decoupled 1:1 profile table, wires constrained fields (string(13):unique) into Register and UsersManager via UserDetailExtensionInterface, and streamlines OTP tests.',
                'file_left' => 'Terminal (atomic wiring)',
                'file_right' => 'tests/Feature/Auth/RegisterProfileTest.php',
                'tips' => [
                    'Omits ->default("") on non-nullable unique strings and emits max:N + unique rules automatically.',
                    'UsimServiceProvider auto-binds App\\Services\\Account\\UserProfileUsersManagerExtension.',
                    'verifyEmail() wraps Mail::fake() + EmailVerificationCodeMail in a single helper call.',
                ],
            ],
            'jobs_realtime' => [
                'tab_label' => 'Jobs + Live Refresh',
                'badge' => 'Async & Realtime',
                'title' => 'Inline async Job monitoring and cross-tab or multi-user sync',
                'desc' => 'Configure refresh: in .layout.yaml to revalidate on focus or domain topics. With usim:jobs, long-running or AI jobs stream inline status without blocking the UI.',
                'file_left' => 'app/Jobs/GenerateBlogCoverJob.php',
                'file_right' => 'app/UI/Screens/Editorial/blog-manager.layout.yaml',
                'tips' => [
                    'Scale from BroadcastChannel (same browser) to Laravel Reverb + Echo (multi-user).',
                    'The usim_jobs table honors your hexagonal driver (eloquent, file, or memory).',
                    'Opt-in queued emails preserve the active user locale on background workers.',
                ],
            ],
            'hexagonal_iot' => [
                'tab_label' => 'Zero-SQL & Devices v2',
                'badge' => 'Hexagonal · IoT',
                'title' => 'Run Zero-SQL or secure IoT endpoints with API keys and scoped delegation',
                'desc' => 'Swap persistence drivers in .env to run on files or memory, and protect headless sensor or personal device endpoints with the usim.device middleware.',
                'file_left' => '.env (hybrid or Zero-SQL drivers)',
                'file_right' => 'routes/api.php (Devices v2)',
                'tips' => [
                    'Personal devices can never invoke forbidden scopes (admin.*, auth.change_email, etc.).',
                    'Headless IoT sensors authenticate via X-API-Key, X-USIM-API-Key, or Authorization: Bearer.',
                    'Users pair personal devices directly from Profile → PersonalDevicesDialog.',
                ],
            ],
        ],
    ],

    // Getting Started
    'getting_started' => [
        'tag' => 'Getting Started',
        'title' => 'From fresh Laravel to a running USIM app in 4 steps',
        'lead' => 'Pick the interactive wizard, the visual browser installer, or reproducible CLI flags for CI/CD.',
        'steps' => [
            's1' => [
                'num' => '01',
                'title' => 'Create your USIM project',
                'desc' => 'Requires PHP 8.5.x (8.6.x not supported yet) and Laravel 13+. The official project creator installs Laravel 13, USIM, and core libraries out of the box.',
                'cmd' => 'composer create-project idei/usim-project Project',
            ],
            's2' => [
                'num' => '02',
                'title' => 'Run the installer',
                'desc' => 'Launch the local web modeler at /_usim/install or install via CLI with presets for units, roles, and devices.',
                'cmd' => 'cd Project && php artisan usim:install --web',
            ],
            's3' => [
                'num' => '03',
                'title' => 'Start with RoadRunner',
                'desc' => 'Use ./usim.sh (Linux/macOS/WSL) or .\\usim.ps1 (Windows) for concurrent execution. Explore /, /design, and Alt+Shift+D.',
                'cmd' => './usim.sh',
            ],
            's4' => [
                'num' => '04',
                'title' => 'Scaffold, design & test',
                'desc' => 'Generate your first Master-Detail module, refine it in Layout Studio, and run headless Pest tests.',
                'cmd' => 'php artisan usim:crud --model=Product --discover && php artisan test',
            ],
        ],
        'profiles' => [
            'title' => '5 ready-to-use application profiles',
            'subtitle' => 'Spatie keeps permission.teams = true with the implicit main unit, letting you scale to multi-unit without migrating schemas.',
            'headers' => [
                'profile' => 'Profile',
                'units' => 'Units',
                'modules' => 'Optional modules',
                'roles' => 'Typical roles',
            ],
            'rows' => [
                [
                    'profile' => 'Simple App / Open SaaS',
                    'units' => 'Implicit (main)',
                    'modules' => 'devices: off · i18n admin: off · invites: off',
                    'roles' => 'root, admin, user',
                ],
                [
                    'profile' => 'Multi-role with invitations',
                    'units' => 'Implicit (main)',
                    'modules' => 'invitations: on · devices: off',
                    'roles' => 'root, editor, moderator, user',
                ],
                [
                    'profile' => 'Institutional with lobby',
                    'units' => 'Fixed via config + lobby',
                    'modules' => 'allow_admin_management: off · approval: on',
                    'roles' => 'root, admin, member, registered',
                ],
                [
                    'profile' => 'Collaborative RBAC (MyUnitsManager)',
                    'units' => 'Self-managed + direct join',
                    'modules' => '@username: on · custom unit roles',
                    'roles' => 'root, admin, member + custom',
                ],
                [
                    'profile' => 'IoT / Kiosk / Multi-lang / Zero-SQL',
                    'units' => 'Any of the above',
                    'modules' => 'devices v2 · i18n admin · file/memory driver',
                    'roles' => '+ translator, smart_tv, sensor',
                ],
            ],
        ],
    ],

    // Institutes & academic support
    'institutes' => [
        'tag' => 'Academic Support',
        'title' => 'Developed with the support of',
        'lead' => 'USIM is a project born from academic and research environments at the Faculty of Exact, Physical and Natural Sciences (UNSJ).',
        'items' => [
            'idei' => [
                'badge' => 'IDEI · UNSJ',
                'name' => 'Institute of Informatics',
                'desc' => 'Faculty of Exact, Physical and Natural Sciences. Institution of excellence in technological research and development.',
            ],
            'gamification' => [
                'badge' => 'Research',
                'name' => 'Gamification Engineering Laboratory',
                'desc' => 'Applied research in gamification and user experiences oriented to motivation, learning, and health.',
            ],
            'license' => [
                'badge' => 'AGPLv3 · Dual License',
                'name' => 'GNU AGPLv3 + Commercial License',
                'desc' => 'Free software under GNU AGPLv3 owned by IDEI (FCEFyN - UNSJ). A commercial/institutional license is available for proprietary or closed SaaS use.',
            ],
        ],
    ],

    // Footer
    'footer' => [
        'copy' => 'UI Services Implementation Model · Instituto de Informática (IDEI), FCEFyN - UNSJ · GNU AGPLv3 + Commercial License.',
        'version_badge' => 'v5.5.1',
        'links' => [
            'open_app' => 'Open app',
            'arch_map' => 'Architecture Map',
            'docs' => 'Docs',
            'terms' => 'Terms',
            'github' => 'GitHub',
        ],
    ],
];
