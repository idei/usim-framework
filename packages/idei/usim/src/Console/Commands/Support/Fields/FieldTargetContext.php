<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Fields;

/**
 * Resolved file & class topology for a USIM Screen / Master-Detail CRUD target.
 */
final readonly class FieldTargetContext
{
    /**
     * @param  array<string, string>  $screenLangPaths  locale => absolute path
     * @param  array<string, string>  $requestLangPaths  locale => absolute path
     */
    public function __construct(
        public string $screenName,
        public string $screenClass,
        public string $screenPath,
        public ?string $layoutYamlPath = null,
        public array $screenLangPaths = [],
        public array $requestLangPaths = [],
        public ?string $dtoClass = null,
        public ?string $dtoPath = null,
        public ?string $requestClass = null,
        public ?string $requestPath = null,
        public ?string $serviceClass = null,
        public ?string $servicePath = null,
        public ?string $repositoryClass = null,
        public ?string $repositoryPath = null,
        public ?string $modelClass = null,
        public ?string $modelPath = null,
        public ?string $modelTable = null,
    ) {}

    public function hasCrudStack(): bool
    {
        return $this->dtoPath !== null;
    }
}
