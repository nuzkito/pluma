<?php

namespace App\Domain;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * The directory holding the files of a page, which also contains the directories of the pages nested under it.
 */
class PageDirectory
{
    public function __construct(
        private Filesystem $disk,
        private string $path,
    ) {}

    /**
     * Delete the files of the page, keeping the directories of its nested pages.
     */
    public function delete(): void
    {
        $this->disk->delete($this->disk->files($this->path));

        $this->prune();
    }

    /**
     * Delete the directory only when it holds no files or subdirectories.
     */
    public function prune(): void
    {
        if (! $this->disk->exists($this->path)) {
            return;
        }

        if ($this->disk->files($this->path) !== [] || $this->disk->directories($this->path) !== []) {
            return;
        }

        $this->disk->deleteDirectory($this->path);
    }
}
