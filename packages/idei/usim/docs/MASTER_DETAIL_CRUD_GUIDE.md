# 🗂️ Master-Detail CRUD & DTO Guide — Getting Started (`usim:crud` & `usim:dto`)

USIM incorpora generación de pantallas **Master-Detail orientadas a capacidades** (`php artisan usim:crud`) y **DTOs inmutables tipados** (`php artisan usim:dto`), diseñadas bajo **Clean Architecture**, **SOLID** (incluyendo un `CrudWidgetRegistry` extensible) y **100% desacopladas de Eloquent**.

En lugar de acoplar la UI a tablas SQL, el flujo se organiza en tres capas limpias comunicadas por **DTOs inmutables**:

```mermaid
flowchart LR
    UI["Screen + UIRequest<br/>(WorkbenchLayout)"] -->|"DTO Validado / ID"| SVC["Service<br/>(Listable + Contratos MasterDetail)"]
    SVC -->|"ListItemDTO (left_panel)<br/>EntityDTO (panel central)"| UI
    SVC -->|"EntityDTO"| REPO["RepositoryInterface<br/>(Contrato Puro)"]
    REPO -.-> JSON["JsonRepository<br/>(Archivo plano)"]
    REPO -.-> SESS["SessionRepository<br/>(Sesión)"]
    REPO -.-> MEM["MemoryRepository<br/>(Tests)"]
    REPO -.-> ELOQ["Eloquent / API<br/>(Producción)"]
```

* **Panel Izquierdo (`slots.left_panel`):** Renderiza un `ItemList` buscable (`selection_mode: single`) alimentado por `Listable::list()`, más el botón `+ Nuevo` cuando el servicio soporta creación.
* **Barra Contextual (`slots.top_bar`):** Muestra dinámicamente el estado actual (*Editando: X*, *Detalle: X* o *Nuevo registro*) y el botón `Eliminar` con `ConfirmDialog` cuando el servicio soporta borrado.
* **Panel Central (`main`):** Alterna automáticamente entre un **Empty State** claro y el formulario de **Edición Directa** (o vista de solo lectura), soportando escalares, **editor WYSIWYG `RichText`**, **etiquetas/badges `NewLabel` de solo lectura**, fechas/horas/URLs/colores, **`BackedEnum` (`Select`)**, **imágenes `1:1` con placeholder + `Uploader`**, relaciones `1:N` (`Select`) y relaciones `M:N` (`ItemList` múltiple buscable).

---

## 🚀 Getting Started: Ejemplos Prácticos de Uso

A continuación tienes cinco escenarios reales que muestran todo lo que puedes construir en segundos con `usim:crud`, `usim:dto` y `CrudWidgetRegistry`.

---

### Ejemplo 1: Catálogo E-Commerce (`1:N`, `M:N` e Imagen `1:1`) en 3 comandos

Construiremos el módulo **`Catalog`** completo compuesto por:
1. **`CategoryManager`** (Categorías de productos)
2. **`TagManager`** (Etiquetas reutilizables)
3. **`ProductManager`** (Productos con **imagen de portada `1:1`**, relación **`1:N` con `Category`** y relación **`M:N` con `Tags`**)

```bash
# 1. Categorías (catálogo para la relación 1:N)
php artisan usim:crud Catalog/CategoryManager \
  --with-stack=json \
  --fields="code:string,name:string,description:text?,active:bool"

# 2. Etiquetas (catálogo para la relación M:N)
php artisan usim:crud Catalog/TagManager \
  --with-stack=json \
  --fields="slug:string,name:string,active:bool"

# 3. Productos (con Imagen 1:1 + 1:N Category + M:N Tags) y descubrimiento de rutas
php artisan usim:crud Catalog/ProductManager \
  --with-stack=json \
  --fields="image:image_1_1?,sku:string,name:string,price:float,active:bool,categoryId:one(Catalog/CategoryService),tagIds:many(Catalog/TagService),notes:text?" \
  --discover
```

**¿Qué genera automáticamente `Catalog/ProductManager`?**
1. **DTO tipado (`app/DTOs/Catalog/ProductDTO.php`):** Declara `#[CrudField(type: 'image', aspect: '1:1')] ?string $image`, `#[BelongsTo(CategoryService::class)] int|string|null $categoryId` y `#[BelongsToMany(TagService::class)] array $tagIds`.
2. **Persistencia desacoplada:** Crea `ProductRepositoryInterface` y `JsonProductRepository` (`storage/app/usim/products.json`) junto con `ProductService`.
3. **Un único `Uploader` inteligente (con relación de aspecto opcional y modo compacto `minimized`):** En pantallas editables genera directamente `upl_image` (`storage: uploads/images, remove_action: clear_media, aspect: "1:1"`), que muestra la imagen existente si la hay, incluye el botón `×` para quitarla (con borrado físico diferido en servidor vía `state_cleared_media` recién al guardar, de modo que *Cancelar* restaura la imagen intacta) y abre el `ImageCropEditor` `1:1` al subir otra proporción. Si prefieres proporción libre sin recorte usa `image:image?`, o cualquier relación `image_{x}_{y}` / `image(x:y)` como `banner:image_16_9?`. Para formularios compactos (por ejemplo, un avatar en línea junto a `input_name` / `input_email` en una grilla `cols: [1fr, 1fr, auto]`), añade `minimized: true` en el YAML (o `->minimized()` en PHP): renderiza un botón miniatura de `42px` de alto que, al hacer clic, abre el dropzone completo en un overlay JS independiente del protocolo de modales de USIM (`Escape`, clic fuera o `×` para cerrar), sincronizando la miniatura al instante. En pantallas *read-only* genera únicamente el componente `Image`.
4. **Relaciones listas para usar:** Genera `sel_category_id` (`Select` hidratado desde `CategoryService` con validación inline de errores) y `lst_tag_ids` (`ItemList` múltiple buscable conectado a `TagService`), más `SaveProductManagerRequest` y el test en Pest.
5. **Menú automático por carpeta:** Con `$menu->autoDiscover()` en `MainMenu`, el grupo dropdown **`Catalog`** aparece automáticamente en la Activity Bar (`left_panel`) y en `MenuDropdown` para todo usuario con permisos (personalizable en `config/usim.php['navigation']`, ver [NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md](guidelines/NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md)).

