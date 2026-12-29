<?php

namespace App\Domain\Generator;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Finder\Finder;

class SourceWatcher
{
    /** @var list<string> */
    private const array DIRECTORIES = ['views', 'resources', SiteGenerator::ASSETS_DIRECTORY];

    private Filesystem $disk;

    /** @var array<string, string> */
    private array $lastSeen;

    private bool $hasPendingChanges = false;

    public function __construct()
    {
        $this->disk = Storage::disk('current');
        $this->lastSeen = $this->snapshot();
    }

    public function hasSettledChanges(): bool
    {
        $current = $this->snapshot();

        if ($current !== $this->lastSeen) {
            $this->lastSeen = $current;
            $this->hasPendingChanges = true;

            return false;
        }

        $hasSettledChanges = $this->hasPendingChanges;
        $this->hasPendingChanges = false;

        return $hasSettledChanges;
    }

    /**
     * @return array<string, string> The modification time and the size of every file, keyed by its path.
     */
    private function snapshot(): array
    {
        clearstatcache();

        $directories = array_filter(
            array_map(fn (string $directory): string => $this->disk->path($directory), self::DIRECTORIES),
            is_dir(...),
        );

        if ($directories === []) {
            return [];
        }

        $files = [];

        foreach (Finder::create()->files()->followLinks()->ignoreUnreadableDirs()->in($directories) as $path => $file) {
            $files[$path] = @filemtime($path).':'.@filesize($path);
        }

        ksort($files);

        return $files;
    }
}
