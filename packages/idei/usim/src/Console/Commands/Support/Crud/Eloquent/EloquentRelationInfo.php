<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

use Illuminate\Database\Eloquent\Model;

/**
 * Normalized metadata for a discovered Eloquent `BelongsTo` (1:N) or `BelongsToMany` (M:N) relation.
 */
final readonly class EloquentRelationInfo
{
    /**
     * @param  'belongs_to'|'belongs_to_many'  $kind
     * @param  class-string<Model>  $relatedModelFqcn
     */
    public function __construct(
        public string $kind,
        public string $methodName,
        public string $foreignKey,
        public string $relatedModelFqcn,
        public string $relatedTable,
        public string $relatedKeyName,
        public string $resolvedServiceFqcn,
        public bool $needsLookupService,
        public string $relatedLabelColumn,
    ) {}
}
