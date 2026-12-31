# UI Builder - Tree Architecture

Sistema de construcción de interfaces de usuario basado en el **Patrón Composite** que permite crear UIs como estructuras de árbol con manipulación dinámica.

## 🚀 Quick Start

```php
use App\Services\UI\UI;
use App\Services\UI\Enums\LayoutType;

// Crear un contenedor
$screen = UI::container('my_screen')
    ->slot('canvas');

// Agregar elementos
$screen->add(
    UI::button('submit')
        ->label('Submit')
        ->action('submit_form')
        ->style('primary')
);

$screen->add(
    UI::label('info')
        ->text('Fill out the form')
        ->style('info')
);

// Serializar a JSON
$json = $screen->build();
```

## 📦 Componentes Disponibles

### Container
```php
UI::container('id')
    ->layout(LayoutType::VERTICAL) // VERTICAL, HORIZONTAL, GRID, FLEX, o ruta '.layout.yaml'
    ->layoutFile('form-demo.layout.yaml') // Carga layout declarativo YAML
    ->add($element)
    ->add($otherElement, slot: 'btn_reset') // Asignación explícita de slot al agregar
    ->addToSlot('btn_reset', $otherElement) // Helper directo a un slot por nombre o índice 1..N
    ->embed(ChildScreen::class, $params, slot: 'left_panel') // Embebe un Screen en un slot sin limpiar los demás
    ->embedToSlot('right_panel', OtherScreen::class, $params)
    ->build();
```

### Button
```php
UI::button('id')
    ->label('Click Me')
    ->action('my_action', ['param' => 'value'])
    ->icon('check')
    ->style('primary') // primary, success, danger, warning, default
    ->enabled(true)
    ->tooltip('Tooltip text')
    ->build();
```

### Label
```php
UI::label('id')
    ->text('Text content')
    ->style('default') // default, info, warning, error, success
    ->visible(true)
    ->build();
```

### Table
```php
UI::table('id')
    ->title('Table Title')
    ->addHeader('Column 1')
    ->addHeader('Column 2', 'col2', width: '200px')
    ->rows([
        ['Data 1', 'Data 2'],
        ['Data 3', 'Data 4']
    ])
    ->pagination(true)
    ->build();
```

> Para tablas dinámicas conectadas a servicios y bases de datos con paginación automática y ordenamiento, consulta la [Guía de TableModels (AbstractListingTableModel)](TABLE_MODELS_GUIDE.md).

### Image
```php
use Idei\Usim\Enums\Size;

UI::image('id')
    ->src('https://example.com/photo.jpg') // URL directa inicial (opcional)
    ->action('user_photo', ['user_id' => 42]) // Acción de Screen (Screen@getUserPhoto)
    ->alt('Foto de perfil')
    ->caption('Foto tomada en 2026')
    ->width(Size::px(400))
    ->height(Size::px(300))
    ->objectFit('cover') // contain, cover, fill, none, scale-down
    ->rounded() // O borderRadius('12px')
    ->shadow()
    ->lazy(true)
    ->autoFetch(true) // Solicita los datos al montarse automáticamente
    ->fallbackSrc('/images/placeholder.svg')
    ->build();
```

> **Obtención Dinámica de Datos (`GET /api/ui-data`)**: Los componentes que definen `->action(...)` para consulta consumen el canal `GET /api/ui-data`. En el frontend, el componente muestra automáticamente un estado de carga (`.ui-is-loading` con spinner) mientras se resuelve la petición, soportando imágenes binarias, SVG, URLs o datos JSON.

### ItemList
```php
use Idei\Usim\Enums\SelectionMode;

UI::itemList('movies_list') // Alias: UI::list('movies_list')
    ->label('Catálogo de Películas')
    ->selectionMode(SelectionMode::MULTIPLE) // O ->singleSelect(), ->multipleSelect(), ->noSelection()
    ->keepSelectedVisible(true)
    ->selectedFirst(true) // Opcional: ordena seleccionados al principio en vivo
    ->searchable(true, 'Buscar por título, director o género...')
    ->minSearchChars(0)
    ->debounce(250)
    ->action('getMovies', ['limit' => 25]) // Consulta asíncrona GET /api/ui-data (Screen@getMovies)
    ->crud(creatable: true, editable: true, deletable: true)
    ->onSelect('select_movie')
    ->onCreate('create_movie')
    ->onUpdate('update_movie')
    ->onDelete('delete_movie')
    ->onBulkDelete('bulk_delete_movies')
    ->maxHeight('420px')
    ->build();
```

