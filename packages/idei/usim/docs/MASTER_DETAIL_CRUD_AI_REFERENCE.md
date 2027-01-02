# Master-Detail CRUD & DTO Scaffolding (`usim:crud` & `usim:dto`) — AI Technical Reference & Guardrails

Technical specification and strict architectural boundaries for LLMs/AI agents generating or modifying Master-Detail screens, DTOs, and custom CRUD widgets in USIM (v3.8.0+).

---

## 1. Architectural Mandate (`Screen ➔ Service ➔ RepositoryInterface` + `DTO`)

1. **Zero Eloquent Coupling in UI & Service Contracts:**
   - A `Screen` talks **only** to a `Service` and a typed immutable `readonly` **DTO**. It NEVER injects a `Repository` or Eloquent `Model` directly.
   - A `Service` injects a domain `RepositoryInterface` (backed by JSON flat files, `session()`, in-memory arrays for tests, REST APIs, or Eloquent) and adapts domain DTOs to USIM contracts.
   - A `RepositoryInterface` operates strictly on domain `DTO` instances (`all()`, `find()`, `create()`, `update()`, `delete()`) and MUST NOT reference `ListItemDTO`, `Style`, or UI concerns.
2. **Octane Concurrency Safety:**
   - Never store mutable request/selection state in `static` properties on `Screen`, `Service`, or `Repository` singletons.
   - `InteractsWithMasterDetail` stores active state exclusively in per-screen instance properties (`protected string $state_detail_mode`, `protected int|string|null $state_selected_id`, `protected array $state_cleared_media`), persisted automatically via `UIStateRepositoryInterface`.
3. **Constructor Discipline on `Screen` Subclasses:**
   - `Screen::__construct()` runs `$this->autoWireComponentProperties()`. Every `Screen` subclass that declares `__construct(...)` for dependency injection **MUST** call `parent::__construct();`.

---

## 2. Exact Service Contracts (Capability Matrix)

Do **NOT** implement `Idei\Usim\Contracts\ItemList\Creatable` or `Idei\Usim\Contracts\ItemList\Updatable` on a Master-Detail service unless inline single-input list creation/renaming inside `left_panel` is explicitly desired. Always use `Idei\Usim\Contracts\MasterDetail\*` for central-panel DTO operations:

| Interface | Namespace | Signature | UI Effect |
|---|---|---|---|
| `Listable` | `Idei\Usim\Contracts\ItemList` | `list(string $search = '', array $context = []): Collection<int, ListItemDTO>` | Populates `lst_items` in `slots.left_panel` (and acts as automatic fallback for `CardGrid`). **(Required)** |
| `CardListable` | `Idei\Usim\Contracts\CardGrid` | `query(CardQuery $query): CardPageResult` | Populates `grd_items` (`CardGrid`) in `main` (`--list=grid`) with rich `CardItemDTO` previews (`image`, `imageStorage`, `badge`, pagination). Implemented automatically by scaffolded services. |
| `TableListable` | `Idei\Usim\Contracts\Table` | `tableColumns(): array` & `queryTable(TableQuery $query): TablePageResult` | Populates `tbl_items` (`Table`) in `main` (`--list=table`) via vendor-first `ServiceTableModel` (automatic fallback to `Listable`-only services). Implemented automatically by scaffolded services. |
| `Detailable` | `Idei\Usim\Contracts\MasterDetail` | `findDetail(int\|string $id): ?object` *(concrete `?EntityDTO` return type required for reflection)* | Hydrates `cnt_detail_form` in `main`. **(Required)** |
| `CreatableDetail` | `Idei\Usim\Contracts\MasterDetail` | `createDetail(object $dto): object` | Enables `btn_new`, `btn_empty_create`, and `onStartCreate()`. |
| `UpdatableDetail` | `Idei\Usim\Contracts\MasterDetail` | `updateDetail(int\|string $id, object $dto): ?object` | Enables direct-edit mode (`editing`), `btn_save`, `btn_cancel`, and `UIRequest`. |
| `DeletableDetail` | `Idei\Usim\Contracts\MasterDetail` | `deleteDetail(int\|string $id): bool` | Enables `btn_delete` in `slots.top_bar` + `ConfirmDialog` (`request_delete` -> `confirm_delete`). |

