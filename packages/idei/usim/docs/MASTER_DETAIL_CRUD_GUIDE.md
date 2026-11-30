# 🗂️ Master-Detail CRUD Guide & Getting Started (`usim:crud`)

USIM v2.24.0 incorpora generación de pantallas **Master-Detail orientadas a capacidades** mediante `php artisan usim:crud`, diseñadas bajo **Clean Architecture**, **SOLID** y **100% desacopladas de Eloquent**.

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
* **Panel Central (`main`):** Alterna automáticamente entre un **Empty State** claro y el formulario de **Edición Directa** (o vista de solo lectura), soportando campos escalares, **imágenes con placeholder + `Uploader`**, relaciones `1:N` (`Select`) y relaciones `M:N` (`ItemList` múltiple buscable).

---

## 🚀 Getting Started: Catálogo Completo con `1:N`, `M:N` e Imagen en 3 comandos

Construiremos el módulo **`Catalog`** completo compuesto por:
1. **`CategoryManager`** (Categorías de productos)
2. **`TagManager`** (Etiquetas reutilizables)
3. **`ProductManager`** (Productos con **imagen de portada**, relación **`1:N` con `Category`** y relación **`M:N` con `Tags`**)

### Camino A: Prototipado instantáneo desde cero (Mocks en JSON o Sesión)

Si quieres levantar las tres pantallas funcionales inmediatamente sin migraciones ni modelos Eloquent, ejecuta:

```bash
# 1. Categorías (catálogo para la relación 1:N)
php artisan usim:crud Catalog/CategoryManager \
  --with-stack=json \
  --fields="code:string,name:string,description:text?,active:bool"

# 2. Etiquetas (catálogo para la relación M:N)
php artisan usim:crud Catalog/TagManager \
  --with-stack=json \
  --fields="slug:string,name:string,active:bool"

# 3. Productos (con Imagen + 1:N Category + M:N Tags) y descubrimiento de rutas
php artisan usim:crud Catalog/ProductManager \
  --with-stack=json \
  --fields="image:image,sku:string,name:string,price:float,active:bool,categoryId:one(Catalog/CategoryService),tagIds:many(Catalog/TagService),notes:text?" \
  --discover
```

**¿Qué acaba de ocurrir en `Catalog/ProductManager`?**
1. **DTO tipado (`app/DTOs/Catalog/ProductDTO.php`):** Declara `#[CrudField(type: 'image')] ?string $image`, `#[BelongsTo(CategoryService::class)] int|string|null $categoryId` y `#[BelongsToMany(TagService::class)] array $tagIds`.
2. **Persistencia desacoplada:** Crea `ProductRepositoryInterface` y `JsonProductRepository` (`storage/app/usim/products.json`) junto con `ProductService`.
3. **Imagen `1:1` + Uploader integrados:** En el panel central genera `cnt_media_image` con `img_image` (`192px × 192px`, mostrando la foto guardada en `uploads/images` o el **placeholder cuadrado `1:1` de USIM**) alineado junto a `upl_image` (`Uploader` `1:1` con recorte automático integrado para subir o reemplazar la foto al guardar).
4. **Relaciones listas para usar:** Genera `sel_category_id` (`Select` hidratado desde `CategoryService`) y `lst_tag_ids` (`ItemList` múltiple buscable conectado a `TagService`), más `SaveProductManagerRequest` y el test en Pest.
5. **Menú automático por carpeta:** Si `MainMenu` usa `$menu->autoDiscover()` (configuración por defecto desde v2.26.0), el grupo dropdown **`Catalog`** aparece automáticamente en la Activity Bar (`left_panel`) y en `MenuDropdown` para todo usuario con permiso sobre al menos una de estas pantallas; podés personalizar su etiqueta i18n, ícono SVG/emoji y orden en `config/usim.php['navigation']` (ver [NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md](guidelines/NAVIGATION_AUTO_DISCOVERY_GUIDELINES.md)).
6. Ya puedes navegar a `/catalog/category-manager`, `/catalog/tag-manager` y `/catalog/product-manager`.

> **Tip de Inyección de Dependencias:** Registra los bindings en `AppServiceProvider::register()` para poder intercambiar `Json*Repository` por `Session*Repository`, `Memory*Repository` o `Eloquent*Repository` sin tocar ningún `Service` ni `Screen`:
> ```php
> $this->app->bind(CategoryRepositoryInterface::class, JsonCategoryRepository::class);
> $this->app->bind(TagRepositoryInterface::class, JsonTagRepository::class);
> $this->app->bind(ProductRepositoryInterface::class, JsonProductRepository::class);
> ```

---

### Camino B: Generar desde un Service + DTO predefinidos