> **Tip de Inyección de Dependencias:** Registra los bindings en `AppServiceProvider::register()` para intercambiar `Json*Repository` por `Session*Repository`, `Memory*Repository` o `Eloquent*Repository` sin tocar ningún `Service` ni `Screen`:
> ```php
> $this->app->bind(CategoryRepositoryInterface::class, JsonCategoryRepository::class);
> $this->app->bind(TagRepositoryInterface::class, JsonTagRepository::class);
> $this->app->bind(ProductRepositoryInterface::class, JsonProductRepository::class);
> ```

---

### Ejemplo 2: Módulo Editorial / CMS (`RichText`, `NewLabel` badge, `date`, `url` y `BackedEnum`)

Ideal para blogs, noticias, documentación interna o páginas de contenido donde necesitas editor WYSIWYG HTML, badges informativos de solo lectura, fechas de publicación, enlaces externos y un selector tipado desde un `BackedEnum` de PHP:

```bash
php artisan usim:crud Editorial/ArticleManager \
  --with-stack=json \
  --fields="cover:image_16_9?,title:string,content:richtext,statusBadge:badge,publishedAt:date?,website:url?,tone:enum(Idei\Usim\Enums\Style),active:bool" \
  --discover
```

**¿Qué ocurre en cada campo?**
* `cover:image_16_9?` → un único `upl_cover` (`Uploader` panorámico `16:9` con preview integrado, botón `×` conectado a `onClearMedia` / `state_cleared_media` y recorte `16:9`), confirmado automáticamente en `onSaveDetail()`.
* `content:richtext` → `protected RichText $rte_content;` (`span: 2`, `toolbar: standard`), con editor SunEditor v3 lazy-loaded sincronizado al tema claro/oscuro y validación `required|string|max:50000`.
* `statusBadge:badge` → `protected NewLabel $lbl_status_badge;` (`variant: badge, style: info`). Es un campo **display-only**: se hidrata con `->text(...)`, **no entra al `UIRequest`** y su valor actual en el DTO se **preserva automáticamente** al guardar cambios en el resto del formulario.
* `publishedAt:date?` y `website:url?` → `Input` HTML5 nativos (`type: date` / `type: url`) con reglas `nullable|date` y `nullable|url|max:2048`.
* `tone:enum(Idei\Usim\Enums\Style)` → `Select` (`sel_tone`) poblado automáticamente desde `Style::cases()` vía `$this->loadSelectOptionsFromEnum()` y validado en `SaveArticleManagerRequest` con `['required', Rule::enum(Style::class)]`.

---

### Ejemplo 3: CRM y Agenda de Eventos (`email`, `tel`, `datetime`, `time`, `color` y `1:N`)

Muestra cómo combinar campos de contacto, horarios, colores de calendario y relaciones `1:N` entre módulos:

```bash
# 1. Empresas / Clientes (contacto + branding)
php artisan usim:crud Crm/CompanyManager \
  --with-stack=json \
  --fields="logo:image,name:string,contactEmail:email,phone:tel?,website:url?,brandColor:color?,tier:pill,active:bool"

# 2. Eventos / Reuniones vinculados a una Empresa
php artisan usim:crud Crm/EventManager \
  --with-stack=json \
  --fields="title:string,companyId:one(Crm/CompanyService),startsAt:datetime,reminderAt:time?,accentColor:color?,agenda:richtext?,notes:text?" \
  --discover
```

Aquí verás en acción:
* `contactEmail:email` (`type: email`, validación `email`), `phone:tel?` (`type: tel`), `brandColor:color?` (`type: color`, selector de color nativo).
* `tier:pill` (`NewLabel` con `variant: pill, style: info`, solo lectura).
* `startsAt:datetime` (`type: datetime-local`) y `reminderAt:time?` (`type: time`).

---

### Ejemplo 4: Galería Visual con `CardGrid` y Drill-Down (`--list=grid`) + Undo Seguro (`--undo`)

