<?php

namespace App\Domain\Editor\Asset;

use App\Domain\Editor\Page\PagePath;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

class AssetRepository
{
    private const string BASE_DIRECTORY = 'assets';

    private Filesystem $disk;

    public function __construct()
    {
        $this->disk = Storage::disk('current');
    }

    public function save(NewAsset $asset): void
    {
        $this->disk->putFileAs($this->directoryPath($asset->pagePath), $asset->file, $asset->name);
    }

    public function delete(Asset $asset): bool
    {
        $assetPath = $this->assetPath($asset->pagePath, $asset->name);

        if (! $this->disk->exists($assetPath)) {
            return false;
        }

        $this->disk->delete($assetPath);

        return true;
    }

    public function pruneEmptyDirectory(PagePath $pagePath): void
    {
        $directory = $this->directoryPath($pagePath);

        if ($this->disk->exists($directory) && empty($this->disk->files($directory))) {
            $this->disk->deleteDirectory($directory);
        }
    }

    public function exists(PagePath $pagePath, string $filename): bool
    {
        return $this->disk->exists($this->assetPath($pagePath, $filename));
    }

    public function path(PagePath $pagePath, string $filename): string
    {
        return $this->disk->path($this->assetPath($pagePath, $filename));
    }

    /**
     * @return array<int, array{filename: string, url: string}>
     */
    public function all(PagePath $pagePath): array
    {
        return array_map(fn (string $filename) => [
            'filename' => $filename,
            'url' => route('assets.show', [(string) $pagePath, $filename]),
        ], $this->filenames($pagePath));
    }

    /** @return array<int, string> */
    public function filenames(PagePath $pagePath): array
    {
        $assetsPath = $this->directoryPath($pagePath);

        if (! $this->disk->exists($assetsPath)) {
            return [];
        }

        return array_map(basename(...), $this->disk->files($assetsPath));
    }

    private function assetPath(PagePath $pagePath, string $filename): string
    {
        return "{$this->directoryPath($pagePath)}/$filename";
    }

    private function directoryPath(PagePath $pagePath): string
    {
        return self::BASE_DIRECTORY."/{$pagePath}";
    }
}