> **Persistencia de selección y formularios**: `ItemList` sincroniza automáticamente inputs ocultos (`name="field[]"` en modo múltiple o `name="field"` en modo simple) para que cualquier `Button` recolecte los IDs seleccionados al enviar el formulario, y preserva visibles los ítems seleccionados aunque una búsqueda posterior en `/api/ui-data` ya no los incluya en los resultados filtrados. Con `->selectedFirst(true)` (`selected_first: true` en `.layout.yaml`), los ítems seleccionados se ordenan en vivo al principio conservando el orden relativo dentro de cada grupo.

> **Cableado automático por capacidades (`->service(...)`)**: En lugar de declarar handlers manuales (`action`, `onCreate`, `onUpdate`, `onDelete`, `onBulkDelete`) en la `Screen`, podés vincular un servicio con `->service(MyCatalogService::class)` que implemente `Listable`, `Creatable`, `Updatable`, `Deletable` y/o `BulkDeletable` (`Idei\Usim\Contracts\ItemList\*`). Opcionalmente agregá `->onServiceMutated('catalog_mutated')` para sincronizar resúmenes en la `Screen`. Ver [ITEM_LIST_SERVICE_WIRING.md](../../packages/idei/usim/docs/ITEM_LIST_SERVICE_WIRING.md).

### CardGrid & ItemCard
```php
use App\Services\Movie\MovieCardGridService;
use Idei\Usim\Enums\Style;

// Tarjeta individual estandarizada (reemplazo moderno de UI::card() deprecado):
UI::itemCard('welcome_card')
    ->eyebrow('Cuenta')
    ->title('Registro completado')
    ->description('Tu cuenta fue registrada correctamente.')
    ->badge('Pendiente', Style::INFO)
    ->style(Style::INFO)
    ->addAction('Ir al perfil', 'go_to_profile', icon: 'user', style: Style::PRIMARY, variant: 'solid');

// Grilla 2D responsive administrando hijos reales ItemCard con diffing nativo:
UI::cardGrid('movies_grid')
    ->title('Cartelera Destacada')
    ->service(MovieCardGridService::class) // Implementa CardListable (o Listable adaptado)
    ->searchable(true, 'Buscar por título, director o etiqueta...')
    ->debounce(250)
    ->sortOptions([
        ['field' => 'rating', 'label' => 'Puntaje IMDb'],
        ['field' => 'year', 'label' => 'Año'],
        ['field' => 'title', 'label' => 'Título'],
    ])
    ->defaultSort('rating', 'desc')
    ->addSelectFilter('genre', 'Género', ['sci-fi' => 'Ciencia Ficción', 'drama' => 'Drama'])
    ->addMultiSelectFilter('tags', 'Etiquetas', ['IMAX' => 'IMAX', '4K' => '4K'])
    ->addToggleFilter('featured', 'Solo destacadas')
    ->addChipsFilter('decade', 'Década', ['2010' => '2010s', '2020' => '2020s'])
    ->paginationMode('pages') // o 'load_more'
    ->perPage(12)
    ->minCardWidth('270px')
    ->maxColumns(3)
    ->cardLayout('vertical') // o 'horizontal'
    ->variant('elevated')    // 'elevated' | 'outlined' | 'flat'
    ->density('comfortable') // 'compact' | 'comfortable' | 'spacious'
    ->showLayoutToggle(true)
    ->onCardClick('view_movie');

// Mutación directa sobre el ItemCard montado (ComponentDiffer emite solo las claves modificadas):
$this->movies_grid->card($movieId)
    ?->badge('★ Favorita', Style::WARNING)
    ->footerText('En tu lista');
```

