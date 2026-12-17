<?php

declare(strict_types=1);

namespace Idei\Usim\Support\LayoutLoader;

use Idei\Usim\Components\Container;
use Idei\Usim\Components\Timer;

/**
 * Mounts and configures an autonomous refresh Timer from a root `refresh:` YAML section.
 */
final class RefreshConfigApplier
{
    public function __construct(
        private readonly LayoutDefinitionParser $definitionParser,
    ) {}

    /**
     * @param  array<string, mixed>  $definition
     */
    public function apply(Container $container, array $definition): void
    {
        $config = $this->definitionParser->extractRefreshConfig($definition);
        if ($config === null) {
            return;
        }

        $timer = $this->findExistingTimer($container, $config['name'])
            ?? $this->createAndAttachTimer($container, $config['name']);

        $timer->action($config['action'])
            ->interval($config['interval'])
            ->repeat($config['repeat'])
            ->pauseWhenHidden($config['pause_when_hidden'])
            ->onFocus($config['on_focus'])
            ->topics($config['topics'])
            ->enabled($config['enabled'])
            ->immediate($config['immediate']);

        if ($config['parameters'] !== []) {
            $timer->parameters($config['parameters']);
        }
    }

    private function findExistingTimer(Container $container, string $name): ?Timer
    {
        foreach ($container->getChildren() as $child) {
            if ($child instanceof Timer && $child->getName() === $name) {
                return $child;
            }
        }

        return null;
    }

    private function createAndAttachTimer(Container $container, string $name): Timer
    {
        $timer = new Timer($name);
        $container->add($timer);

        return $timer;
    }
}
