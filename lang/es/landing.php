<?php

return [
    // Claves heredadas (compatibilidad hacia atrás)
    'badge' => 'USIM v5.2 · Server-Driven UI para Laravel 13+',
    'lead' => 'Construye aplicaciones web, móviles e IoT completas desde PHP con Screens declarativas, archivos .layout.yaml y actualizaciones incrementales. Incluye suite Vendor-First de Auth/Admin/Unidades, 10 puertos hexagonales, diseñador visual WYSIWYG y mapa arquitectónico interactivo.',
    'actions' => [
        'open_app' => 'Abrir aplicación',
        'documentation' => 'Documentación',
    ],
    'highlights' => [
        'screen_backend_title' => 'UI backend-driven por Screens',
        'screen_backend_text' => 'Define páginas completas en PHP + .layout.yaml con IDs de componentes deterministas.',
        'incremental_title' => 'Actualizaciones incrementales',
        'incremental_text' => 'Envía solo diffs de UI tras cada evento para interacciones rápidas y predecibles.',
        'auth_i18n_title' => 'Suite Vendor-First e i18n',
        'auth_i18n_text' => 'Auth con OTP inline, roles por unidad, dispositivos v2 y cambio de idioma integrados.',
    ],
    'quickstart' => [
        'title' => 'Inicio rápido',
        'steps' => [
            'first' => 'Define tu Screen en app/UI/Screens junto a su .layout.yaml.',
            'second' => 'Dispara acciones tipadas con handlers on<ActionName>(UIRequest).',
            'third' => 'Mantén la fuente de verdad en el estado del servidor.',
        ],
    ],

    // Navegación interna
    'nav' => [
        'whats_new' => 'Novedades',
        'architecture' => 'Arquitectura',
        'design_tools' => 'Diseño',
        'commands' => 'Comandos',
        'examples' => 'Ejemplos',
        'getting_started' => 'Getting Started',
        'institutes' => 'Institutos',
        'github' => 'GitHub',
        'open_app' => 'Abrir app',
        'arch_map' => 'Mapa /design',
    ],

    // Hero
    'hero' => [
        'title' => 'Interfaces modernas, 100% desde PHP.',
        'subtitle_accent' => 'Server-Driven UI para Laravel 13+.',
        'cta_start' => 'Comenzar ahora',
        'cta_architecture' => 'Ver arquitectura',
        'cta_commands' => 'Explorar comandos',
        'cta_github' => 'Ver en GitHub',
        'stats' => [
            'version_value' => 'v5.4.1',
            'version_label' => 'PHP 8.5.x · Laravel 13+',
            'ports_value' => '10 Puertos',
            'ports_label' => 'eloquent · file · memory',
            'cli_value' => '11 Comandos',
            'cli_label' => 'Con --dry-run y --undo LIFO',
            'js_value' => 'Zero JS',
            'js_label' => 'Screens PHP + .layout.yaml',
        ],
        'tabs' => [
            'screen' => 'OrderOverview.php',
            'layout' => 'order-overview.layout.yaml',
            'terminal' => 'Terminal',
        ],
    ],

    // Novedades v4.5 – v5.2
    'whats_new' => [
        'tag' => 'Últimas novedades · v4.5 – v5.2',
        'title' => 'Todo lo que necesita un sistema moderno, listo para producir',
        'lead' => 'Desde diseño visual WYSIWYG en vivo, protocolo client-agnostic con ClientContext y modelado UML de actores/dispositivos hasta evolución de campos Día 2 e integración IoT segura.',
        'items' => [
            'studio' => [
                'version' => 'v4.6 – v5.2',
                'title' => 'Layout Studio & In-App Overlay',
                'desc' => 'Edita archivos .layout.yaml visualmente con drag-and-drop, previsualización Portrait/Landscape, salto directo al código en VS Code/Cursor, edición inline de lang/ y botón "Extend in App" para pantallas vendor.',
                'meta' => 'usim:design · ⚡ Design (Alt+Shift+D)',
            ],
            'map' => [
                'version' => 'v4.7 – v4.8.5',
                'title' => 'USIM Architecture Map (/design)',
                'desc' => 'Cuatro perspectivas (Layered, User Flow, Vertical Slice y Free con snap-to-grid de 24px y 8 puertos). Muestra badges DTO/DI, detecta layer skips y persiste en usim-map.yaml.',
                'meta' => 'GET /design · local-only',
            ],
            'installer' => [
                'version' => 'v4.9',
                'title' => 'Instalador Modular & Web Modeler',
                'desc' => 'Configura tu app en /_usim/install con 4 presets y diagrama vivo de Actores, Dispositivos y Casos de Uso. Incluye modo single-unit implícito (main) y bloqueo 404 con isFeatureEnabled().',
                'meta' => 'usim:install --web · /_usim/install',
            ],
            'evolution' => [
                'version' => 'v4.5 & v4.10',
                'title' => 'Evolución Día 2 & usim:extend unificado',
                'desc' => 'Agrega o quita campos sincronizando YAML, Screen, DTO, UIRequest, Repo, Model, Migración e i18n. Extiende usuarios con string(13):unique, --on-register, --in-users-manager y rollback atómico.',
                'meta' => 'usim:field · usim:extend user',
            ],
            'devices' => [
                'version' => 'v4.9',
                'title' => 'Devices v2: IoT API Keys & Delegación',
                'desc' => 'Claves API hasheadas con rotación y middleware usim.device para IoT headless. Dispositivos personales (VR, accesibilidad) con delegación acotada y bloqueo de permisos sensibles incluso para root.',
                'meta' => 'PersonalDevicesDialog · usim.device',
            ],
            'hexagonal' => [
                'version' => 'v3.8 – v4.1',
                'title' => '10 Puertos, Live Refresh & Jobs IA',
                'desc' => 'Persistencia intercambiable (eloquent, file, memory o propia), refresco progresivo en 5 niveles (hasDataChanged, on_focus, Timer, BroadcastChannel, Reverb/Echo), usim:jobs inline y @username.',
                'meta' => 'Zero-SQL · Reverb · Laravel 13 AI',
            ],
        ],
    ],

    // Arquitectura
    'architecture' => [
        'tag' => 'Arquitectura',
        'title' => 'Pipeline de 5 capas, desacoplado y agnóstico al cliente',
        'lead' => 'El servidor mantiene el estado, la autorización y las reglas de negocio como única fuente de verdad. Cualquier cliente renderiza el contrato JSON y aplica únicamente el delta de cambios.',
        'diagram' => [
            'clients_title' => 'Clientes Agnósticos',
            'web_client' => 'Web SPA Renderer',
            'web_sub' => 'HTML · CSS · JS modular',
            'headless_client' => 'Headless / Mobile / IoT',
            'headless_sub' => 'USIM_HEADLESS_MODE · usim.device',
            'ai_client' => 'Agentes IA / MCP',
            'ai_sub' => 'Screen::getAgentContext()',
            'protocol_badge' => 'Contrato SDUI JSON + Diffs Incrementales',
            'protocol_sub' => 'GET /api/ui/{screen}  ·  POST /api/ui-event  ·  X-USIM-Client-Context  ·  X-USIM-Storage  ·  Reverb / Echo',
            'core_label' => 'Backend Laravel · Pipeline USIM de 5 Capas',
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
            'tooling_title' => 'Tooling Visual Local-Only (APP_ENV=local)',
            'tooling_items' => 'Layout Studio (/_usim/design)  ·  In-App Overlay (Alt+Shift+D)  ·  Architecture Map (/design)  ·  Web Installer (/_usim/install)',
        ],
        'pillars' => [
            'vendor_first' => [
                'badge' => 'Zero-Copy',
                'title' => 'Suite Vendor-First extensible',
                'desc' => 'Auth (Login, Register, Profile, OTP, ChangeEmail/PasswordDialog), Registered, Admin/*, Units/*, Device/* y layouts viven en vendor/idei/usim. Extiéndelos solo cuando los necesites mediante herencia con usim:extend.',
            ],
            'hexagonal' => [
                'badge' => 'SOLID · DIP',
                'title' => '10 Puertos Hexagonales',
                'desc' => 'users, roles, permissions, units, unit_invitations, invitations, languages, translations, devices y jobs se desacoplan tras contratos PHP puros. Combina SQL, archivos versionados o memoria en una misma app.',
            ],
            'live_refresh' => [
                'badge' => '5 Niveles',
                'title' => 'Refresco en vivo y Tiempo Real',
                'desc' => 'Escala progresivamente: hasDataChanged(), refresh: en YAML con on_focus, Timer adaptativo con backoff, BroadcastChannel entre pestañas y Reverb/Echo vendor-first (Signal-then-Sync).',
            ],
            'runtime' => [
                'badge' => 'Producción',
                'title' => 'Client-Agnostic, Octane y Testing rápido',
                'desc' => 'Protocolo con ClientContext semántico (width/height/orientation), storage local_* persistente, tema system, modo API-only (USIM_HEADLESS_MODE=true) y ejecución segura en RoadRunner/Octane. Testea flujos completos con ScreenTestHarness, uiScenario() y verifyEmail() en Pest.',
            ],
        ],
    ],

    // Herramientas visuales de diseño
    'design_tools' => [
        'tag' => 'Herramientas de Diseño de Screens',
        'title' => 'Diseña, inspecciona y evoluciona tus pantallas visualmente',
        'lead' => 'Cuatro herramientas integradas para trabajar sobre archivos .layout.yaml, pantallas en vivo, arquitectura y permisos sin salir del proyecto.',
        'local_note' => 'Los accesos directos a /design, /_usim/design y /_usim/install solo se muestran en modo local (localhost) y se ocultan automáticamente en producción y staging.',
        'tabs' => [
            'studio' => [
                'tab_label' => 'Layout Studio',
                'badge' => 'v4.6 – v4.8',
                'title' => 'Editor WYSIWYG de .layout.yaml en 3 paneles',
                'desc' => 'Arrastra componentes desde la paleta, ajusta tracks CSS Grid y slots, previsualiza en Desktop/Tablet/Mobile y guarda con diff YAML atómico más rollback LIFO.',
                'cta' => 'Abrir Layout Studio',
                'code_title' => 'Terminal · Layout Studio',
                'mockup_label' => '/_usim/design · Orders/OrderSummary',
                'highlights' => [
                    'Paleta de 14 widgets, Outline drag-and-drop e Inspector contextual con tema claro/oscuro.',
                    'Sincronización PHP opcional con nikic/php-parser (propiedades, stubs onXxx() y UIRequest).',
                    'Botón "✨ Extend in App" para heredar pantallas vendor bajo demanda.',
                ],
            ],
            'overlay' => [
                'tab_label' => 'In-App Overlay',
                'badge' => 'v4.7+',
                'title' => 'Edita la Screen real mientras navegas tu app',
                'desc' => 'Pulsa ⚡ Design o Alt+Shift+D en entorno local para acoplar el diseñador sobre la pantalla activa, saltar directo al código en VS Code/Cursor o editar traducciones con F2.',
                'cta' => 'Abrir con ?usim_design=1',
                'code_title' => '.env · Atajos del Overlay',
                'mockup_label' => 'App en vivo · Alt+Shift+D',
                'highlights' => [
                    'IDs aislados (900M+) e interceptación en fase de captura para no disparar eventos reales.',
                    'Detección automática de CLI remoto (devcontainer / SSH / WSL) para saltos al editor.',
                    'Edición inline de lang/{es,en} (F2) con aviso de claves compartidas y rollback.',
                ],
            ],
            'map' => [
                'tab_label' => 'Architecture Map',
                'badge' => 'v4.7 – v4.8.5',
                'title' => 'Mapa arquitectónico interactivo con 4 perspectivas',
                'desc' => 'Visualiza Screens, UIRequests, DTOs, Services, Repositories y Data Stores en Layered (5 capas), User Flow, Vertical Slice o Free con snap-to-grid de 24px y 8 puertos.',
                'cta' => 'Abrir Architecture Map',
                'code_title' => 'usim-map.yaml (persistencia)',
                'mockup_label' => '/design · Layered | User Flow | Slice | Free',
                'highlights' => [
                    'Foco transitivo upstream/downstream, badges DTO/DI y detección de layer skips.',
                    'Control de visibilidad vendor (Hidden / Referenced / All) y paquetes UML por carpeta.',
                    'Auto-guardado con debounce en usim-map.yaml y salto directo a cada clase.',
                ],
            ],
            'modeler' => [
                'tab_label' => 'Web Modeler',
                'badge' => 'v4.9',
                'title' => 'Instalador Web & Modelador de Actores / Dispositivos',
                'desc' => 'Configura tu app desde el navegador en Día 0 o Día 2 con 4 arquetipos, diagrama UML vivo de actores, dispositivos IoT/personales, casos de uso y exportación CLI reproducible.',
                'cta' => 'Abrir Web Modeler',
                'code_title' => 'Terminal · Web Modeler',
                'mockup_label' => '/_usim/install?mode=day2 · Access & Features',
                'highlights' => [
                    '4 presets: Simple App, Collaborative Teams, Institutional + Approval e IoT Devices.',
                    'Matriz de permisos interactiva, vista previa de .env y comando Artisan reproducible.',
                    'Enlazado desde /design como "🧩 Access & Features" para evolución posterior.',
                ],
            ],
        ],
    ],

    // Comandos CLI
    'commands' => [
        'tag' => 'CLI Artisan · 11 Comandos',
        'title' => 'Scaffolding seguro, evolución Día 2 y rollback LIFO',
        'lead' => 'Cada generador soporta --dry-run para previsualizar, --discover para actualizar rutas/permisos y --undo para revertir cambios sin dejar archivos huérfanos.',
        'copy' => 'Copiar',
        'copied' => 'Copiado ✓',
        'filters' => [
            'all' => 'Todos',
            'setup' => 'Instalación & Visual',
            'scaffold' => 'Scaffolding',
            'evolution' => 'Evolución Día 2',
            'sync' => 'Sync & Ops',
        ],
        'items' => [
            'install' => [
                'name' => 'usim:install',
                'badge' => 'v4.9',
                'category' => 'setup',
                'summary' => 'Instalador modular interactivo o web visual con presets de unidades, @username, aprobación, devices v2, i18n, roles y permisos.',
                'snippet' => "php artisan usim:install --web\nphp artisan usim:install --user-mode=collaborative --with-username --membership-policy=invitation\nphp artisan usim:install --user-mode=none --without-devices --without-i18n-management",
            ],
            'design' => [
                'name' => 'usim:design',
                'badge' => 'v4.8',
                'category' => 'setup',
                'summary' => 'Lanza el Layout Studio WYSIWYG en /_usim/design, lista pantallas declarativas o crea una nueva y la abre inmediatamente.',
                'snippet' => "php artisan usim:design --list --vendor\nphp artisan usim:design Orders/OrderSummary --new --type=workspace --request --i18n\nphp artisan usim:design --undo",
            ],
            'screen' => [
                'name' => 'usim:screen',
                'badge' => 'Core',
                'category' => 'scaffold',
                'summary' => 'Genera una Screen declarativa (basic, workspace, modal, kiosk) con layout, slots, refresco en vivo, jobs inline, i18n y test Pest.',
                'snippet' => "php artisan usim:screen Dashboard/Metrics --layout=workbench \\\n  --slots=top_bar,right_panel --on-focus --topics=crud.order --i18n --test --discover\nphp artisan usim:screen Sales/LiveBoard --poll=10 --jobs --discover",
            ],
            'crud' => [
                'name' => 'usim:crud',
                'badge' => 'Master-Detail',
                'category' => 'scaffold',
                'summary' => 'Crea el stack completo Screen → Service → Repository + DTO desde un modelo Eloquent o en modo mock (json/session/memory).',
                'snippet' => "php artisan usim:crud --model=Product --list=grid --poll=15 --jobs --discover\nphp artisan usim:crud Catalog/ItemManager --with-stack=json \\\n  --fields=\"image:image_1_1?,sku:string,name:string,price:float,active:bool\" --discover",
            ],
            'field' => [
                'name' => 'usim:field',
                'badge' => 'v4.5',
                'category' => 'evolution',
                'summary' => 'Lista, agrega o elimina campos sincronizando .layout.yaml, Screen, DTO, UIRequest, Repo, Model, migración aditiva y lang/.',
                'snippet' => "php artisan usim:field list Catalog/ProductManager\nphp artisan usim:field add Catalog/ProductManager \"barcode:string?,weight:float?\" --after=sku --migration\nphp artisan usim:field remove Catalog/ProductManager legacy_code --dry-run",
            ],
            'extend' => [
                'name' => 'usim:extend',
                'badge' => 'v4.10',
                'category' => 'evolution',
                'summary' => 'Extiende entidades (usuario 1:1 con longitud/:unique) y cablea Auth/Register y Admin/UsersManager, o hereda cualquier screen vendor.',
                'snippet' => "php artisan usim:extend user --fields=\"cuil:string(13):unique,birth_date:date?\" \\\n  --on-register=\"cuil\" --in-users-manager=\"cuil:readonly\" --with-request --test --discover\nphp artisan usim:extend auth:registered --discover\nphp artisan usim:extend --undo",
            ],
            'jobs' => [
                'name' => 'usim:jobs',
                'badge' => 'v3.9',
                'category' => 'evolution',
                'summary' => 'Instrumenta seguimiento de Jobs asíncronos inline (Modo B), polling adaptativo, email opt-in y plantilla para Laravel 13 AI.',
                'snippet' => "php artisan usim:jobs Editorial/BlogManager --job=GenerateBlogCoverJob --ai --test\nphp artisan usim:jobs Support/AiChat --subject=ai.chat --discover\nphp artisan usim:jobs --undo",
            ],
            'dto_request' => [
                'name' => 'usim:dto · usim:request',
                'badge' => 'Typed',
                'category' => 'scaffold',
                'summary' => 'Genera DTOs tipados desde modelos o especificaciones de campos y UIRequests con reglas de validación e i18n integrado.',
                'snippet' => "php artisan usim:dto --model=Product\nphp artisan usim:dto Billing/Invoice --fields=\"number:string,total:float,paid:bool\"\nphp artisan usim:request Orders/SaveOrderRequest --i18n",
            ],
            'discover_sync' => [
                'name' => 'usim:discover · usim:sync',
                'badge' => 'Ops',
                'category' => 'sync',
                'summary' => 'Regenera el manifiesto cacheado de Screens y sincroniza unidades, roles, permisos, idiomas y usuarios semilla desde config/usim.php.',
                'snippet' => "php artisan usim:discover --manifest-only\nphp artisan config:clear && php artisan usim:sync\nphp artisan usim:sync roles --discover",
            ],
        ],
    ],

    // Ejemplos prácticos
    'examples' => [
        'tag' => 'Ejemplos prácticos',
        'title' => 'Código limpio y declarativo en producción',
        'lead' => 'Explora cómo se combinan Screens PHP, archivos .layout.yaml, contratos de extensión, trabajos en segundo plano y persistencia hexagonal.',
        'tabs' => [
            'declarative' => [
                'tab_label' => 'Screen + YAML',
                'badge' => 'Declarative UI',
                'title' => 'Separa geometría visual en .layout.yaml y lógica reactiva en PHP',
                'desc' => 'Las propiedades protegidas se vinculan automáticamente a los slots del YAML, mientras los botones despachan handlers tipados con UIRequest y emiten solo diffs al cliente.',
                'file_left' => 'app/UI/Screens/Orders/OrderSummary.php',
                'file_right' => 'app/UI/Screens/Orders/order-summary.layout.yaml',
                'tips' => [
                    'Sin rutas Laravel manuales: USIM resuelve URL ↔ Screen por convención.',
                    'i18n en dos niveles: claves explícitas t:/ .clave o hidratación automática con i18n: auto.',
                    'Compatible con edición visual en tiempo real mediante php artisan usim:design.',
                ],
            ],
            'crud_field' => [
                'tab_label' => 'CRUD + usim:field',
                'badge' => 'Master-Detail',
                'title' => 'Genera módulos Master-Detail y evoluciona sus campos sin olvidar ningún archivo',
                'desc' => 'usim:crud construye la arquitectura Screen → Service → Repository + DTO con refresco en vivo y protección de formularios en edición. Después, usim:field mantiene todas las capas sincronizadas.',
                'file_left' => 'Terminal (scaffold & Día 2)',
                'file_right' => 'app/Models/Project.php (relaciones detectadas)',
                'tips' => [
                    'Soporta presentaciones --list=panel (ItemList), --list=grid (CardGrid) o --list=table.',
                    'Inspecciona automáticamente BackedEnum, BelongsTo (Select) y BelongsToMany (ItemList).',
                    'Usa --dry-run para revisar cada diff antes de escribir en disco o --undo para revertir.',
                ],
            ],
            'user_extend' => [
                'tab_label' => 'Extend v4.10 + OTP',
                'badge' => 'v4.10.0',
                'title' => 'Extiende el ciclo de vida de usuario y testea OTP inline en una línea',
                'desc' => 'Con usim:extend user agregas una tabla 1:1 desacoplada, propagas campos con restricciones (string(13):unique) a Register y UsersManager vía UserDetailExtensionInterface y verificas emails inline en Pest.',
                'file_left' => 'Terminal (cableado atómico)',
                'file_right' => 'tests/Feature/Auth/RegisterProfileTest.php',
                'tips' => [
                    'Omite ->default("") en columnas string únicas no nulas y genera max:N + unique automáticamente.',
                    'UsimServiceProvider auto-registra App\\Services\\Account\\UserProfileUsersManagerExtension.',
                    'verifyEmail() combina Mail::fake() y EmailVerificationCodeMail en una sola llamada.',
                ],
            ],
            'jobs_realtime' => [
                'tab_label' => 'Jobs + Live Refresh',
                'badge' => 'Async & Realtime',
                'title' => 'Monitoreo inline de Jobs y sincronización entre pestañas o usuarios',
                'desc' => 'Configura refresh: en .layout.yaml para revalidar al recuperar el foco o recibir tópicos de dominio. Con usim:jobs tus tareas largas o de IA reportan progreso inline sin bloquear la interfaz.',
                'file_left' => 'app/Jobs/GenerateBlogCoverJob.php',
                'file_right' => 'app/UI/Screens/Editorial/blog-manager.layout.yaml',
                'tips' => [
                    'Escala de BroadcastChannel (mismo navegador) a Laravel Reverb + Echo (multi-usuario).',
                    'La tabla usim_jobs respeta el puerto hexagonal (eloquent, file o memory).',
                    'Notificaciones por email opt-in en segundo plano respetando el locale activo del usuario.',
                ],
            ],
            'hexagonal_iot' => [
                'tab_label' => 'Zero-SQL & Devices v2',
                'badge' => 'Hexagonal · IoT',
                'title' => 'Ejecuta sin SQL o protege endpoints IoT con API keys y delegación acotada',
                'desc' => 'Cambia los drivers de persistencia desde .env para correr en archivos o memoria, y protege rutas headless de sensores o dispositivos personales con el middleware usim.device.',
                'file_left' => '.env (drivers híbridos o Zero-SQL)',
                'file_right' => 'routes/api.php (Devices v2)',
                'tips' => [
                    'Los dispositivos personales nunca pueden usar scopes prohibidos (admin.*, auth.change_email, etc.).',
                    'Los sensores IoT autentican con X-API-Key, X-USIM-API-Key o Authorization: Bearer.',
                    'El usuario puede vincular sus propios dispositivos desde Profile → PersonalDevicesDialog.',
                ],
            ],
        ],
    ],

    // Getting Started
    'getting_started' => [
        'tag' => 'Getting Started',
        'title' => 'De Laravel limpio a una app USIM en 4 pasos',
        'lead' => 'Usa el asistente interactivo, el instalador visual en el navegador o flags reproducibles para CI/CD.',
        'steps' => [
            's1' => [
                'num' => '01',
                'title' => 'Crea tu proyecto USIM',
                'desc' => 'Requiere PHP 8.5.x (por el momento no 8.6.x) y Laravel 13+. El creador oficial instala Laravel 13, USIM y las librerías necesarias listas para usar.',
                'cmd' => 'composer create-project idei/usim-project Project',
            ],
            's2' => [
                'num' => '02',
                'title' => 'Ejecuta el instalador',
                'desc' => 'Lanza el modelador web local en /_usim/install o instala por CLI eligiendo tu perfil de unidades, roles y dispositivos.',
                'cmd' => 'cd Project && php artisan usim:install --web',
            ],
            's3' => [
                'num' => '03',
                'title' => 'Levanta con RoadRunner',
                'desc' => 'Usa ./usim.sh (Linux/macOS/WSL) o .\\usim.ps1 (Windows) para ejecución concurrente. Explora /, /design y Alt+Shift+D.',
                'cmd' => './usim.sh',
            ],
            's4' => [
                'num' => '04',
                'title' => 'Genera, diseña y testea',
                'desc' => 'Crea tu primer módulo Master-Detail, ajústalo visualmente en Layout Studio y ejecuta la suite headless en Pest.',
                'cmd' => 'php artisan usim:crud --model=Product --discover && php artisan test',
            ],
        ],
        'profiles' => [
            'title' => '5 perfiles de aplicación listos para configurar',
            'subtitle' => 'Spatie mantiene permission.teams = true con la unidad implícita main, permitiendo escalar a multi-unidad sin migrar tu esquema.',
            'headers' => [
                'profile' => 'Perfil',
                'units' => 'Unidades',
                'modules' => 'Módulos opcionales',
                'roles' => 'Roles típicos',
            ],
            'rows' => [
                [
                    'profile' => 'App simple / SaaS abierto',
                    'units' => 'Implícita (main)',
                    'modules' => 'devices: off · i18n admin: off · invites: off',
                    'roles' => 'root, admin, user',
                ],
                [
                    'profile' => 'Multi-rol con invitaciones',
                    'units' => 'Implícita (main)',
                    'modules' => 'invitations: on · devices: off',
                    'roles' => 'root, editor, moderator, user',
                ],
                [
                    'profile' => 'Institucional con lobby',
                    'units' => 'Fijas por config + lobby',
                    'modules' => 'allow_admin_management: off · approval: on',
                    'roles' => 'root, admin, member, registered',
                ],
                [
                    'profile' => 'Colaborativa RBAC (MyUnitsManager)',
                    'units' => 'Autogestionadas + directo',
                    'modules' => '@username: on · roles propios por unidad',
                    'roles' => 'root, admin, member + custom',
                ],
                [
                    'profile' => 'IoT / Kiosk / Multi-idioma / Zero-SQL',
                    'units' => 'Cualquiera de los anteriores',
                    'modules' => 'devices v2 · i18n admin · driver file/memory',
                    'roles' => '+ translator, smart_tv, sensor',
                ],
            ],
        ],
    ],

    // Institutos y respaldo académico
    'institutes' => [
        'tag' => 'Respaldo Académico',
        'title' => 'Desarrollado con el apoyo de',
        'lead' => 'USIM es un proyecto surgido del ámbito académico e investigativo de la Facultad de Ciencias Exactas, Físicas y Naturales (UNSJ).',
        'items' => [
            'idei' => [
                'badge' => 'IDEI · UNSJ',
                'name' => 'Instituto de Informática',
                'desc' => 'Facultad de Ciencias Exactas, Físicas y Naturales. Institución de investigación y desarrollo tecnológico de excelencia.',
            ],
            'gamification' => [
                'badge' => 'Investigación',
                'name' => 'Laboratorio de Ingeniería de la Gamificación',
                'desc' => 'Investigación aplicada en gamificación y experiencias de usuario orientadas a motivación, aprendizaje y salud.',
            ],
            'license' => [
                'badge' => 'AGPLv3 · Dual License',
                'name' => 'GNU AGPLv3 + Licencia Comercial',
                'desc' => 'Software libre bajo GNU AGPLv3 titularidad del IDEI (FCEFyN - UNSJ). Para uso propietario o SaaS cerrado se ofrece licencia comercial institucional.',
            ],
        ],
    ],

    // Footer
    'footer' => [
        'copy' => 'UI Services Implementation Model · Instituto de Informática (IDEI), FCEFyN - UNSJ · GNU AGPLv3 + Licencia Comercial.',
        'version_badge' => 'v5.4.1',
        'links' => [
            'open_app' => 'Abrir app',
            'arch_map' => 'Architecture Map',
            'docs' => 'Docs',
            'terms' => 'Términos',
            'github' => 'GitHub',
        ],
    ],
];
