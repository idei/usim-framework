<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\CardGrid;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Image;
use Idei\Usim\Components\Input;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\RichText;
use Idei\Usim\Components\Select;
use Idei\Usim\Components\Table;
use Idei\Usim\Components\Textarea;
use Idei\Usim\Components\Uploader;
use Idei\Usim\Contracts\UIElement;

/**
 * Authoritative metadata catalog of draggable USIM components, prefixes,
 * default YAML properties, and contextual Property Inspector schemas.
 */
final class DesignComponentPalette
{
    /**
     * @return list<array{
     *     type: string,
     *     category: string,
     *     label: string,
     *     icon: string,
     *     name_prefix: string,
     *     is_container: bool,
     *     is_input: bool,
     *     component_class: class-string<UIElement>,
     *     default_props: array<string, mixed>,
     *     default_grid: ?array<string, mixed>,
     *     inspector: list<array<string, mixed>>
     * }>
     */
    public function all(): array
    {
        return [
            [
                'type' => 'container',
                'category' => 'layout',
                'label' => 'Container (Card)',
                'icon' => '□',
                'name_prefix' => 'cnt_',
                'is_container' => true,
                'is_input' => false,
                'component_class' => Container::class,
                'default_props' => [
                    'appearance' => 'card',
                    'padding' => 'm',
                ],
                'default_grid' => [
                    'cols' => ['1fr'],
                    'gap' => 'm',
                ],
                'inspector' => $this->containerInspectorFields(),
            ],
            [
                'type' => 'grid_row',
                'category' => 'layout',
                'label' => '2-Column Row',
                'icon' => '⊞',
                'name_prefix' => 'cnt_row_',
                'is_container' => true,
                'is_input' => false,
                'component_class' => Container::class,
                'default_props' => [
                    'appearance' => 'plain',
                    'padding' => 'none',
                ],
                'default_grid' => [
                    'cols' => ['1fr', '1fr'],
                    'gap' => 'm',
                ],
                'inspector' => $this->containerInspectorFields(),
            ],
            [
                'type' => 'input',
                'category' => 'forms',
                'label' => 'Text Input',
                'icon' => '⌨',
                'name_prefix' => 'input_',
                'is_container' => false,
                'is_input' => true,
                'component_class' => Input::class,
                'default_props' => [
                    'label' => 'New field',
                    'placeholder' => 'Enter value...',
                    'type' => 'text',
                    'width' => 'full',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'label', 'label' => 'Label', 'control' => 'text'],
                    ['key' => 'placeholder', 'label' => 'Placeholder', 'control' => 'text'],
                    ['key' => 'type', 'label' => 'Input Type', 'control' => 'select', 'options' => ['text', 'email', 'password', 'number', 'date', 'tel', 'url']],
                    ['key' => 'help_text', 'label' => 'Help Text', 'control' => 'text'],
                    ['key' => 'autocomplete', 'label' => 'Autocomplete', 'control' => 'text'],
                    ['key' => 'required', 'label' => 'Required', 'control' => 'boolean'],
                    ['key' => 'readonly', 'label' => 'Read-only', 'control' => 'boolean'],
                    ['key' => 'verify', 'label' => 'Inline Verify', 'control' => 'boolean'],
                ],
            ],
            [
                'type' => 'textarea',
                'category' => 'forms',
                'label' => 'Textarea',
                'icon' => '▤',
                'name_prefix' => 'txt_',
                'is_container' => false,
                'is_input' => true,
                'component_class' => Textarea::class,
                'default_props' => [
                    'label' => 'Notes',
                    'placeholder' => 'Write details...',
                    'rows' => 4,
                    'width' => 'full',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'label', 'label' => 'Label', 'control' => 'text'],
                    ['key' => 'placeholder', 'label' => 'Placeholder', 'control' => 'text'],
                    ['key' => 'rows', 'label' => 'Rows', 'control' => 'number'],
                    ['key' => 'max_length', 'label' => 'Max Length', 'control' => 'number'],
                    ['key' => 'required', 'label' => 'Required', 'control' => 'boolean'],
                    ['key' => 'readonly', 'label' => 'Read-only', 'control' => 'boolean'],
                ],
            ],
            [
                'type' => 'select',
                'category' => 'forms',
                'label' => 'Select',
                'icon' => '▾',
                'name_prefix' => 'sel_',
                'is_container' => false,
                'is_input' => true,
                'component_class' => Select::class,
                'default_props' => [
                    'label' => 'Select option',
                    'placeholder' => 'Choose...',
                    'width' => 'full',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'label', 'label' => 'Label', 'control' => 'text'],
                    ['key' => 'placeholder', 'label' => 'Placeholder', 'control' => 'text'],
                    ['key' => 'required', 'label' => 'Required', 'control' => 'boolean'],
                    ['key' => 'multiple', 'label' => 'Multiple', 'control' => 'boolean'],
                    ['key' => 'searchable', 'label' => 'Searchable', 'control' => 'boolean'],
                ],
            ],
            [
                'type' => 'checkbox',
                'category' => 'forms',
                'label' => 'Checkbox',
                'icon' => '☑',
                'name_prefix' => 'chk_',
                'is_container' => false,
                'is_input' => true,
                'component_class' => Checkbox::class,
                'default_props' => [
                    'label' => 'Enable option',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'label', 'label' => 'Label', 'control' => 'text'],
                    ['key' => 'layout', 'label' => 'Group Layout', 'control' => 'select', 'options' => ['vertical', 'horizontal']],
                    ['key' => 'required', 'label' => 'Required', 'control' => 'boolean'],
                ],
            ],
            [
                'type' => 'rich_text',
                'category' => 'forms',
                'label' => 'Rich Text',
                'icon' => '¶',
                'name_prefix' => 'rte_',
                'is_container' => false,
                'is_input' => true,
                'component_class' => RichText::class,
                'default_props' => [
                    'label' => 'Content',
                    'width' => 'full',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'label', 'label' => 'Label', 'control' => 'text'],
                    ['key' => 'placeholder', 'label' => 'Placeholder', 'control' => 'text'],
                    ['key' => 'min_height', 'label' => 'Min Height', 'control' => 'text'],
                    ['key' => 'max_height', 'label' => 'Max Height', 'control' => 'text'],
                    ['key' => 'required', 'label' => 'Required', 'control' => 'boolean'],
                ],
            ],
            [
                'type' => 'uploader',
                'category' => 'forms',
                'label' => 'Uploader',
                'icon' => '⬆',
                'name_prefix' => 'upl_',
                'is_container' => false,
                'is_input' => true,
                'component_class' => Uploader::class,
                'default_props' => [
                    'label' => 'Image',
                    'storage' => 'uploads/images',
                    'max_files' => 1,
                    'multiple' => false,
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'label', 'label' => 'Label', 'control' => 'text'],
                    ['key' => 'storage', 'label' => 'Storage Path', 'control' => 'text'],
                    ['key' => 'aspect', 'label' => 'Aspect Ratio', 'control' => 'text'],
                    ['key' => 'minimized', 'label' => 'Minimized', 'control' => 'boolean'],
                    ['key' => 'multiple', 'label' => 'Multiple', 'control' => 'boolean'],
                    ['key' => 'max_files', 'label' => 'Max Files', 'control' => 'number'],
                ],
            ],
            [
                'type' => 'button',
                'category' => 'actions',
                'label' => 'Button',
                'icon' => '▣',
                'name_prefix' => 'btn_',
                'is_container' => false,
                'is_input' => false,
                'component_class' => Button::class,
                'default_props' => [
                    'label' => 'Action',
                    'style' => 'primary',
                    'action' => 'handle_action',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'label', 'label' => 'Label', 'control' => 'text'],
                    ['key' => 'action', 'label' => 'Action Name', 'control' => 'text'],
                    ['key' => 'style', 'label' => 'Style', 'control' => 'select', 'options' => ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'link']],
                    ['key' => 'variant', 'label' => 'Variant', 'control' => 'select', 'options' => ['', 'solid', 'outline', 'ghost']],
                    ['key' => 'size', 'label' => 'Size', 'control' => 'select', 'options' => ['', 'xs', 'small', 'medium', 'large', 'xl']],
                    ['key' => 'icon', 'label' => 'Icon', 'control' => 'text'],
                    ['key' => 'tooltip', 'label' => 'Tooltip', 'control' => 'text'],
                ],
            ],
            [
                'type' => 'new_label',
                'category' => 'display',
                'label' => 'Label / Heading',
                'icon' => 'T',
                'name_prefix' => 'lbl_',
                'is_container' => false,
                'is_input' => false,
                'component_class' => NewLabel::class,
                'default_props' => [
                    'text' => 'Section heading',
                    'size' => 'large',
                    'font_weight' => 'bold',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'text', 'label' => 'Text', 'control' => 'text'],
                    ['key' => 'size', 'label' => 'Size', 'control' => 'select', 'options' => ['', 'xs', 'small', 'medium', 'large', 'xl', '2xl']],
                    ['key' => 'font_weight', 'label' => 'Font Weight', 'control' => 'select', 'options' => ['', 'normal', 'medium', 'semibold', 'bold']],
                    ['key' => 'style', 'label' => 'Style', 'control' => 'select', 'options' => ['', 'default', 'primary', 'secondary', 'success', 'warning', 'danger', 'info']],
                    ['key' => 'variant', 'label' => 'Variant', 'control' => 'select', 'options' => ['', 'plain', 'badge']],
                    ['key' => 'text_align', 'label' => 'Text Align', 'control' => 'select', 'options' => ['', 'left', 'center', 'right']],
                ],
            ],
            [
                'type' => 'image',
                'category' => 'display',
                'label' => 'Image',
                'icon' => '🖼',
                'name_prefix' => 'img_',
                'is_container' => false,
                'is_input' => false,
                'component_class' => Image::class,
                'default_props' => [
                    'width' => '64px',
                    'height' => '64px',
                    'rounded' => '8px',
                    'object_fit' => 'cover',
                    'border' => true,
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'src', 'label' => 'Image Src / URL', 'control' => 'image_src'],
                    ['key' => 'storage', 'label' => 'Storage Directory', 'control' => 'text'],
                    ['key' => 'alt', 'label' => 'Alt Text', 'control' => 'text'],
                    ['key' => 'height', 'label' => 'Height', 'control' => 'text'],
                    ['key' => 'rounded', 'label' => 'Border Radius', 'control' => 'text'],
                    ['key' => 'object_fit', 'label' => 'Object Fit', 'control' => 'select', 'options' => ['cover', 'contain', 'scale-down']],
                    ['key' => 'border', 'label' => 'Border', 'control' => 'boolean'],
                ],
            ],
            [
                'type' => 'item_list',
                'category' => 'collections',
                'label' => 'Item List',
                'icon' => '☰',
                'name_prefix' => 'lst_',
                'is_container' => false,
                'is_input' => false,
                'component_class' => ItemList::class,
                'default_props' => [
                    'searchable' => true,
                    'selection_mode' => 'single',
                    'variant' => 'plain',
                    'max_height' => 420,
                    'on_select' => 'item_selected',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'title', 'label' => 'Title', 'control' => 'text'],
                    ['key' => 'service', 'label' => 'Service FQCN', 'control' => 'text'],
                    ['key' => 'selection_mode', 'label' => 'Selection Mode', 'control' => 'select', 'options' => ['single', 'multiple', 'none']],
                    ['key' => 'variant', 'label' => 'Variant', 'control' => 'select', 'options' => ['outlined', 'card', 'plain']],
                    ['key' => 'max_height', 'label' => 'Max Height', 'control' => 'text'],
                    ['key' => 'searchable', 'label' => 'Searchable', 'control' => 'boolean'],
                    ['key' => 'selected_first', 'label' => 'Selected First', 'control' => 'boolean'],
                    ['key' => 'on_select', 'label' => 'On Select Action', 'control' => 'text'],
                ],
            ],
            [
                'type' => 'table',
                'category' => 'collections',
                'label' => 'Table',
                'icon' => '▤',
                'name_prefix' => 'tbl_',
                'is_container' => false,
                'is_input' => false,
                'component_class' => Table::class,
                'default_props' => [
                    'width' => 'full',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'title', 'label' => 'Title', 'control' => 'text'],
                    ['key' => 'on_row_click', 'label' => 'Row Click Action', 'control' => 'text'],
                ],
            ],
            [
                'type' => 'card_grid',
                'category' => 'collections',
                'label' => 'Card Grid',
                'icon' => '▦',
                'name_prefix' => 'grd_',
                'is_container' => false,
                'is_input' => false,
                'component_class' => CardGrid::class,
                'default_props' => [
                    'width' => 'full',
                    'on_card_click' => 'item_selected',
                ],
                'default_grid' => null,
                'inspector' => [
                    ['key' => 'title', 'label' => 'Title', 'control' => 'text'],
                    ['key' => 'service', 'label' => 'Service FQCN', 'control' => 'text'],
                    ['key' => 'on_card_click', 'label' => 'Card Click Action', 'control' => 'text'],
                ],
            ],
        ];
    }

    /**
     * Resolve component PHP class for a given palette type or inferred type string.
     *
     * @return class-string<UIElement>|null
     */
    public function componentClassForType(string $type): ?string
    {
        foreach ($this->all() as $entry) {
            if ($entry['type'] === $type) {
                return $entry['component_class'];
            }
        }

        return null;
    }

    /**
     * Determine whether a palette type represents a form input bound to UIRequest validation.
     */
    public function isInputType(string $type): bool
    {
        foreach ($this->all() as $entry) {
            if ($entry['type'] === $type) {
                return $entry['is_input'];
            }
        }

        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function containerInspectorFields(): array
    {
        return [
            ['key' => 'appearance', 'label' => 'Appearance', 'control' => 'select', 'options' => ['plain', 'subtle', 'card', 'elevated', 'highlight', 'contrast']],
            ['key' => 'padding', 'label' => 'Padding', 'control' => 'select', 'options' => ['', 'none', 'xs', 's', 'm', 'l', 'xl']],
            ['key' => 'max_width', 'label' => 'Max Width', 'control' => 'text'],
            ['key' => 'center_horizontal', 'label' => 'Center Horizontal', 'control' => 'boolean'],
            ['key' => 'custom_class', 'label' => 'Custom CSS Class', 'control' => 'text'],
        ];
    }
}
