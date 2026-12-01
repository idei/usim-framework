<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud\Eloquent;

use Idei\Usim\Contracts\ItemList\Listable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Throwable;

/**
 * Inspects an Eloquent model's declared `BelongsTo` (1:N) and `BelongsToMany` (M:N) methods
 * via PHP Reflection and resolves (or plans) a matching `Listable` Service for each target model.
 */
final class ModelRelationInspector
{
    public function __construct(
        private readonly ModelColumnSchemaReader $columnReader = new ModelColumnSchemaReader,
    ) {}

    /**
     * @return array{belongs_to: list<EloquentRelationInfo>, belongs_to_many: list<EloquentRelationInfo>}
     */
    public function inspect(Model $model, string $servicesSubNamespace = '', string $defaultServicesNamespace = 'App\\Services'): array
    {
        $belongsTo = [];
        $belongsToMany = [];

        $reflection = new ReflectionClass($model);
        $declaringClass = $reflection->getName();

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if (
                $method->isStatic()
                || $method->getDeclaringClass()->getName() !== $declaringClass
                || $method->getNumberOfRequiredParameters() > 0
                || str_starts_with($method->getName(), '__')
            ) {
                continue;
            }

            $relationKind = $this->detectRelationReturnKind($method);
            if ($relationKind === null) {
                continue;
            }

            $relationObj = $this->safeInvokeRelation($method, $model);
            if ($relationObj instanceof BelongsTo) {
                $related = $relationObj->getRelated();
                [$serviceFqcn, $needsLookup] = $this->resolveListableServiceForModel(
                    $related::class,
                    $servicesSubNamespace,
                    $defaultServicesNamespace,
                );

                $belongsTo[] = new EloquentRelationInfo(
                    kind: 'belongs_to',
                    methodName: $method->getName(),
                    foreignKey: $relationObj->getForeignKeyName(),
                    relatedModelFqcn: $related::class,
                    relatedTable: $related->getTable(),
                    relatedKeyName: $relationObj->getOwnerKeyName(),
                    resolvedServiceFqcn: $serviceFqcn,
                    needsLookupService: $needsLookup,
                    relatedLabelColumn: $this->columnReader->inferLabelColumn($related),
                );
            } elseif ($relationObj instanceof BelongsToMany) {
                $related = $relationObj->getRelated();
                [$serviceFqcn, $needsLookup] = $this->resolveListableServiceForModel(
                    $related::class,
                    $servicesSubNamespace,
                    $defaultServicesNamespace,
                );

                $belongsToMany[] = new EloquentRelationInfo(
                    kind: 'belongs_to_many',
                    methodName: $method->getName(),
                    foreignKey: Str::singular(Str::snake($method->getName())).'_ids',
                    relatedModelFqcn: $related::class,
                    relatedTable: $related->getTable(),
                    relatedKeyName: $relationObj->getRelatedKeyName(),
                    resolvedServiceFqcn: $serviceFqcn,
                    needsLookupService: $needsLookup,
                    relatedLabelColumn: $this->columnReader->inferLabelColumn($related),
                );
            }
        }

        return [
            'belongs_to' => $belongsTo,
            'belongs_to_many' => $belongsToMany,
        ];
    }

    /**
     * Resolve an existing `Listable` Service for the related model, or plan a thin `*LookupService`.
     *
     * @param  class-string<Model>  $relatedModelFqcn
     * @return array{0: string, 1: bool} [serviceFqcn, needsLookupService]
     */
    private function resolveListableServiceForModel(
        string $relatedModelFqcn,
        string $servicesSubNamespace,
        string $defaultServicesNamespace,
    ): array {
        $modelShort = class_basename($relatedModelFqcn);
        $baseNs = rtrim($defaultServicesNamespace, '\\');
        $scopedNs = $servicesSubNamespace !== '' ? $baseNs.'\\'.trim($servicesSubNamespace, '\\') : $baseNs;

        $candidates = array_values(array_unique([
            "{$scopedNs}\\{$modelShort}Service",
            "{$baseNs}\\{$modelShort}Service",
            "{$scopedNs}\\{$modelShort}LookupService",
            "{$baseNs}\\{$modelShort}LookupService",
        ]));

        foreach ($candidates as $candidate) {
            if (class_exists($candidate) && is_subclass_of($candidate, Listable::class)) {
                return [$candidate, false];
            }
        }

        return ["{$scopedNs}\\{$modelShort}LookupService", true];
    }

    /**
     * @return 'belongs_to'|'belongs_to_many'|null
     */
    private function detectRelationReturnKind(ReflectionMethod $method): ?string
    {
        $returnType = $method->getReturnType();
        if (! ($returnType instanceof ReflectionNamedType) || $returnType->isBuiltin()) {
            return null;
        }

        $typeName = $returnType->getName();
        if ($typeName === BelongsTo::class || is_subclass_of($typeName, BelongsTo::class)) {
            return 'belongs_to';
        }

        if ($typeName === BelongsToMany::class || is_subclass_of($typeName, BelongsToMany::class)) {
            return 'belongs_to_many';
        }

        return null;
    }

    private function safeInvokeRelation(ReflectionMethod $method, Model $model): mixed
    {
        try {
            return $method->invoke($model);
        } catch (Throwable) {
            return null;
        }
    }
}