- If a service implements **only** `Listable` + `Detailable`, `usim:crud` scaffolds a read-only explorer (`screen_readonly.php.stub`) with `readonly`/`disabled` detail widgets and no `UIRequest`.

---

## 3. DTO Reflection & Relation Attributes (`Idei\Usim\Attributes\Crud\*`)

`CrudSchemaInspector` inspects the concrete DTO return type of `Service::findDetail()` (or `@implements Detailable<EntityDTO>`):

- `id` property is excluded from form inputs and tracked automatically via `$this->state_selected_id`.
- `#[BelongsTo(RelatedListableService::class, searchable: true)]` on `int|string|null $foreignId = null`:
  - Generates `protected Select $sel_<snake>;` on `Screen`.
  - Injects `RelatedListableService` into `Screen::__construct()` and populates options via `$this->loadSelectOptionsFromService(...)` inside `initializeDetailRelations()`.
- `#[BelongsToMany(RelatedListableService::class, searchable: true, maxHeight: 240)]` on `array $relatedIds = []`:
  - Generates `protected ItemList $lst_<snake>;` configured in `.layout.yaml` with `service: <RelatedListableService>`, `selection_mode: multiple`, `keep_selected_visible: true`.
  - Hydrated via `$this->lst_<snake>->select($dto->relatedIds)` and collected automatically on `save_detail` into `UIRequest::$map`.
