<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

use Idei\Usim\Console\Commands\Support\Crud\CrudFieldDescriptor;
use Illuminate\Database\Eloquent\Model;

/**
 * Complete inspection result for an Eloquent Model feeding `usim:crud --model` and `usim:dto --model`.
 */
final readonly class EloquentInspectionResult
{
    /**
     * @param  class-string<Model>  $modelFqcn
     * @param  list<CrudFieldDescriptor>  $fields
     * @param  list<EloquentRelationInfo>  $belongsToRelations
     * @param  list<EloquentRelationInfo>  $belongsToManyRelations
     */
    public function __construct(
        public string $modelFqcn,
        public string $table,
        public string $primaryKey,
        public array $fields,
        public array $belongsToRelations = [],
        public array $belongsToManyRelations = [],
    ) {}

    /**
     * Unique related models that require an auto-generated `Listable` lookup service.
     *
     * @return list<EloquentRelationInfo>
     */
    public function missingLookupServices(): array
    {
        $unique = [];
        foreach (array_merge($this->belongsToRelations, $this->belongsToManyRelations) as $relation) {
            if ($relation->needsLookupService && ! isset($unique[$relation->resolvedServiceFqcn])) {
                $unique[$relation->resolvedServiceFqcn] = $relation;
            }
        }

        return array_values($unique);
    }
}