Si ya programaste manualmente tus servicios (`CategoryService`, `TagService`, `ProductService`) y tu `ProductDTO`, **no necesitas `--with-stack` ni `--fields`**.

#### Paso 1: Define el `ProductDTO` con imagen y atributos de relación

```php
<?php

declare(strict_types=1);

namespace App\DTOs\Catalog;

use App\Services\Catalog\CategoryService;
use App\Services\Catalog\TagService;
use Idei\Usim\Attributes\Crud\BelongsTo;
use Idei\Usim\Attributes\Crud\BelongsToMany;
use Idei\Usim\Attributes\Crud\CrudField;

final readonly class ProductDTO
{
    /**
     * @param  list<int|string>  $tagIds
     */
    public function __construct(
        public int|string|null $id = null,
        #[CrudField(type: 'image')]
        public ?string $image = null,
        public string $sku = '',
        public string $name = '',
        public float $price = 0.0,
        public bool $active = true,
        #[BelongsTo(CategoryService::class)]
        public int|string|null $categoryId = null,
        #[BelongsToMany(TagService::class)]
        public array $tagIds = [],
        #[CrudField(type: 'textarea')]
        public ?string $notes = null,
    ) {}
}
```

#### Paso 2: Implementa las capacidades deseadas en `ProductService`

```php
<?php

declare(strict_types=1);

namespace App\Services\Catalog;

use App\Contracts\Repositories\Catalog\ProductRepositoryInterface;
use App\DTOs\Catalog\ProductDTO;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\MasterDetail\CreatableDetail;
use Idei\Usim\Contracts\MasterDetail\DeletableDetail;
use Idei\Usim\Contracts\MasterDetail\Detailable;
use Idei\Usim\Contracts\MasterDetail\UpdatableDetail;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\Enums\Style;
use Illuminate\Support\Collection;

/**
 * @implements Detailable<ProductDTO>
 * @implements CreatableDetail<ProductDTO>
 * @implements UpdatableDetail<ProductDTO>
 */
class ProductService implements CreatableDetail, DeletableDetail, Detailable, Listable, UpdatableDetail
{
    public function __construct(
        protected ProductRepositoryInterface $repository,
    ) {}

    public function list(string $search = '', array $context = []): Collection
    {
        return collect($this->repository->all())
            ->map(fn (ProductDTO $p): ListItemDTO => ListItemDTO::make(
                id: $p->id ?? 0,
                label: $p->name !== '' ? $p->name : ('#'.($p->id ?? '')),
                subtitle: $p->sku !== '' ? $p->sku : null,
                badge: $p->active ? 'Activo' : 'Inactivo',
                badgeStyle: $p->active ? Style::SUCCESS : Style::SECONDARY,
            ))
            ->filter(fn (ListItemDTO $item): bool => $search === '' || str_contains(mb_strtolower($item->label.' '.($item->subtitle ?? '')), mb_strtolower($search)))
            ->values();
    }

    public function findDetail(int|string $id): ?ProductDTO
    {
        return $this->repository->find($id);
    }

    public function createDetail(object $dto): ProductDTO
    {
        assert($dto instanceof ProductDTO);

        return $this->repository->create($dto);
    }

    public function updateDetail(int|string $id, object $dto): ?ProductDTO
    {
        assert($dto instanceof ProductDTO);

        return $this->repository->update($id, $dto);
    }

    public function deleteDetail(int|string $id): bool
    {
        return $this->repository->delete($id);
    }
}
```

#### Paso 3: Ejecuta `usim:crud` apuntando al Service

```bash
php artisan usim:crud Catalog/ProductManager --service=Catalog/ProductService --discover
```

El comando inspecciona `ProductService` y `ProductDTO` por Reflexión y genera automáticamente la `Screen` (incluyendo confirmación de imagen vía `$this->resolveUploadedImage(...)`), el `.layout.yaml`, el `UIRequest`, las traducciones `en`/`es` y el test en Pest.

---

## 🔍 Capacidades Graduales (Desde Explorador Read-Only hasta CRUD Completo)

`usim:crud` adapta el código generado según las interfaces que implemente tu `Service` (**Principio de Segregación de Interfaces - ISP**):

| Interfaces implementadas en el `Service` | Resultado generado |
|---|---|
| `Listable` + `Detailable` | **Explorador Master-Detail de Solo Lectura** (`screen_readonly.php.stub`): sin `UIRequest`, sin botones *Nuevo/Guardar/Eliminar*, campos marcados `readonly`/`disabled`, y campos `image` renderizados solo con `Image` (sin `Uploader`). |
| `+ UpdatableDetail` | Activa edición directa en el panel central (`Guardar cambios` / `Restablecer`) + `Uploader` junto a `Image` + `UIRequest`. |
| `+ CreatableDetail` | Añade botón `+ Nuevo` en la cabecera del `left_panel` y CTA en el *Empty State*. |
| `+ DeletableDetail` | Añade botón contextual `Eliminar` en `slots.top_bar` con modal `ConfirmDialog` y retorno limpio al *Empty State*. |