> **Guía y contrato técnico**: Ver [CARD_GRID_GUIDE.md](../../packages/idei/usim/docs/CARD_GRID_GUIDE.md) y [CARD_GRID_AI_REFERENCE.md](../../packages/idei/usim/docs/CARD_GRID_AI_REFERENCE.md).


## 🌳 Manipulación de Árbol

### Agregar Elementos
```php
$container = UI::container('parent')->getContainer();

// Agregar un elemento
$container->add(UI::button('btn1'));

// Agregar múltiples elementos
$container->addMany([
    UI::button('btn1'),
    UI::label('lbl1')
]);
```

### Remover Elementos
```php
// Remover (lanza excepción si no existe)
$container->remove('btn1:button');

// Remover (retorna true/false)
$removed = $container->tryRemove('btn1:button');
```

### Actualizar Elementos
```php
$container->update(
    'btn1:button',
    UI::button('btn1')->label('Updated Label')
);
```

### Buscar Elementos
```php
// Buscar recursivamente en todo el árbol
$element = $container->find('nested_button:button');

if ($element !== null) {
    // Hacer algo con el elemento
}

// Verificar si existe (solo hijos directos)
if ($container->has('btn1:button')) {
    // ...
}
```

### Otros Métodos
```php
// Obtener todos los hijos
$children = $container->getChildren();

// Contar hijos
$count = $container->count();

// Limpiar todos los hijos
$container->clear();
```

## 🏗️ Arquitectura

```
UIElement (interface)
├── UIComponent (abstract) - Elementos hoja
│   ├── Button
│   ├── Label
│   ├── Table
│   ├── Image
│   └── ItemList
└── Container (composite) - Contenedores
    └── Métodos: add, remove, update, find, etc.
```

## 📝 Ejemplos

### Ejemplo 1: UI Simple
```php
$ui = UI::container('simple')
    ->slot('canvas');

$ui->add(
    UI::button('submit')
        ->label('Submit')
        ->style('primary')
);

$ui->add(
    UI::label('info')
        ->text('Click to submit')
);

return $ui->build();
```

### Ejemplo 2: Contenedores Anidados
```php
$root = UI::container('root')->getContainer();

// Header
$header = new Container('header');
$header->layout(LayoutType::HORIZONTAL);
$header->add(UI::label('logo')->text('Logo'));
$header->add(UI::label('title')->text('Title'));

// Content
$content = new Container('content');
$content->add(UI::button('btn1')->label('Action 1'));
$content->add(UI::button('btn2')->label('Action 2'));

// Footer
$footer = new Container('footer');
$footer->add(UI::label('copyright')->text('© 2025'));

// Ensamblar
$root->add($header);
$root->add($content);
$root->add($footer);

return $root->toJson();
```

### Ejemplo 3: Tabla con Acciones
```php
$table = UI::table('games')
    ->title('My Games')
    ->addHeader('Name')
    ->addHeader('Status')
    ->addHeader('Actions', 'actions', width: '200px');

$rows = [];
foreach ($games as $game) {
    $actions = UI::container("actions_{$game['id']}")
        ->layout(LayoutType::HORIZONTAL);
    
    $actions->add(
        UI::button("play_{$game['id']}")
            ->label('Play')
            ->icon('play')
            ->action('play_game', ['game_id' => $game['id']])
    );
    
    $actions->add(
        UI::button("delete_{$game['id']}")
            ->label('Delete')
            ->icon('trash')
            ->action('delete_game', ['game_id' => $game['id']])
    );
    
    $rows[] = [
        $game['name'],
        $game['status'],
        $actions->build()
    ];
}

$table->rows($rows);
```

### Ejemplo 4: Modificación Dinámica
```php
$container = UI::container('dynamic')->getContainer();

// Agregar elementos
$container->add(UI::button('btn1')->label('Button 1'));
$container->add(UI::button('btn2')->label('Button 2'));

// Remover elemento
$container->remove('btn2:button');

// Actualizar elemento
$container->update(
    'btn1:button',
    UI::button('btn1')->label('Updated')->enabled(false)
);

// Buscar y modificar
$found = $container->find('btn1:button');
if ($found) {
    // Hacer algo con el elemento encontrado
}
```

