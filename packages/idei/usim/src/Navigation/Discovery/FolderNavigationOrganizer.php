<?php

declare(strict_types=1);

namespace Idei\Usim\Navigation\Discovery;

use Idei\Usim\Support\Config\NavigationConfig;

/**
 * Organizes discovered Screen items into a sorted hierarchy of root entries and folder groups.
 */
final readonly class FolderNavigationOrganizer
{
    public function __construct(
        private MenuGroupResolver $groupResolver = new MenuGroupResolver,
    ) {}

    /**
     * @param  list<DiscoveredScreenItem>  $items
     * @return list<DiscoveredNavigationEntry>
     */
    public function organize(
        array $items,
        NavigationConfig $config,
        string $screensNamespace
    ): array {
        return $this->buildLevel($items, '', [], $config, $screensNamespace);
    }

    /**
     * @param  list<DiscoveredScreenItem>  $items
     * @param  list<string>  $explicitItemOrder
     * @return list<DiscoveredNavigationEntry>
     */
    private function buildLevel(
        array $items,
        string $parentFolder,
        array $explicitItemOrder,
        NavigationConfig $config,
        string $screensNamespace
    ): array {
        [$directItems, $folderBuckets] = $this->partitionItems($items, $parentFolder);
        $entries = $this->buildDirectItemEntries($directItems, $explicitItemOrder, $screensNamespace);

        foreach ($folderBuckets as $folderPath => $bucketItems) {
            foreach ($this->resolveBucketEntries($folderPath, $bucketItems, $config, $screensNamespace) as $entry) {
                $entries[] = $entry;
            }
        }

        return $this->sortEntries($entries);
    }

    /**
     * @param  list<DiscoveredScreenItem>  $items
     * @return array{0: list<DiscoveredScreenItem>, 1: array<string, list<DiscoveredScreenItem>>}
     */
    private function partitionItems(array $items, string $parentFolder): array
    {
        $direct = [];
        $buckets = [];
        $prefix = $parentFolder === '' ? '' : $parentFolder.'/';

        foreach ($items as $item) {
            $groupPath = $item->groupPath ?? '';
            if ($groupPath === $parentFolder) {
                $direct[] = $item;

                continue;
            }

            $remainder = $prefix !== '' && str_starts_with($groupPath, $prefix)
                ? substr($groupPath, strlen($prefix))
                : $groupPath;

            $firstSegment = explode('/', $remainder)[0];
            $nextFolder = $prefix.$firstSegment;
            $buckets[$nextFolder][] = $item;
        }

        return [$direct, $buckets];
    }

    /**
     * @param  list<DiscoveredScreenItem>  $items
     * @param  list<string>  $explicitItemOrder
     * @return list<DiscoveredNavigationEntry>
     */
    private function buildDirectItemEntries(
        array $items,
        array $explicitItemOrder,
        string $screensNamespace
    ): array {
        $entries = [];

        foreach ($items as $item) {
            $explicitPos = $this->findExplicitPosition($item->screenClass, $explicitItemOrder, $screensNamespace);
            $orderOverride = $explicitPos !== null ? ($explicitPos - 100000) : null;
            $entries[] = DiscoveredNavigationEntry::forItem($item, $orderOverride);
        }

        return $entries;
    }

    /**
     * @param  list<DiscoveredScreenItem>  $bucketItems
     * @return list<DiscoveredNavigationEntry>
     */
    private function resolveBucketEntries(
        string $folderPath,
        array $bucketItems,
        NavigationConfig $config,
        string $screensNamespace
    ): array {
        if (! $this->groupResolver->isFolderEnabled($folderPath, $config)) {
            return [];
        }

        $meta = $this->groupResolver->resolve($folderPath, $config);
        $children = $this->buildLevel($bucketItems, $folderPath, $meta['items_order'], $config, $screensNamespace);

        if ($children === []) {
            return [];
        }

        if ($meta['flatten'] || $this->shouldCollapseSingle($meta['collapse_single'], $children)) {
            return $children;
        }

        $group = new DiscoveredMenuGroup(
            key: $meta['key'],
            folderPath: $folderPath,
            label: $meta['label'],
            icon: $meta['icon'],
            order: $meta['order'],
            children: $children,
        );

        return [DiscoveredNavigationEntry::forGroup($group)];
    }

    /**
     * @param  list<DiscoveredNavigationEntry>  $children
     */
    private function shouldCollapseSingle(bool $collapseSingle, array $children): bool
    {
        return $collapseSingle && \count($children) === 1 && $children[0]->item !== null;
    }

    /**
     * @param  list<string>  $explicitItemOrder
     */
    private function findExplicitPosition(
        string $screenClass,
        array $explicitItemOrder,
        string $screensNamespace
    ): ?int {
        if ($explicitItemOrder === []) {
            return null;
        }

        $fqcnLower = strtolower(ltrim($screenClass, '\\'));
        $relativeLower = strtolower(NavigationConfig::extractRelativePath($screenClass, $screensNamespace));

        foreach ($explicitItemOrder as $index => $target) {
            $normalizedTarget = strtolower(trim($target, '\\/'));
            if ($normalizedTarget === $fqcnLower || $normalizedTarget === $relativeLower) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  list<DiscoveredNavigationEntry>  $entries
     * @return list<DiscoveredNavigationEntry>
     */
    private function sortEntries(array $entries): array
    {
        usort(
            $entries,
            static fn (DiscoveredNavigationEntry $a, DiscoveredNavigationEntry $b): int => ($a->order <=> $b->order)
                ?: strcasecmp($a->sortLabel, $b->sortLabel)
        );

        return $entries;
    }
}
