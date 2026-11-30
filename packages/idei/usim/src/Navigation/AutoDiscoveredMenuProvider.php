<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation;

use Idei\Usim\Navigation\Contracts\MenuProviderInterface;
use Idei\Usim\Navigation\Discovery\DiscoveredNavigationEntry;
use Idei\Usim\Navigation\Discovery\DiscoveredScreenItem;
use Idei\Usim\Navigation\Discovery\FolderNavigationOrganizer;
use Idei\Usim\Navigation\Discovery\ManifestScreenCandidateSource;
use Idei\Usim\Navigation\Discovery\ScreenCandidateSourceInterface;
use Idei\Usim\Navigation\Discovery\ScreenEligibilityPolicy;
use Idei\Usim\Navigation\Discovery\ScreenMenuMetaResolver;
use Idei\Usim\Screen;
use Idei\Usim\Support\Config\NavigationConfig;
use Idei\Usim\Support\UsimConfig;

/**
 * Automatic permission-aware MenuProvider for USIM navigation targets
 * (`MenuDropdown`, `NavTree`, `SidebarMenu`, and `SidebarSubmenuPanel`).
 *
 * Orchestrates candidate discovery, access/exclusion policy checks, i18n/icon
 * metadata resolution, and folder-based dropdown grouping without storing
 * mutable state across requests (Octane-safe).
 */
class AutoDiscoveredMenuProvider implements MenuProviderInterface
{
    public function __construct(
        private readonly ?ScreenCandidateSourceInterface $candidateSource = null,
        private readonly ?NavigationConfig $navigationConfig = null,
        private readonly ?ScreenEligibilityPolicy $eligibilityPolicy = null,
        private readonly ?ScreenMenuMetaResolver $metaResolver = null,
        private readonly ?FolderNavigationOrganizer $organizer = null,
    ) {}

    public function build(MenuBuilder $menu): void
    {
        /** @var UsimConfig $usimConfig */
        $usimConfig = app(UsimConfig::class);
        $config = $this->navigationConfig ?? $usimConfig->navigation;
        $screensNamespace = trim($usimConfig->screensNamespace, '\\');

        $alreadyRegistered = $menu->registeredScreenClasses();
        $candidates = $this->resolveCandidateSource()->discover($usimConfig);
        $eligibleItems = $this->resolveEligibleItems($candidates, $config, $screensNamespace, $alreadyRegistered);
        $entries = $this->resolveOrganizer()->organize($eligibleItems, $config, $screensNamespace);

        $this->appendEntries($menu, $entries);
    }

    /**
     * @param  list<class-string<Screen>>  $candidates
     * @param  list<class-string<Screen>>  $alreadyRegistered
     * @return list<DiscoveredScreenItem>
     */
    private function resolveEligibleItems(
        array $candidates,
        NavigationConfig $config,
        string $screensNamespace,
        array $alreadyRegistered
    ): array {
        $policy = $this->eligibilityPolicy ?? new ScreenEligibilityPolicy;
        $metaResolver = $this->metaResolver ?? new ScreenMenuMetaResolver;

        $items = [];
        foreach ($candidates as $screenClass) {
            if (! $policy->isEligible($screenClass, $config, $screensNamespace, $alreadyRegistered)) {
                continue;
            }

            $items[] = $metaResolver->resolve($screenClass, $config, $screensNamespace);
        }

        return $items;
    }

    /**
     * @param  list<DiscoveredNavigationEntry>  $entries
     */
    private function appendEntries(MenuBuilder $target, array $entries): void
    {
        foreach ($entries as $entry) {
            if ($entry->item !== null) {
                $target->screenShow(
                    screenClass: $entry->item->screenClass,
                    modal: $entry->item->modal,
                    label: $entry->item->label,
                    icon: $entry->item->icon,
                );

                continue;
            }

            if ($entry->group !== null) {
                $group = $entry->group;
                $target->submenu(
                    label: $group->label,
                    callback: function (MenuBuilder $sub) use ($group): void {
                        $this->appendEntries($sub, $group->children);
                    },
                    icon: $group->icon,
                    key: $group->key,
                );
            }
        }
    }

    private function resolveCandidateSource(): ScreenCandidateSourceInterface
    {
        if ($this->candidateSource !== null) {
            return $this->candidateSource;
        }

        if (app()->bound(ScreenCandidateSourceInterface::class)) {
            /** @var ScreenCandidateSourceInterface $resolved */
            $resolved = app(ScreenCandidateSourceInterface::class);

            return $resolved;
        }

        return new ManifestScreenCandidateSource;
    }

    private function resolveOrganizer(): FolderNavigationOrganizer
    {
        return $this->organizer ?? new FolderNavigationOrganizer;
    }
}