Ideal para entidades visuales (documentos con portada/preview, catálogo de productos, cursos, propiedades) o flujos **Master-Detail → Master-Detail** (por ejemplo, una galería de Documentos donde, al abrir un documento, `left_panel` o `right_panel` queda 100% libre para mostrar su lista de Comentarios):

```bash
# Galería de Documentos con CardGrid en main (paginación "Ver más" / "See more"),
# Drill-Down al formulario con botón Volver en top_bar y paneles laterales libres:
php artisan usim:crud Docs/DocumentManager \
  --with-stack=json \
  --list=grid \
  --fields="cover:image_16_9?,title:string,summary:text?,active:bool" \
  --discover

# Catálogo visual de productos con imagen 1:1 en CardGrid:
php artisan usim:crud Catalog/ProductGallery \
  --with-stack=json \
  --list=grid \
  --fields="image:image_1_1?,sku:string,name:string,price:float,active:bool" \
  --discover
```

**¿Qué genera `--list=grid` automáticamente?**
* **`main`:** Renderiza `grd_items` (`CardGrid` buscable con `pagination_mode: load_more`, `gap: 16px`, `image_aspect_ratio` inferido del primer campo `image` del DTO y `on_card_click: item_selected`) alternando en modo *Drill-Down* con `cnt_detail_form`.
* **`slots.top_bar`:** Barra contextual con botón `btn_back` (icono `chevron-left`, oculto en vista grilla y visible al entrar al detalle/creación), título dinámico (`lbl_detail_heading`) y acciones (`+ Nuevo` en vista grilla, `Eliminar` en vista edición).
* **`Service` (`CardListable` + `Listable`):** Implementa `query(CardQuery): CardPageResult` y `toCardItem()` mapeando automáticamente la portada (`image` + `imageStorage`), título, subtítulo y badge de estado.
* **Paneles libres para Master-Detail anidado:** Al no ocupar `left_panel`, puedes proyectar ahí o en `right_panel` / `bottom_panel` un segundo listado dependiente (ej. comentarios, adjuntos o ítems del documento abierto).

**Deshacer iteraciones con `--undo` (pila LIFO segura):**
```bash
# Previsualizar qué archivos se borrarían o restaurarían sin tocar disco:
php artisan usim:crud --undo --dry-run

# Deshacer la última generación (borra creados, restaura sobrescritos con --force,
# limpia carpetas vacías y re-ejecuta usim:discover si aplicó):
php artisan usim:crud --undo

# Si editaste manualmente algún archivo generado y deseas revertirlo igualmente:
php artisan usim:crud --undo --force
```

---

### Ejemplo 5: Listados Tabulares con `Table` (`--list=table`) y Control de Columnas (`--list-fields=`)

Cuando tus entidades tienen muchos atributos comparables (facturas, órdenes, inventario, proyectos) conviene `--list=table`: renderiza una `Table` paginada, buscable y ordenable en `main` (sin generar clases `*TableModel` extra gracias a `ServiceTableModel` + `TableListable`), con *Drill-Down* al formulario mediante clic en fila + botón `Volver` (`chevron-left`) en `top_bar`, dejando `left_panel`/`right_panel`/`bottom_panel` libres.

#### 5.1 Tabla simple (una sola entidad con distintos tipos de campos y `--list-fields=`)
```bash
# Previsualizar primero con --dry-run (sin escribir archivos):
php artisan usim:crud Billing/InvoiceManager \
  --with-stack=json \
  --list=table \
  --fields="code:string,customerEmail:email,issuedAt:date,amount:float,taxId:string?,internalNotes:text?,active:bool" \
  --list-fields="code,customerEmail,issuedAt,amount,active" \
  --visibility=authenticated \
  --dry-run

# Generar definitivamente y registrar ruta/menú con --discover:
php artisan usim:crud Billing/InvoiceManager \
  --with-stack=json \
  --list=table \
  --fields="code:string,customerEmail:email,issuedAt:date,amount:float,taxId:string?,internalNotes:text?,active:bool" \
  --list-fields="code,customerEmail,issuedAt,amount,active" \
  --visibility=authenticated \
  --discover
```
* `taxId` e `internalNotes` **se crean en el DTO, Repository, UIRequest y formulario de detalle**, pero **no aparecen en la tabla** gracias a `--list-fields=`, que además fija el orden exacto de las columnas.

#### 5.2 Tabla con relación `1:N` (`one(...)`) y un `BackedEnum` (`enum(...)`)
```bash
# 1. Entidad catálogo padre (Departamentos):
php artisan usim:crud Hr/DepartmentManager \
  --with-stack=json \
  --list=table \
  --fields="code:string,name:string,budget:float,accentColor:color?,active:bool" \
  --list-fields="code,name,budget,active"

# 2. Entidad hija con relación 1:N a DepartmentService + BackedEnum + campos variados:
php artisan usim:crud Hr/EmployeeManager \
  --with-stack=json \
  --list=table \
  --fields="avatar:image_1_1?,fullName:string,email:email,phone:tel?,hiredAt:date?,departmentId:one(Hr/DepartmentService),statusStyle:enum(Idei\Usim\Enums\Style),roleBadge:badge,bio:richtext?,active:bool" \
  --list-fields="fullName,email,departmentId,statusStyle,active" \
  --visibility=authenticated \
  --discover
```
* En el formulario de detalle genera `upl_avatar` (`1:1`), `sel_department_id` (`Select` hidratado desde `DepartmentService`), `sel_status_style` (`Select` hidratado desde `Style::cases()` con validación `Rule::enum`), `lbl_role_badge` (display-only preservado al guardar) y `rte_bio` (`RichText`), mientras la tabla muestra solo las 5 columnas limpias definidas en `--list-fields=`.