## 🎯 Formato de IDs

Todos los elementos tienen IDs simples (sin tipo concatenado).
El tipo se especifica como un atributo separado en la configuración.

Ejemplos de IDs:
- `submit`
- `info`
- `games_table`
- `header`

El tipo está disponible en el atributo `type` de la configuración.

## 📤 Serialización

El método `toJson()` serializa recursivamente toda la estructura:

```php
$json = $container->toJson();

// Resultado:
[
    'container_id' => [
        'type' => 'container',
        'visible' => true,
        'layout' => 'vertical',
        'elements' => [
            'button_id' => [
                'type' => 'button',
                ...
            ],
            'label_id' => [
                'type' => 'label',
                ...
            ],
            'nested' => [
                'type' => 'container',
                'elements' => [
                    // Elementos anidados
                ]
            ]
        ]
    ]
]
```

## ✅ Testing

```php
use App\Services\UI\Components\Container;
use App\Services\UI\UI;

test('can manipulate UI tree', function () {
    $container = new Container('test');
    
    // Add
    $container->add(UI::button('btn1'));
    expect($container->count())->toBe(1);
    
    // Remove
    $container->remove('btn1:button');
    expect($container->count())->toBe(0);
    
    // Find
    $container->add(UI::button('btn2'));
    $found = $container->find('btn2:button');
    expect($found)->not->toBeNull();
});
```

## 📚 Documentación Completa

- [Arquitectura Completa](../../docs/ui-builder-tree-architecture.md)
- [Diagrama Visual](../../docs/ui-builder-architecture-diagram.md)
- [Resumen de Implementación](../../docs/IMPLEMENTATION_SUMMARY.md)
- [Ejemplos Prácticos](../../docs/examples/ui-builder-tree-example.php)

## 🔄 Migración desde Versión Antigua

### Antes (Array Concatenation)
```php
private function buildUI(): array
{
    $elements = [];
    $elements += UI::button('btn1')->build();
    $elements += UI::label('lbl1')->build();
    return $elements;
}
```

### Ahora (Tree Structure)
```php
private function buildUI($container): void
{
    $container->add(UI::button('btn1'));
    $container->add(UI::label('lbl1'));
}

// Uso:
$container = UI::container('ui');
$this->buildUI($container);
return $container->build();
```

## ⚡ Mejores Prácticas

1. **Usar `getContainer()`** cuando necesites manipulación avanzada:
   ```php
   $container = UI::container('id')->getContainer();
   ```

2. **No llamar `.build()` en elementos intermedios**:
   ```php
   // ❌ Mal
   $container->add(UI::button('btn')->build());
   
   // ✅ Bien
   $container->add(UI::button('btn'));
   ```

3. **Usar búsqueda recursiva** para elementos anidados:
   ```php
   $element = $root->find('deep_element:button');
   ```

4. **Aprovechar el encadenamiento fluido**:
   ```php
   $container
       ->add($element1)
       ->add($element2)
       ->add($element3);
   ```

## 🐛 Troubleshooting

**Problema**: Excepción "Element already exists"
```php
// Causa: Intentar agregar elemento con ID duplicado
$container->add(UI::button('btn1'));
$container->add(UI::button('btn1')); // ❌ Error

// Solución: Usar tryRemove o IDs únicos
$container->tryRemove('btn1:button');
$container->add(UI::button('btn1')); // ✅ Ok
```

**Problema**: Elemento no encontrado con `find()`
```php
// Usa el ID simple, sin el tipo
$found = $container->find('btn1'); // ✅ Correcto
$found = $container->find('btn1:button'); // ❌ Ya no se usa este formato
```

## 📞 Soporte

Para preguntas o problemas, consulta:
- Tests: `tests/Unit/Services/UI/UIContainerTest.php`
- Ejemplos: `docs/examples/ui-builder-tree-example.php`
- Documentación: `docs/ui-builder-tree-architecture.md`

---

**Versión**: 2.0 (Tree Architecture)  
**Última actualización**: Octubre 2025
