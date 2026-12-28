<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Idei\Usim\Persistence\Support\PhpArrayFileExporter;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * Surgically patches Laravel `lang/{locale}/` PHP array files for drafted translation edits
 * without corrupting untouched keys.
 */
final class DesignLangPatcher
{
    public function __construct(
        private readonly DesignTranslationCatalog $catalog,
        private readonly Filesystem $filesystem = new Filesystem,
    ) {}

    /**
     * Build a map of `{absolutePath => newPhpContent}` for all modified translation files.
     *
     * @param  array<string, mixed>  $translations
     * @return array<string, string>
     */
    public function buildWrites(array $translations, ?string $screenClass = null): array
    {
        if ($translations === []) {
            return [];
        }

        $validLocales = $this->catalog->locales();
        $langBase = rtrim(str_replace('\\', '/', $this->catalog->langPath()), '/').'/';

        /** @var array<string, array{relative_path: string, edits: list<array{full_key: string, inner: string, value: string}>}> $grouped */
        $grouped = [];

        foreach ($translations as $fullKey => $localeValues) {
            if (! is_string($fullKey) || count(array_filter(explode('.', trim($fullKey)), static fn (string $s): bool => $s !== '')) < 2) {
                throw new InvalidArgumentException("Invalid translation key '{$fullKey}': must have at least two dot-separated segments.");
            }
            if (! is_array($localeValues)) {
                throw new InvalidArgumentException("Translation values for '{$fullKey}' must be a locale-to-string map.");
            }

            foreach ($localeValues as $locale => $value) {
                if (! is_string($locale) || ! in_array($locale, $validLocales, true)) {
                    throw new InvalidArgumentException("Unsupported locale '{$locale}' for translation key '{$fullKey}'.");
                }
                if (! is_string($value)) {
                    throw new InvalidArgumentException("Translation value for '{$fullKey}' [{$locale}] must be a string.");
                }

                $target = $this->catalog->resolveTarget($fullKey, $locale, $screenClass);
                $normalizedTarget = str_replace('\\', '/', $target['path']);
                if (! str_starts_with($normalizedTarget, $langBase) || str_contains($normalizedTarget, '/..')) {
                    throw new InvalidArgumentException("Refusing to write translation outside configured lang directory: {$target['relative_path']}");
                }

                if (! isset($grouped[$target['path']])) {
                    $grouped[$target['path']] = [
                        'relative_path' => $target['relative_path'],
                        'edits' => [],
                    ];
                }

                $grouped[$target['path']]['edits'][] = [
                    'full_key' => $fullKey,
                    'inner' => $target['inner'],
                    'value' => $value,
                ];
            }
        }

        $writes = [];
        foreach ($grouped as $path => $bucket) {
            $existed = $this->filesystem->exists($path);
            $currentContent = $existed ? $this->filesystem->get($path) : '';
            $data = $existed ? PhpArrayFileExporter::load($path, fresh: true) : [];

            foreach ($bucket['edits'] as $edit) {
                $segments = explode('.', $edit['inner']);
                $cursor = $data;
                for ($i = 0; $i < count($segments) - 1; $i++) {
                    $seg = $segments[$i];
                    if (array_key_exists($seg, $cursor)) {
                        if (! is_array($cursor[$seg])) {
                            throw new InvalidArgumentException(
                                "Translation key '{$edit['full_key']}' conflicts with an existing string at '{$seg}' in {$bucket['relative_path']}."
                            );
                        }
                        $cursor = $cursor[$seg];
                    } else {
                        break;
                    }
                }

                Arr::set($data, $edit['inner'], $edit['value']);
            }

            $newContent = "<?php\n\nreturn ".PhpArrayFileExporter::export($data).";\n";
            if ($newContent !== $currentContent) {
                $writes[$path] = $newContent;
            }
        }

        return $writes;
    }
}
