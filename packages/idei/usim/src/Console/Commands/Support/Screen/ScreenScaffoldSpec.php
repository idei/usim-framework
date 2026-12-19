<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Screen;

use Illuminate\Support\Str;

/**
 * Fully validated and resolved blueprint for generating a USIM Screen and its companion files.
 */
readonly class ScreenScaffoldSpec
{
    /**
     * @param  list<string>  $slots
     * @param  list<string>  $topics
     */
    public function __construct(
        public string $namespace,
        public string $className,
        public string $subPath,
        public string $filePath,
        public string $yamlPath,
        public string $humanName,
        public string $langKey,
        public string $relativeLangPath,
        public string $type,
        public LayoutDeclaration $layout,
        public string $visibilityEnum,
        public array $slots,
        public bool $i18n,
        public bool $imperative,
        public bool $force,
        public bool $withTest,
        public bool $withRequest,
        public bool $runDiscover,
        public bool $refresh = false,
        public ?int $pollSeconds = null,
        public bool $onFocus = false,
        public array $topics = [],
        public bool $jobs = false,
    ) {}

    public function fqcn(): string
    {
        return $this->namespace.'\\'.$this->className;
    }

    public function yamlFileName(): string
    {
        return Str::kebab($this->className).'.layout.yaml';
    }

    public function previewRoutePath(): string
    {
        $segments = array_values(array_filter(explode('/', $this->subPath)));
        $segments[] = $this->className;

        return '/'.implode('/', array_map(static fn (string $seg): string => Str::kebab($seg), $segments));
    }

    public function testFilePath(string $featureTestsBasePath): string
    {
        $testSubPath = $this->subPath !== '' ? $this->subPath.'/' : '';

        return rtrim($featureTestsBasePath, '/\\').'/'.$testSubPath.$this->className.'ScreenTest.php';
    }
}
