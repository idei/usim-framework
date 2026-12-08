<?php

declare(strict_types=1);

namespace Idei\Usim\Attributes\Crud;

use Attribute;

/**
 * Optional UI & validation metadata for a DTO property inspected by `usim:crud`.
 */
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final readonly class CrudField
{
    /**
     * @param  string|null  $type  Explicit widget type override (e.g. 'text', 'email', 'number', 'password', 'url', 'tel', 'date', 'datetime', 'time', 'color', 'textarea', 'richtext', 'label', 'checkbox', 'image', 'enum', or a custom registered widget name)
     * @param  string|null  $rules  Explicit Laravel validation rule string override
     * @param  int|null  $span  Grid column span override in the detail form (1 or 2)
     * @param  bool  $readonly  Whether the generated component is read-only / display-only
     * @param  bool  $ignore  Exclude this property from scaffolded form inputs
     * @param  string  $storage  Relative storage directory for `image` fields (default: `uploads/images`)
     * @param  string|null  $aspect  Optional aspect ratio for `image` fields and cropper (e.g. `'1:1'`, `'16:9'`, or `null` for unconstrained)
     * @param  string|null  $toolbar  Toolbar preset for `richtext` fields ('basic' | 'standard' | 'full')
     * @param  string|null  $variant  Visual variant for `label` fields ('text' | 'badge' | 'chip' | 'tag' | 'pill')
     * @param  string|null  $style  Visual style for `label` fields ('default' | 'primary' | 'secondary' | 'success' | 'warning' | 'danger' | 'info')
     * @param  class-string<\BackedEnum>|null  $enum  BackedEnum class for `enum` select fields
     * @param  bool|null  $inList  Controls visibility in master listings (`panel`/`grid`/`table`): `null` = auto heuristic, `true` = always include, `false` = exclude from list while keeping in detail form
     */
    public function __construct(
        public ?string $type = null,
        public ?string $rules = null,
        public ?int $span = null,
        public bool $readonly = false,
        public bool $ignore = false,
        public string $storage = 'uploads/images',
        public ?string $aspect = null,
        public ?string $toolbar = null,
        public ?string $variant = null,
        public ?string $style = null,
        public ?string $enum = null,
        public ?bool $inList = null,
    ) {}
}
