<?php

declare(strict_types=1);

namespace Idei\Usim\Console\Commands\Support\Crud;

use Idei\Usim\Design\Map\DesignMapStore;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Symfony\Component\Finder\Finder;

/**
 * Normalizes, validates, discovers, and synchronizes USIM Domains / Folders
 * between `php artisan usim:crud` and the Architecture Map (`usim-map.yaml`).
 */
final class CrudDomainResolver
{
    /** @var list<string> */
    private const SCAN_SUBDIRS = [
        'UI/Screens',
        'Services',
        'DTOs',
        'Models',
        'Repositories',
        'Enums',
    ];

    /** @var list<string> */
    private const IGNORED_SEGMENTS = [
        'concerns',
        'testing',
        'traits',
        'contracts',
    ];

    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?DesignMapStore $mapStore = null,
        private readonly ?string $appDir = null,
    ) {}

    /**
     * Normalize a raw domain string (e.g. `catalog`, `sales/b2b_ops`) into slash-separated StudlyCase segments.
     */
    public function normalizeDomain(string $rawDomain): string
    {
        $trimmed = trim(str_replace('\\', '/', trim($rawDomain)), '/');
        if ($trimmed === '') {
            throw new InvalidArgumentException('Domain name cannot be empty.');
        }

        $segments = explode('/', $trimmed);
        $normalizedSegments = [];

        foreach ($segments as $segment) {
            $piece = trim($segment);
            if ($piece === '' || preg_match('/^[A-Za-z][A-Za-z0-9_\s-]*$/', $piece) !== 1) {
                throw new InvalidArgumentException(
                    "Invalid domain '{$rawDomain}'. Use StudlyCase segments separated by '/' (e.g. Catalog or Sales/B2b)."
                );
            }

            $studly = Str::studly(str_replace(['-', ' '], '_', $piece));
            if ($studly === '' || preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $studly) !== 1) {
                throw new InvalidArgumentException(
                    "Invalid domain '{$rawDomain}'. Use StudlyCase segments separated by '/' (e.g. Catalog or Sales/B2b)."
                );
            }

            $normalizedSegments[] = $studly;
        }

        return implode('/', $normalizedSegments);
    }

    /**
     * Resolve final screen path (`<Domain>/<Screen>` or `<Screen>`) and canonical domain from CLI inputs.
     *
     * @return array{name: string, domain: ?string, screenLeaf: string}
     */
    public function resolveScreenAndDomain(string $rawName, ?string $rawDomain, bool $requireDomain): array
    {
        $trimmedName = trim(str_replace('\\', '/', trim($rawName)), '/');
        if ($trimmedName === '') {
            throw new InvalidArgumentException('Screen name cannot be empty.');
        }

        $parts = array_values(array_filter(explode('/', $trimmedName), static fn (string $s): bool => trim($s) !== ''));
        $leaf = (string) array_pop($parts);
        $namePrefix = $parts !== [] ? implode('/', $parts) : null;

        $domainOption = $rawDomain !== null && trim($rawDomain) !== '' ? trim($rawDomain) : null;

        if ($domainOption !== null) {
            $normalizedDomain = $this->normalizeDomain($domainOption);

            if ($namePrefix !== null) {
                $normalizedPrefix = $this->normalizeDomain($namePrefix);
                if (strtolower($normalizedPrefix) !== strtolower($normalizedDomain)) {
                    throw new InvalidArgumentException(
                        "Conflicting domain: screen name '{$rawName}' uses '{$normalizedPrefix}', while --domain specifies '{$normalizedDomain}'."
                    );
                }
            }

            return [
                'name' => "{$normalizedDomain}/{$leaf}",
                'domain' => $normalizedDomain,
                'screenLeaf' => $leaf,
            ];
        }

        if ($namePrefix !== null) {
            $normalizedPrefix = $this->normalizeDomain($namePrefix);

            return [
                'name' => "{$normalizedPrefix}/{$leaf}",
                'domain' => $normalizedPrefix,
                'screenLeaf' => $leaf,
            ];
        }

        if ($requireDomain) {
            throw new InvalidArgumentException(
                "A domain is required when scaffolding a new stack (--with-stack). Pass --domain=<Domain> (e.g. --domain=Catalog) or prefix the screen name (e.g. Catalog/{$leaf})."
            );
        }

        return [
            'name' => $leaf,
            'domain' => null,
            'screenLeaf' => $leaf,
        ];
    }

    /**
     * Check whether a domain belongs to the internal `Testing` namespace (excluded from `usim-map.yaml`).
     */
    public function isTestingDomain(?string $domain): bool
    {
        if ($domain === null || trim($domain) === '') {
            return false;
        }

        $lower = strtolower(trim(str_replace('\\', '/', $domain), '/'));

        return $lower === 'testing' || str_starts_with($lower, 'testing/');
    }

    /**
     * Discover all known domains from `usim-map.yaml` and existing `app/` subdirectories.
     *
     * @return list<string>
     */
    public function discoverDomains(): array
    {
        $seen = [];
        $domains = [];

        $upsert = static function (string $folder) use (&$seen, &$domains): void {
            $clean = DesignMapStore::normalizeFolder($folder);
            if ($clean === null) {
                return;
            }
            $firstSegment = strtolower(explode('/', $clean)[0]);
            if (in_array($firstSegment, self::IGNORED_SEGMENTS, true)) {
                return;
            }
            $key = strtolower($clean);
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;
            $domains[] = $clean;
        };

        foreach ($this->resolveMapStore()->load()['folders'] as $declared) {
            $upsert($declared);
        }

        $baseAppDir = rtrim($this->appDir ?? app_path(), '/\\');
        foreach (self::SCAN_SUBDIRS as $subDir) {
            $dirPath = $baseAppDir.'/'.$subDir;
            if (! $this->filesystem->isDirectory($dirPath)) {
                continue;
            }

            $finder = (new Finder)->directories()->in($dirPath)->depth('<= 2');
            foreach ($finder as $dir) {
                $rel = str_replace('\\', '/', $dir->getRelativePathname());
                $upsert($rel);
            }
        }

        sort($domains, SORT_NATURAL | SORT_FLAG_CASE);

        return $domains;
    }

    /**
     * Detect exact or singular/plural-similar existing domains (parity with Architecture Map `findSimilarFolder`).
     *
     * @param  list<string>  $existingDomains
     * @return array{kind: 'exact'|'similar', match: string}|null
     */
    public function findSimilarDomain(string $candidate, array $existingDomains): ?array
    {
        $clean = DesignMapStore::normalizeFolder($candidate);
        if ($clean === null) {
            return null;
        }

        $lower = strtolower($clean);
        $base = $this->stripTrailingPlural($lower);

        foreach ($existingDomains as $existing) {
            $exLower = strtolower($existing);
            if ($exLower === $lower) {
                return ['kind' => 'exact', 'match' => $existing];
            }
            if ($this->stripTrailingPlural($exLower) === $base) {
                return ['kind' => 'similar', 'match' => $existing];
            }
        }

        return null;
    }

    /**
     * Register a domain in `usim-map.yaml` (`folders:`) unless it is a `Testing` domain or already registered.
     */
    public function registerDomainInMap(string $domain): bool
    {
        if ($this->isTestingDomain($domain)) {
            return false;
        }

        return $this->resolveMapStore()->ensureFolder($domain);
    }

    /**
     * Remove a previously auto-registered domain from `usim-map.yaml` during `--undo`.
     */
    public function unregisterDomainFromMap(string $domain): bool
    {
        if ($this->isTestingDomain($domain)) {
            return false;
        }

        return $this->resolveMapStore()->removeFolder($domain);
    }

    public function hasDomainInMap(string $domain): bool
    {
        $clean = DesignMapStore::normalizeFolder($domain);
        if ($clean === null) {
            return false;
        }

        foreach ($this->resolveMapStore()->load()['folders'] as $existing) {
            if (strtolower($existing) === strtolower($clean)) {
                return true;
            }
        }

        return false;
    }

    private function resolveMapStore(): DesignMapStore
    {
        return $this->mapStore ?? new DesignMapStore($this->filesystem);
    }

    private function stripTrailingPlural(string $value): string
    {
        $segments = explode('/', $value);
        $last = (string) array_pop($segments);
        $singularLast = Str::singular($last);
        if ($singularLast === $last && strlen($last) > 3 && str_ends_with($last, 's')) {
            $singularLast = substr($last, 0, -1);
        }

        return ($segments !== [] ? implode('/', $segments).'/' : '').$singularLast;
    }
}
