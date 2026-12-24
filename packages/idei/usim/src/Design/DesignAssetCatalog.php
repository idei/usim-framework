<?php

declare(strict_types=1);

namespace Idei\Usim\Design;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use UnitEnum;

/**
 * Discovers local image assets available to USIM Layout Studio's Image `src` combobox.
 *
 * Scans `public/images/**` and, when a storage directory is configured on an Image node,
 * also lists files inside that directory on `config('usim.upload_disk', 'local')`.
 */
final class DesignAssetCatalog
{
    /** @var list<string> */
    private const IMAGE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'svg', 'gif', 'avif'];

    private const MAX_ITEMS = 200;

    public function __construct(
        private readonly Filesystem $filesystem = new Filesystem,
        private readonly ?string $publicImagesDir = null,
    ) {}

    /**
     * List discovered image assets (storage directory matches first, then `public/images/**`).
     *
     * @return list<array{value: string, preview_url: string, label: string, source: 'public'|'storage'}>
     */
    public function listImages(?string $storageDirectory = null): array
    {
        $items = [];

        if ($storageDirectory !== null) {
            foreach ($this->listStorageImages($storageDirectory) as $item) {
                $items[] = $item;
            }
        }

        foreach ($this->listPublicImages() as $item) {
            $items[] = $item;
        }

        return array_slice($items, 0, self::MAX_ITEMS);
    }

    /**
     * @return list<array{value: string, preview_url: string, label: string, source: 'storage'}>
     */
    private function listStorageImages(string $storageDirectory): array
    {
        $dir = trim(str_replace('\\', '/', $storageDirectory), '/');
        if ($dir === '' || in_array('..', explode('/', $dir), true)) {
            return [];
        }

        $uploadDiskConfig = config('usim.upload_disk', 'local');
        $uploadDisk = is_string($uploadDiskConfig) || $uploadDiskConfig instanceof UnitEnum
            ? $uploadDiskConfig
            : 'local';

        try {
            $files = Storage::disk($uploadDisk)->allFiles($dir);
        } catch (\Throwable) {
            return [];
        }

        $relatives = [];
        foreach ($files as $file) {
            $normalized = str_replace('\\', '/', $file);
            $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
            if (! in_array($ext, self::IMAGE_EXTENSIONS, true)) {
                continue;
            }

            $relative = str_starts_with($normalized, $dir.'/')
                ? ltrim(Str::after($normalized, $dir.'/'), '/')
                : basename($normalized);

            if ($relative !== '') {
                $relatives[] = $relative;
            }
        }

        sort($relatives, SORT_STRING | SORT_FLAG_CASE);

        $items = [];
        foreach ($relatives as $relative) {
            $items[] = [
                'value' => $relative,
                'preview_url' => '/files/'.ltrim("{$dir}/{$relative}", '/'),
                'label' => $relative,
                'source' => 'storage',
            ];
        }

        return $items;
    }

    /**
     * @return list<array{value: string, preview_url: string, label: string, source: 'public'}>
     */
    private function listPublicImages(): array
    {
        $baseDir = $this->publicImagesDir ?? public_path('images');
        if (! $this->filesystem->isDirectory($baseDir)) {
            return [];
        }

        $relatives = [];
        foreach ($this->filesystem->allFiles($baseDir) as $file) {
            $ext = strtolower($file->getExtension());
            if (! in_array($ext, self::IMAGE_EXTENSIONS, true)) {
                continue;
            }

            $relative = ltrim(str_replace('\\', '/', $file->getRelativePathname()), '/');
            if ($relative !== '') {
                $relatives[] = $relative;
            }
        }

        sort($relatives, SORT_STRING | SORT_FLAG_CASE);

        $items = [];
        foreach ($relatives as $relative) {
            $url = '/images/'.$relative;
            $items[] = [
                'value' => $url,
                'preview_url' => $url,
                'label' => $url,
                'source' => 'public',
            ];
        }

        return $items;
    }
}