> **Importante:** Para pantallas Master-Detail utiliza los contratos de `Idei\Usim\Contracts\MasterDetail\*` (`CreatableDetail`, `UpdatableDetail`, `DeletableDetail`) en lugar de `Idei\Usim\Contracts\ItemList\Creatable|Updatable`. Estos últimos están diseñados para edición rápida *inline* de una sola línea dentro del propio `ItemList`.

---

## 🏷️ Referencia de Atributos en el DTO y DSL de `--fields`

### Atributos PHP en DTOs (`Idei\Usim\Attributes\Crud\*`)

* `#[BelongsTo(RelatedService::class, searchable: true)]`: Relación `1:N`. Genera `sel_<prop>` (`Select`).
* `#[BelongsToMany(RelatedService::class, searchable: true, maxHeight: 240)]`: Relación `M:N`. Genera `lst_<prop>` (`ItemList` con `selection_mode: multiple`).
* `#[CrudField(type: 'image'|'textarea'|'email'|'number'|'password'|'checkbox'|'text', rules: '...', span: 1|2, readonly: false, ignore: false, storage: 'uploads/images', aspect: '1:1')]`: Ajusta widget, reglas de validación, ancho de columna en el grid central (`1` o `2`), modo solo lectura, directorio/aspecto de imágenes (`1:1` por defecto) o exclusión del formulario (`ignore: true`). *(Propiedades `string`/`?string` llamadas `image`, `photo`, `avatar`, `thumbnail`, `cover` o `picture` también se infieren automáticamente como `image`).*

### Sintaxis rápida de `--fields` (para `--with-stack`)

| Expresión | Tipo en DTO | Componente(s) generado(s) |
|---|---|---|
| `image:image` | `?string = null` (`#[CrudField(type: 'image')]`) | `Image` (con placeholder USIM) + `Uploader` (`max_files: 1`, `image/*`) |
| `name:string` | `string` | `Input` (`type: text`, `required`) |
| `contactEmail:email` | `string` | `Input` (`type: email`, regla `email`) |
| `notes:text?` | `?string = null` | `Textarea` (`span: 2`, `nullable`) |
| `stock:int` / `price:float` | `int` / `float` | `Input` (`type: number`, `integer`/`numeric`) |
| `active:bool` | `bool = true` | `Checkbox` |
| `categoryId:one(Catalog/CategoryService)` | `int\|string\|null = null` | `Select` (`#[BelongsTo]`, `required` sin `?`, `nullable` con `?`) |
| `tagIds:many(Catalog/TagService)` | `array = []` | `ItemList` múltiple (`#[BelongsToMany]`) |

---

## 🎨 Personalización de Stubs (`vendor:publish`)

Si tu equipo desea personalizar la estructura o estética de los archivos generados por `usim:crud`:

```bash
# Publicar únicamente los stubs de CRUD en stubs/usim/crud/
php artisan vendor:publish --tag=usim-crud-stubs

# O publicar todos los stubs de scaffolding (screen, request, crud) en stubs/usim/
php artisan vendor:publish --tag=usim-stubs
```

`BaseScaffoldCommand` resuelve cada `.stub` archivo por archivo buscando primero en `stubs/usim/crud/<archivo>.stub` y cayendo al paquete si no existe. Conserva en `stubs/usim/crud/` únicamente los archivos que hayas modificado para evitar *stub drift*, o usa `--package-stubs` cuando quieras forzar las plantillas originales.

---

## 🛠️ Opciones completas del comando

```bash
php artisan usim:crud [name]
  --service=          # Clase del Service existente (FQCN o relativa a App\Services)
  --with-stack=       # Genera DTO + RepositoryInterface + MockRepo + Service (json, session, memory)
  --fields=           # Campos del DTO al usar --with-stack (o override explícito)
  --layout=workbench  # Layout contenedor (workbench, default, main, none o FQCN)
  --visibility=       # Visibilidad de acceso (authenticated, public, guest)
  --no-i18n           # Omitir generación de traducciones en lang/
  --no-test           # Omitir generación del test funcional en Pest
  --package-stubs     # Ignorar overrides en stubs/usim/ y usar los stubs internos del paquete
  --discover          # Ejecutar php artisan usim:discover al finalizar
  --dry-run           # Previsualizar capacidades detectadas y rutas sin escribir archivos
  --interactive       # Forzar asistente interactivo guiado
  --force             # Sobrescribir archivos existentes
```