#### 5.3 Tabla con relación `M:N` (`many(...)`)
```bash
# 1. Catálogo de Habilidades / Etiquetas (Skills):
php artisan usim:crud Projects/SkillManager \
  --with-stack=json \
  --list=table \
  --fields="slug:string,name:string,active:bool"

# 2. Proyectos con relación M:N a SkillService + fechas/horas + URL + notas:
php artisan usim:crud Projects/ProjectManager \
  --with-stack=json \
  --list=table \
  --fields="code:string,title:string,kickoffAt:datetime?,website:url?,budget:float,skillIds:many(Projects/SkillService),summary:text?,active:bool" \
  --list-fields="code,title,kickoffAt,budget,active" \
  --visibility=authenticated \
  --discover
```
* En el formulario de detalle genera `lst_skill_ids` (`ItemList` múltiple buscable conectado a `SkillService`), mientras la tabla permanece compacta mostrando `code`, `title`, `kickoffAt`, `budget` y `active`. Si deseas revertir la última iteración en cualquier momento, ejecuta `php artisan usim:crud --undo` (o `--undo --dry-run` para previsualizar).

---

### Ejemplo 6: Diseño *DTO-First* con `php artisan usim:dto` y Reflexión en `usim:crud`

Cuando prefieres modelar primero tu dominio (DTOs + Servicios) y generar la pantalla después, utiliza `usim:dto`.

#### 4.1 Generar un DTO showcase con todos los tipos permitidos (sin `--fields`)

```bash
php artisan usim:dto Billing/Invoice
# Crea app/DTOs/Billing/InvoiceDTO.php con ejemplos de TODOS los tipos soportados por USIM
```

> El sufijo **`DTO`** se garantiza automáticamente sin duplicarlo, sin importar cómo lo escribas: `Invoice`, `InvoiceDTO`, `InvoiceDto`, `invoice_dto` o `invoice-dto` siempre generan `InvoiceDTO`. La ruta estándar es `app/DTOs` (`App\DTOs`), configurable en `config/usim.php` (`dtos_path` y `dtos_namespace`).

#### 4.2 Generar un DTO a medida con `--fields`

```bash
php artisan usim:dto Catalog/Product \
  --fields="image:image,sku:string,name:string,price:float,active:bool,categoryId:one(Catalog/CategoryService),tagIds:many(Catalog/TagService),notes:text?"
```

También puedes escribir o ajustar tu DTO manualmente usando **propiedades `BackedEnum` nativas de PHP** y atributos `#[CrudField]` / `#[BelongsTo]` / `#[BelongsToMany]`:

```php
<?php

declare(strict_types=1);

namespace App\DTOs\Editorial;

use App\Enums\ArticleStatus;
use App\Services\Editorial\AuthorService;
use Idei\Usim\Attributes\Crud\BelongsTo;
use Idei\Usim\Attributes\Crud\CrudField;

final readonly class ArticleDTO
{
    public function __construct(
        public int|string|null $id = null,
        #[CrudField(type: 'image')]
        public ?string $cover = null,
        public string $title = '',
        #[CrudField(type: 'richtext', toolbar: 'full')]
        public string $content = '',
        #[CrudField(type: 'label', readonly: true, variant: 'badge', style: 'success')]
        public ?string $auditBadge = null,
        public ArticleStatus $status = ArticleStatus::DRAFT, // BackedEnum nativo detectado por reflexión
        #[BelongsTo(AuthorService::class)]
        public int|string|null $authorId = null,
    ) {}
}
```

Luego implementas tu `ArticleService` (con las capacidades que desees) y generas la UI por reflexión **sin `--with-stack` ni `--fields`**:

```bash
php artisan usim:crud Editorial/ArticleManager --service=Editorial/ArticleService --discover
```

---

### Ejemplo 5: Stack Eloquent Completo desde Cero (`--with-stack=eloquent` + `--domain=`)

Además de los stacks rápidos (`json`, `session`, `memory`) y la introspección de un modelo existente (`--model=`), puedes generar el **stack Eloquent completo desde cero** en un solo comando: crea automáticamente el **Modelo Eloquent**, la **Migración** (incluyendo FKs `constrained()` para `one(...)` y tablas pivote para `many(...)`), un **Seeder genérico idempotente** (`updateOrCreate` / `firstOrCreate`), el `DTO`, `RepositoryInterface`, `Eloquent*Repository`, `Service`, `Screen`, `.layout.yaml`, `UIRequest`, traducciones `i18n` y test en Pest:

```bash
# 1. Categorías y Etiquetas dentro del dominio Catalog (auto-registrado en usim-map.yaml)
php artisan usim:crud CategoryManager \
  --domain=Catalog \
  --with-stack=eloquent \
  --fields="code:string(32):unique,name:string,active:bool"

php artisan usim:crud TagManager \
  --domain=Catalog \
  --with-stack=eloquent \
  --fields="slug:string(40):unique,name:string"

# 2. Productos con 1:N (BelongsTo) + M:N (BelongsToMany + tabla pivote product_tag)
php artisan usim:crud ProductManager \
  --domain=Catalog \
  --with-stack=eloquent \
  --fields="sku:string(40):unique,name:string,price:float,publishedAt:date?,categoryId:one(Catalog/CategoryService),tagIds:many(Catalog/TagService),notes:text?,active:bool" \
  --discover

# 3. Migrar y poblar con los seeders generados (100% idempotentes)
php artisan migrate
php artisan db:seed --class="Database\\Seeders\\Catalog\\CategorySeeder"
php artisan db:seed --class="Database\\Seeders\\Catalog\\TagSeeder"
php artisan db:seed --class="Database\\Seeders\\Catalog\\ProductSeeder"
```

**Reglas de `--domain=` (sincronizado con los `Folders / Domains` del Architecture Map `/design`):**
* **Obligatorio en `--with-stack`:** todo stack nuevo (`eloquent`, `json`, `session`, `memory`) debe definir un dominio, ya sea mediante `--domain=Catalog` o prefijando el nombre (`Catalog/ProductManager`).
* **Alineación Vertical Slice 1:1:** genera `App\Models\Catalog\Product`, `Database\Seeders\Catalog\ProductSeeder`, `App\DTOs\Catalog\ProductDTO`, `App\Services\Catalog\ProductService`, `App\Repositories\Catalog\EloquentProductRepository` y `App\UI\Screens\Catalog\ProductManager` bajo el mismo dominio.
* **Auto-registro y anti-typos:** normaliza a `StudlyCase`, advierte si existe un dominio muy similar (`Order` vs `Orders`) y registra automáticamente el nuevo dominio en `usim-map.yaml` (`folders:`).
* **Reversión limpia:** `php artisan usim:crud --undo` también elimina el Modelo, la Migración y el Seeder generados.

---

### Ejemplo 5b: Generación directa desde un Modelo Eloquent existente (`--model=`)

Si ya tienes tus modelos Eloquent (con migraciones, `$casts` / `BackedEnum` y relaciones `BelongsTo` / `BelongsToMany`), puedes generar **toda la arquitectura limpia** (`DTO` + `RepositoryInterface` + `Eloquent*Repository` + `Service` + `LookupService`s automáticos + `Screen` + `.layout.yaml` + `UIRequest` + i18n + test) en un solo comando, **sin acoplar la Screen a Eloquent**:

```bash
# Modo cero esfuerzo (infiere ProductManager a partir del modelo App\Models\Product)
php artisan usim:crud --model=Product --discover

# Con subcarpeta, overrides parciales de widgets (--fields) y exclusión de columnas (--except)
php artisan usim:crud Editorial/ArticleManager \
  --model=Article \
  --fields="body:richtext,cover:image,auditBadge:badge" \
  --except="internal_score" \
  --discover

# También disponible en usim:dto para generar únicamente el DTO desde un modelo Eloquent
php artisan usim:dto --model=Product --fields="notes:richtext" --except="legacy_code"
```

**¿Qué infiere automáticamente `EloquentModelInspector`?**
* **Esquema real + fallback sin migrar:** lee columnas, nulabilidad (`NOT NULL` → `required`) y longitudes (`varchar(120)` → `max:120`) vía `Schema::getColumns()`, omitiendo `id`, timestamps, `deleted_at`, `remember_token` y `$hidden`. Si la tabla aún no fue migrada, cae limpiamente a `$fillable` + `$casts`.
* **Casts `BackedEnum` → `Select`:** detecta automáticamente enums en `$casts` / `casts(): array`, poblando el `Select` con `loadSelectOptionsFromEnum()` y validando con `Rule::enum(...)`.
* **Relaciones `1:N` (`BelongsTo`) → `Select` + `exists:tabla,pk`:** reutiliza un `Service` `Listable` existente si lo encuentra, o genera automáticamente un `*LookupService` liviano para que la pantalla funcione al instante.
* **Relaciones `M:N` (`BelongsToMany`) → `ItemList` múltiple:** genera `eager loading` (`with([...])`, cero N+1) y `sync(...)` en `Eloquent*Repository::create()`/`update()`.
* **Mapeo seguro `snake_case` ↔ `camelCase`:** convierte `Carbon` (`date` / `datetime`) y `BackedEnum` limpiamente cumpliendo **PHPStan Nivel 9**.

---

### Ejemplo 6: Registrar un Widget Personalizado en `CrudWidgetRegistry` (Open/Closed)

Si tu proyecto necesita un tipo de dominio propio (por ejemplo `money` / `currency` con formato monetario o un componente custom), implementa `Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetInterface` (extendiendo `AbstractCrudWidget`) y regístralo en `AppServiceProvider::boot()`:

```php
<?php

declare(strict_types=1);

namespace App\UI\Crud\Widgets;

use Idei\Usim\Components\Input;
use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\AbstractCrudWidget;

final class MoneyWidget extends AbstractCrudWidget
{
    public function name(): string
    {
        return 'money';
    }

    public function fieldTokens(): array
    {
        return ['money', 'currency'];
    }

    public function componentSpec(): array
    {
        return ['input_', Input::class];
    }

    public function buildDescriptorFromSpec(
        string $property,
        string $snakeName,
        string $rawToken,
        bool $nullable,
        ?string $parameterArg = null,
        string $defaultServicesNamespace = 'App\\Services',
    ): CrudFieldDescriptor {
        return new CrudFieldDescriptor(
            property: $property,
            snakeName: $snakeName,
            phpType: 'float',
            nullable: $nullable,
            hasDefault: $nullable,
            defaultValue: null,
            widget: 'money',
            componentName: 'input_'.$snakeName,
            componentClass: Input::class,
            validationRules: $this->inferValidationRules('float', $nullable),
            span: 1,
        );
    }

    public function inferValidationRules(string $phpType, bool $nullable): string
    {
        return ($nullable ? 'nullable' : 'required').'|numeric|min:0';
    }

    public function buildYamlBlock(CrudFieldDescriptor $field, bool $forceReadOnly): string
    {
        $required = (! $field->nullable && ! $forceReadOnly) ? 'true' : 'false';

        return "- {$field->componentName}: { span: 1, type: number, step: 0.01, required: {$required}, width: full }";
    }
}
```

Regístralo una sola vez en `AppServiceProvider::boot()`:

```php
use App\UI\Crud\Widgets\MoneyWidget;
use Idei\Usim\Console\Commands\Support\Crud\Widgets\CrudWidgetRegistry;

$this->app->make(CrudWidgetRegistry::class)->register(new MoneyWidget);
```

A partir de ese momento, tanto `usim:dto` como `usim:crud` (por `--fields="budget:money"` y por `#[CrudField(type: 'money')]`) reconocerán el nuevo tipo automáticamente sin tocar el paquete.

---

## 🔍 Capacidades Graduales (Desde Explorador Read-Only hasta CRUD Completo)

`usim:crud` adapta el código generado según las interfaces que implemente tu `Service` (**Principio de Segregación de Interfaces - ISP**):

| Interfaces implementadas en el `Service` | Resultado generado |
|---|---|
| `Listable` + `Detailable` | **Explorador Master-Detail de Solo Lectura** (`screen_readonly.php.stub`): sin `UIRequest`, sin botones *Nuevo/Guardar/Eliminar*, campos marcados `readonly`/`disabled`, y campos `image` renderizados solo con `Image` (sin `Uploader`). |
| `+ UpdatableDetail` | Activa edición directa en el panel central (`Guardar cambios` / `Restablecer`) + `Uploader` único con preview y borrado diferido (`onClearMedia`) + `UIRequest`. |
| `+ CreatableDetail` | Añade botón `+ Nuevo` en la cabecera del `left_panel` y CTA en el *Empty State*. |
| `+ DeletableDetail` | Añade botón contextual `Eliminar` en `slots.top_bar` con modal `ConfirmDialog` y retorno limpio al *Empty State*. |

> **Importante:** Para pantallas Master-Detail utiliza los contratos de `Idei\Usim\Contracts\MasterDetail\*` (`CreatableDetail`, `UpdatableDetail`, `DeletableDetail`) en lugar de `Idei\Usim\Contracts\ItemList\Creatable|Updatable`. Estos últimos están diseñados para edición rápida *inline* de una sola línea dentro del propio `ItemList`.

---

## 🏷️ Referencia de Atributos en el DTO y DSL de `--fields`

### Atributos PHP en DTOs (`Idei\Usim\Attributes\Crud\*`)

* `#[BelongsTo(RelatedService::class, searchable: true)]`: Relación `1:N`. Genera `sel_<prop>` (`Select`).
* `#[BelongsToMany(RelatedService::class, searchable: true, maxHeight: 240)]`: Relación `M:N`. Genera `lst_<prop>` (`ItemList` con `selection_mode: multiple`).
* `#[CrudField(type: ..., rules: ..., span: 1|2, readonly: false, ignore: false, storage: 'uploads/images', aspect: null|'1:1'|'16:9', toolbar: 'standard', variant: 'badge', style: 'info', enum: MyEnum::class, inList: null|true|false)]`: Ajusta widget (cualquier widget registrado en `CrudWidgetRegistry`), reglas de validación, ancho de columna (`1` o `2`), modo solo lectura, directorio/aspecto opcional de imágenes (`null` = libre sin recorte, o `'W:H'`), preset de toolbar para `richtext`, variante/estilo para `label`, `BackedEnum` para `enum`, o visibilidad en listados (`inList: false` oculta del listado manteniendo el campo en el formulario; `inList: true` fuerza incluirlo; `null` = heurística automática).

### Tabla completa del DSL `--fields` (compartido por `usim:dto` y `usim:crud`)