- `#[CrudField(type: ..., rules: '...', span: 1|2, readonly: false, ignore: false, storage: 'uploads/images', aspect: null|'1:1'|'16:9', toolbar: 'standard', variant: 'badge', style: 'info', enum: MyEnum::class, inList: null|true|false)]`:
  - Visibility matrix: `inList: false` keeps the field in the stack and detail form while excluding it from master listings (`panel`/`grid`/`table`); `inList: true` forces inclusion in listings; `ignore: true` excludes from both form and listings; CLI `--list-fields="a,b,c"` sets explicit listing fields and column order.
  - Optional per-property overrides supporting all widgets registered in `CrudWidgetRegistry`:
    - **Inputs (`Input`):** `text`, `email`, `password`, `url`, `tel`, `date`, `datetime`, `time`, `color`, `number` (`int`/`float`).
    - **Multi-line & WYSIWYG:** `textarea` (`txt_*`, `span: 2`), `richtext` (`rte_*`, `RichText`, `span: 2`, `toolbar: 'basic'|'standard'|'full'`, validation `string|max:50000`).
    - **Display-only `NewLabel` (`label`, `badge`, `pill`, `chip`, `tag`):** renders `protected NewLabel $lbl_<snake>` (`variant`, `style`), excluded from `UIRequest` (`isDisplayOnly() === true`), hydrated via `->text(...)`, and **automatically preserved on updates** via `$overrides` in `onSaveDetail()` (`$current?-><prop>`).
    - **Static `BackedEnum` Select (`enum(EnumClass)` or native PHP `BackedEnum` property on DTO):** renders `protected Select $sel_<snake>`, populates options via `$this->loadSelectOptionsFromEnum($this->sel_<snake>, EnumClass::class)` in `initializeDetailRelations()`, validates with `Rule::enum(EnumClass::class)`, and hydrates/maps both `string` and native `BackedEnum` DTO properties.
    - **`image` fields (`#[CrudField(type: 'image', aspect: null|'W:H')]`, `--fields="photo:image?,avatar:image_1_1?,banner:image_16_9?,cover:image(16:9)?"`, or properties named `image`/`photo`/`avatar`/`thumbnail`/`cover`/`picture`):**
      - Default `aspect` is `null` (unconstrained proportions, `object-fit: contain`, no forced cropper). Passing `image_{x}_{y}` or `image(x:y)` (positive integers `1..100`) sets `aspect: '{x}:{y}'` (`object-fit: cover` + `ImageCropEditor`).
      - On mutable screens (`!$field->readonly`): renders **only** `protected Uploader $upl_<snake>` (`storage: uploads/images, remove_action: clear_media, allowed_types: ['image/*'], max_files: 1, multiple: false`), hydrated via `$this->upl_<snake>->clear()->existingFile($dto-><prop>)` (which resolves relative filenames via `ImageSourceResolver`). Clicking `×` on an existing preview dispatches USIM action `clear_media` (`onClearMedia(string $component)`), recording `$this->state_cleared_media[$name] = true` in the server snapshot without adding hidden DOM inputs and deferring physical `UploadService::deleteFile()` until `onSaveDetail()` (`$this->resolveUploadedImage($this->upl_<snake>, $request->all(), $current?-><prop>)`).
      - Optional compact inline mode (`Uploader::minimized(true)` / YAML `minimized: true`, default `false`): renders a `42px`-tall aspect-aware thumbnail trigger button inside the form (keeping `<input type="hidden" name="*_temp_ids">` inside the form container so `Save` collects uploads normally) and opens the full dropzone inside a standalone client-side JS overlay (`z-index: 9000`, below `ImageCropEditor` at `10000`, independent of USIM's server modal state) with automatic `destroy()` cleanup. Ideal for inline avatars in compact grids (e.g. `cols: [1fr, 1fr, auto]`).
      - On read-only screens (or `readonly: true`): renders only `protected Image $img_<snake>` (no `Uploader` or `×` remove action).
- **Extensible `CrudWidgetRegistry` (`Idei\Usim\Console\Commands\Support\Crud\Widgets\*`):**
  - Registered as a singleton in `UsimServiceProvider` and shared by `FieldSpecificationParser`, `CrudSchemaInspector`, and `CrudStubRenderer`.
  - Host apps/packages can add custom widgets via `app(CrudWidgetRegistry::class)->register(new CustomWidget)` implementing `CrudWidgetInterface` (or extending `AbstractCrudWidget`).
- **Strict `--fields` DSL parsing (`FieldSpecificationParser`):**
  - Shared by `usim:dto` and `usim:crud`. Rejects unknown/typo types, invalid or duplicate PHP property names, empty/trailing commas, unbalanced/nested parentheses, extra colons, prefix `?type`, double `??`, `bool?`, and `many(...)?`.
- **Component error clearing parity:**
  - `Input`, `Textarea`, `RichText`, `ItemList` clear errors via `->error(null)`.
  - `Checkbox`, `Select` clear errors via `->errorMessage(null)` (accepting `?string`, normalizing empty strings to `null`).
  - `NewLabel` (`label`) and `Image` have no validation error state.

---

## 4. Canonical Component & Action Contract (`InteractsWithMasterDetail`)

Any screen using `Idei\Usim\Concerns\InteractsWithMasterDetail` (or extending `Idei\Usim\Screens\MasterDetailScreen`) relies on these deterministic component names in its sibling `.layout.yaml`:

- Master collection (declared on `MasterDetailScreen` or directly on the host `Screen`, resolved dynamically by `InteractsWithMasterDetail`):
  - **Panel mode (`--list=panel`, default):** `lst_items` (`ItemList` in `slots.left_panel`, `selection_mode: single`, `on_select: item_selected`) + `cnt_empty_state` (`Container` in `main`, visible when `$state_detail_mode === 'empty'`).
  - **Grid drill-down mode (`--list=grid`):** `grd_items` (`CardGrid` in `main`, `pagination_mode: load_more`, `gap: 16px`, `on_card_click: item_selected`, visible when `$state_detail_mode === 'empty'`) + `btn_back` (`Button` with `icon: chevron-left`, `action: back_to_list`, handled by `onBackToList()`, hidden in grid view and shown in detail/create view). Leaves `left_panel`, `right_panel`, and `bottom_panel` free for nested Master-Detail workflows.
  - **Table drill-down mode (`--list=table`):** `cnt_table_toolbar` (`input_table_search`, `on_change: table_search` -> `onTableSearch()`) + `tbl_items` (`Table` in `main` bound via `service:`, `pagination: 10`, `on_row_click: item_selected`, sort via `onTblItemsColumnClicked()`, paging via `onChangePage()`) + `btn_back` (`chevron-left`). Also leaves `left_panel`, `right_panel`, and `bottom_panel` free.
- Always-required elements:
  - `cnt_detail_form` (`Container` in `main`, `visible: false` initially)
  - `lbl_detail_heading` (`NewLabel` in `slots.top_bar` or header)
- Optional capability-gated buttons:
  - `btn_new` / `btn_empty_create` (`action: start_create`)
  - `btn_save` (`action: save_detail`, handled by `onSaveDetail(SaveXxxRequest $request)` calling `$this->persistDetailDto($request->toDetailDto($this->state_selected_id))`)
  - `btn_cancel` (`action: cancel_detail`)
  - `btn_delete` (`action: request_delete`, `visible: false` initially; triggers `ConfirmDialog` -> `confirm_delete` / `cancel_delete`)
  - `upl_<snake>` (`remove_action: clear_media`, handled by `onClearMedia(string $component = '')` recording deferred removal in `$state_cleared_media` until `onSaveDetail`)
- Live refresh & cross-screen sync (`v3.8.0+`, enabled by default unless `--no-refresh-button`):
  - `btn_refresh` (`action: refresh`, icon `'refresh'`) + `protected Timer $tmr_auto_refresh;` wired from root `refresh:` YAML (`on_focus: true`, `interval: 0` ms unless `--poll=<sec>`, `topics` = `crud.<entity>` + `BelongsTo` topics).
  - `onRefresh()`, `onUnitChanged()`, `crudMutationTopic()`, `relatedCrudTopics()`, `notifyCrudMutation()`, and hooks `afterDetailCreated()`, `afterDetailUpdated()`, `afterDetailDeleted()`.
  - **Dirty-form protection:** automatic refreshes (`source !== 'manual'`) when `$state_detail_mode === 'editing'` MUST NOT overwrite form inputs (they emit a `warning` toast instead).

---

## 5. CLI Commands for AI Agents (Non-Interactive)

Always pass `--no-interaction` in automated/agentic workflows:

```bash
# 1. Scaffold an immutable DTO in standard app/DTOs (config('usim.dtos_path')):
#    - Without --fields/--model: generates a PHPStan L9 showcase DTO with all supported field types
#    - With --model=<Model>: infers DTO from Eloquent schema/$casts/relations (+ optional --fields overrides & --except)
#    - Always enforces canonical `DTO` suffix without duplication (Product / ProductDto / product_dto -> ProductDTO)
php artisan usim:dto Catalog/Product --no-interaction
php artisan usim:dto --model=Product --fields="body:richtext" --except="legacy_code" --no-interaction

# 2. Scaffold a brand-new Clean-Architecture Eloquent stack from scratch
#    (Model + Migration [+ pivot tables] + idempotent Seeder + DTO + Contract + EloquentRepo + Service + UI):
#    Note: a domain is REQUIRED for --with-stack (either --domain=<Domain> or <Domain>/<ScreenName>) and auto-registered in usim-map.yaml.
php artisan usim:crud ProductManager \
  --domain=Catalog \
  --with-stack=eloquent \
  --fields="sku:string(40):unique,name:string,price:float,publishedAt:date?,categoryId:one(Catalog/CategoryService),tagIds:many(Catalog/TagService),active:bool" \
  --visibility=authenticated \
  --discover \
  --no-interaction

# 2b. Scaffold full Clean-Architecture Eloquent stack from an existing Eloquent Model:
#    (DTO + RepositoryInterface + EloquentRepository + Service + auto-generated LookupServices + UI)
php artisan usim:crud Editorial/ArticleManager \
  --model=Article \
  --fields="body:richtext,auditBadge:badge" \
  --except="rating" \
  --visibility=authenticated \
  --discover \
  --no-interaction

# 3. Scaffold UI from an existing Service + DTO:
php artisan usim:crud Catalog/ProductManager \
  --service=App\\Services\\Catalog\\ProductService \
  --visibility=authenticated \
  --discover \
  --no-interaction

# 4. Scaffold visual CardGrid drill-down CRUD (--list=grid, leaves left_panel/right_panel free for nested Master-Detail):
php artisan usim:crud Docs/DocumentManager \
  --with-stack=json \
  --list=grid \
  --fields="cover:image_16_9?,title:string,summary:text?,active:bool" \
  --list-fields="cover,title,active" \
  --visibility=authenticated \
  --discover \
  --no-interaction

# 5. Scaffold tabular Table drill-down CRUDs (--list=table):
# 5a. Simple single table with explicit --list-fields (hides taxId & internalNotes from table, keeps them in detail form):
php artisan usim:crud Billing/InvoiceManager \
  --with-stack=json \
  --list=table \
  --fields="code:string,customerEmail:email,issuedAt:date,amount:float,taxId:string?,internalNotes:text?,active:bool" \
  --list-fields="code,customerEmail,issuedAt,amount,active" \
  --visibility=authenticated \
  --discover \
  --no-interaction

# 5b. 1:N relation + BackedEnum + mixed widgets (image, badge, richtext, tel, color):
php artisan usim:crud Hr/DepartmentManager --with-stack=json --list=table --fields="code:string,name:string,budget:float,accentColor:color?,active:bool" --list-fields="code,name,budget,active" --no-interaction
php artisan usim:crud Hr/EmployeeManager \
  --with-stack=json \
  --list=table \
  --fields="avatar:image_1_1?,fullName:string,email:email,phone:tel?,hiredAt:date?,departmentId:one(Hr/DepartmentService),statusStyle:enum(Idei\Usim\Enums\Style),roleBadge:badge,bio:richtext?,active:bool" \
  --list-fields="fullName,email,departmentId,statusStyle,active" \
  --visibility=authenticated \
  --discover \
  --no-interaction

# 5c. M:N relation (many(...)) + datetime + url:
php artisan usim:crud Projects/SkillManager --with-stack=json --list=table --fields="slug:string,name:string,active:bool" --no-interaction
php artisan usim:crud Projects/ProjectManager \
  --with-stack=json \
  --list=table \
  --fields="code:string,title:string,kickoffAt:datetime?,website:url?,budget:float,skillIds:many(Projects/SkillService),summary:text?,active:bool" \
  --list-fields="code,title,kickoffAt,budget,active" \
  --visibility=authenticated \
  --discover \
  --no-interaction

# 6. Preview, inspect CLI examples, or undo the last usim:crud generation (LIFO stack with SHA-256 edit guard & --force backup restore):
php artisan usim:crud --help
php artisan usim:crud --show-command --dry-run
php artisan usim:crud --undo --dry-run --no-interaction
php artisan usim:crud --undo --no-interaction
php artisan usim:crud --undo --force --no-interaction

# 7. Scaffold full DTO + RepositoryInterface + MockRepo (json|session|memory) + Service + UI (panel mode):
php artisan usim:crud Editorial/ArticleManager \
  --with-stack=json \
  --fields="cover:image,title:string,content:richtext,statusBadge:badge,publishedAt:date?,website:url?,tone:enum(Idei\\Usim\\Enums\\Style),active:bool" \
  --visibility=authenticated \
  --discover \
  --no-interaction

# 4. Publish customizable CRUD/DTO stubs to stubs/usim/crud/ (file-by-file cascade):
php artisan vendor:publish --tag=usim-crud-stubs

# 8. Enable periodic polling (15s), extra domain topics, or omit manual refresh button:
php artisan usim:crud --model=Product --poll=15 --topics=inventory,pricing --discover --no-interaction
php artisan usim:crud --model=Product --no-refresh-button --no-interaction

# 9. Enable vendor-first inline async job monitoring (v3.9.0+, mode B) or instrument an existing CRUD:
php artisan usim:crud Editorial/BlogManager --model=Blog --list=table --jobs --discover --no-interaction
php artisan usim:jobs Editorial/BlogManager --job=GenerateBlogCoverJob --ai --test --no-interaction
php artisan vendor:publish --tag=usim-jobs-stubs
php artisan usim:jobs --undo --no-interaction
```