| Expresión `--fields` | Alias soportados | Tipo en DTO | Componente(s) generado(s) | En `UIRequest` |
|---|---|---|---|---|
| `name:string` | `str` *(o sin `:tipo`)* | `string` / `?string` | `Input` (`type: text`) | Sí (`string\|max:255`) |
| `contactEmail:email` | `email` | `string` / `?string` | `Input` (`type: email`) | Sí (`email\|max:255`) |
| `secret:password` | `password` | `string` / `?string` | `Input` (`type: password`) | Sí (`string\|max:255`) |
| `website:url?` | `url` | `string` / `?string` | `Input` (`type: url`) | Sí (`url\|max:2048`) |
| `phone:tel?` | `tel`, `phone` | `string` / `?string` | `Input` (`type: tel`) | Sí (`string\|max:50`) |
| `publishedAt:date?` | `date` | `string` / `?string` | `Input` (`type: date`) | Sí (`date`) |
| `startsAt:datetime?` | `datetime`, `datetime-local` | `string` / `?string` | `Input` (`type: datetime-local`) | Sí (`date`) |
| `reminderAt:time?` | `time` | `string` / `?string` | `Input` (`type: time`) | Sí (`string\|max:16`) |
| `accentColor:color?` | `color` | `string` / `?string` | `Input` (`type: color`) | Sí (`string\|max:32`) |
| `stock:int` / `price:float` | `integer`, `double`, `decimal`, `number`, `numeric` | `int` / `float` | `Input` (`type: number`) | Sí (`integer` / `numeric`) |
| `notes:text?` | `textarea` | `string` / `?string` | `Textarea` (`span: 2`) | Sí (`string\|max:2000`) |
| `content:richtext` | `rich_text`, `rte`, `html` | `string` / `?string` | `RichText` (`rte_*`, `span: 2`, `toolbar: standard`) | Sí (`string\|max:50000`) |
| `statusBadge:badge` | `label`, `badge`, `pill`, `chip`, `tag` | `?string = null` | `NewLabel` (`lbl_*`, display-only) | **No** *(preservado al guardar)* |
| `active:bool` | `boolean`, `checkbox` | `bool = true` | `Checkbox` (`chk_*`) | Sí (`boolean`) |
| `photo:image?` | `img`, `photo`, `avatar` | `?string = null` | `Uploader` libre (`upl_*`, `aspect: null`, sin cropper; `Image` en *read-only*) | Confirmado vía `Uploader` |
| `banner:image_16_9?` | `image(16:9)`, `image(16_9)`, `avatar_1_1` | `?string = null` | `Uploader` con aspecto fijo `{x}:{y}` + cropper (`upl_*`; `Image` en *read-only*) | Confirmado vía `Uploader` |
| `tone:enum(MyEnum)` | `enum(...)` | `string` / `?string` | `Select` (`sel_*`, opciones de `MyEnum::cases()`) | Sí (`Rule::enum(MyEnum::class)`) |
| `categoryId:one(Catalog/CategoryService)` | `belongsTo(...)`, `belongs_to(...)` | `int\|string\|null = null` | `Select` (`sel_*`, `#[BelongsTo]`) | Sí (`required\|string` / `nullable\|string`) |
| `tagIds:many(Catalog/TagService)` | `belongsToMany(...)`, `belongs_to_many(...)` | `array = []` | `ItemList` múltiple (`lst_*`, `#[BelongsToMany]`) | Sí (`sometimes\|array`) |

> **Validación estricta y modificadores del DSL:** `FieldSpecificationParser` soporta longitudes (`string(40)`), longitud mínima (`:min(3)`), expresiones regulares (`:pattern(^[A-Z0-9-]+$)`), restricciones SQL (`:unique`, `:index`) y referencias directas a modelos Eloquent en `one(User)` / `many(Catalog/Tag)` (auto-generando `*LookupService` si el modelo aún no tiene `Service` `Listable`). Rechaza tipos desconocidos o con typos (ej. `flaot`), nombres de propiedades PHP inválidos o duplicados, comas vacías/finales, paréntesis desbalanceados, `bool?`, `many(...)?` y sintaxis `?tipo` en lugar de `tipo?`.
>
> **Tip — `Uploader` compacto en línea (`minimized: true`, v2.30.0):** En formularios donde el avatar o imagen conviene alineado junto a otros inputs sin ocupar espacio vertical extra, agrega `minimized: true` en el `.layout.yaml` (o `->minimized()` en PHP). El componente muestra un botón miniatura de `42px` de alto que abre el dropzone completo en un overlay JS independiente del protocolo de modales de USIM:
> ```yaml
> grid:
>   cols: [1fr, 1fr, auto]
>   gap: m
>   children:
>     - input_name:        { span: 1, required: true, width: full }
>     - input_email:       { span: 1, type: email, required: true, width: full }
>     - upl_profile_image: { span: 1, minimized: true, storage: uploads/images, remove_action: clear_media, aspect: "1:1", allowed_types: ['image/*'], max_files: 1, multiple: false, max_size: 5, size: 2 }
> ```

---

## 🔄 Refresco Automático, Sincronización entre Pantallas y Protección de Edición (`v3.8.0+`)

Todo CRUD generado con `usim:crud` incorpora por defecto:

- **Botón `btn_refresh` + refresco por ciclo de vida:** refresca la colección maestra al restaurar caché (`postLoadUI`), al volver a la lista (`onBackToList`) y al cambiar de unidad operativa (`onUnitChanged`), salvo que pases `--no-refresh-button`.
- **Bloque declarativo `refresh:` + `protected Timer $tmr_auto_refresh;`:** en el `.layout.yaml` generado incluye `on_focus: true`, `interval: 0` (modo pasivo sin polling HTTP), el tópico de la entidad (`crud.<entidad>`) y los tópicos de sus relaciones `#[BelongsTo]` (`relatedCrudTopics()`).
- **Sincronización automática entre pantallas y pestañas:** al crear/actualizar/borrar (`persistDetailDto` / `onConfirmDelete`), `notifyCrudMutation()` actualiza cualquier otra pantalla CRUD suscrita en la misma pestaña (`UsimEvent('topic_changed')`), en pestañas hermanas (`BroadcastChannel('usim:topics')`) y en otros usuarios si está activo Laravel Reverb (`USIM_BROADCASTING_ENABLED=true`).
- **Protección de formularios sucios:** si llega un refresco automático mientras `$state_detail_mode === 'editing'`, USIM conserva los cambios sin guardar y muestra un toast de advertencia (`warning`). Puedes enganchar lógica adicional con `afterDetailCreated()`, `afterDetailUpdated()` y `afterDetailDeleted()`.

Ver guía completa en [LIVE_REFRESH_AND_REALTIME_GUIDE.md](LIVE_REFRESH_AND_REALTIME_GUIDE.md).

---

## 🎨 Personalización de Stubs (`vendor:publish`)

Si tu equipo desea personalizar la estructura o estética de los archivos generados por `usim:crud` y `usim:dto`:

```bash
# Publicar únicamente los stubs de CRUD/DTO en stubs/usim/crud/
php artisan vendor:publish --tag=usim-crud-stubs

# O publicar todos los stubs de scaffolding (screen, request, crud/dto) en stubs/usim/
php artisan vendor:publish --tag=usim-stubs
```

`BaseScaffoldCommand` resuelve cada `.stub` archivo por archivo buscando primero en `stubs/usim/crud/<archivo>.stub` y cayendo al paquete si no existe. Conserva en `stubs/usim/crud/` únicamente los archivos que hayas modificado para evitar *stub drift*, o usa `--package-stubs` cuando quieras forzar las plantillas originales.

---

## 🛠️ Opciones completas de los comandos

```bash
# Scaffolding de DTO independiente (carpeta estándar config('usim.dtos_path') = app/DTOs)
php artisan usim:dto [name]
  --model=            # Modelo Eloquent (Product, Catalog/Product o FQCN) para inferir el DTO
  --fields=           # Campos del DTO con DSL USIM (o overrides parciales si se combina con --model)
  --except=           # Columnas/campos a excluir al usar --model
  --package-stubs     # Ignorar overrides en stubs/usim/ y usar los stubs internos del paquete
  --force             # Sobrescribir si el archivo ya existe

# Scaffolding de pantalla Master-Detail CRUD (Stack Eloquent nuevo, Modelo existente, Service o stack mock)
php artisan usim:crud [name]
  --domain=           # Dominio / paquete UML (ej. Catalog o Sales/B2b; auto-registrado en usim-map.yaml; obligatorio en --with-stack salvo prefijo Domain/Screen)
  --model=            # Modelo Eloquent existente (genera DTO + RepositoryInterface + EloquentRepo + Service + LookupServices + UI)
  --service=          # Clase del Service existente (FQCN o relativa a App\Services)
  --with-stack=       # Genera stack completo desde --fields: eloquent (Model+Migration+Seeder+Repo), json, session o memory
  --fields=           # Campos del DTO (--with-stack, soporta string(N), :unique, :index) u overrides parciales (--model)
  --list-fields=      # Campos exactos (y orden) visibles en el listado (panel, grid o table); los demás siguen en el detalle
  --except=           # Columnas/campos del modelo a excluir al usar --model
  --list=panel        # Modo de lista maestra: panel (left_panel ItemList), grid (main CardGrid) o table (main Table) + drill-down
  --layout=workbench  # Layout contenedor (workbench, default, main, none o FQCN)
  --visibility=       # Visibilidad de acceso (authenticated, public, guest)
  --no-i18n           # Omitir generación de traducciones en lang/
  --no-test           # Omitir generación del test funcional en Pest
  --poll=             # Intervalo de auto-refresco en segundos (Timer declarativo -> action: refresh)
  --topics=           # Tópicos adicionales separados por coma para sincronización en vivo
  --no-refresh-button # Omitir el botón manual de Refresh en la cabecera
  --package-stubs     # Ignorar overrides en stubs/usim/ y usar los stubs internos del paquete
  --discover          # Ejecutar php artisan usim:discover al finalizar
  --dry-run           # Previsualizar capacidades detectadas y rutas sin escribir archivos
  --undo              # Deshacer la última generación usim:crud (pila LIFO; combinable con --dry-run y --force)
  --show-command      # En modo interactivo, mostrar el comando Artisan no interactivo equivalente
  --interactive       # Forzar asistente interactivo guiado
  --force             # Sobrescribir archivos existentes (o forzar --undo descartando ediciones manuales)
  --help              # Mostrar todas las opciones junto con ejemplos prácticos de comandos
```
