<?php

namespace App\Domain\Editor\Page;

use App\Domain\DocumentReader;
use App\Domain\FrontMatterDocument;
use App\Domain\PageDirectory;
use Carbon\Carbon;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PageRepository
{
    private const string BASE_DIRECTORY = 'pages';

    private Filesystem $disk;

    public function __construct(private DocumentReader $reader = new DocumentReader)
    {
        $this->disk = Storage::disk('current');
    }

    /**
     * @return Collection<int, Page>
     */
    public function all(): Collection
    {
        return $this->searchByDirectory('');
    }

    /**
     * @return Collection<int, Page>
     */
    public function searchByDirectory(string $directory): Collection
    {
        $path = $directory === '' ? self::BASE_DIRECTORY : self::BASE_DIRECTORY."/$directory";

        if (! $this->disk->exists($path)) {
            return collect();
        }

        return collect($this->disk->files($path))
            ->filter(fn (string $file) => Str::of($file)->endsWith('.md'))
            ->map($this->fromFile(...))
            ->filter()
            ->sortByDesc('created_at')
            ->values();
    }

    /**
     * @return Collection<int, Page>
     */
    public function published(): Collection
    {
        return $this->all()
            ->filter->isPublished()
            ->values();
    }

    /**
     * @return Collection<int, Page>
     */
    public function taggedWith(string $id): Collection
    {
        return $this->everyPage()
            ->filter(fn (Page $page) => $page->hasTag($id))
            ->values();
    }

    /**
     * @return Collection<int, Page>
     */
    public function ofType(string $type): Collection
    {
        return $this->everyPage()
            ->filter(fn (Page $page) => $page->type === $type)
            ->values();
    }

    /**
     * @return Collection<string, int>
     */
    public function countByType(): Collection
    {
        return $this->everyPage()
            ->pluck('type')
            ->filter()
            ->countBy();
    }

    public function findByPath(string $path): ?Page
    {
        $contentPagePath = self::BASE_DIRECTORY."/$path.md";

        if ($this->disk->exists($contentPagePath)) {
            return $this->fromFile($contentPagePath);
        }

        return null;
    }

    public function save(Page $page, ?string $oldPath = null): void
    {
        $this->disk->makeDirectory(self::BASE_DIRECTORY);
        $this->disk->makeDirectory('assets');

        if ($oldPath !== null && $oldPath !== (string) $page->path) {
            $this->moveFiles($oldPath, $page);
        }

        $this->disk->put(self::BASE_DIRECTORY."/{$page->filename()}", (string) new FrontMatterDocument($page->toArray(), (string) $page->content));
    }

    public function delete(string $path): void
    {
        $this->disk->delete(self::BASE_DIRECTORY."/$path.md");
        (new PageDirectory($this->disk, "assets/$path"))->delete();
    }

    public function pathExists(string $path, ?string $excludePath = null): bool
    {
        if ($path === $excludePath) {
            return false;
        }

        // The file may belong to a page that is skipped because its metadata is invalid.
        if ($this->disk->exists(self::BASE_DIRECTORY."/$path.md")) {
            return true;
        }

        return $this->searchByDirectory(Directory::containing($path)->path)
            ->contains(fn (Page $page) => (string) $page->path === $path);
    }

    /**
     * @return Collection<int, Page>
     */
    private function everyPage(): Collection
    {
        if (! $this->disk->exists(self::BASE_DIRECTORY)) {
            return collect();
        }

        return collect($this->disk->allFiles(self::BASE_DIRECTORY))
            ->filter(fn (string $file) => Str::of($file)->endsWith('.md'))
            ->map($this->fromFile(...))
            ->filter()
            ->values();
    }

    private function fromFile(string $filePath): ?Page
    {
        return $this->reader->read($filePath, $this->disk->get($filePath), function (FrontMatterDocument $document): Page {
            $metadata = $document->metadata;

            return new Page(
                title: $metadata['title'],
                path: new PagePath($metadata['path']),
                content: new Markdown($document->content),
                created_at: Carbon::parse($metadata['created_at']),
                published_at: $document->date('published_at'),
                draft: $metadata['draft'] ?? false,
                revised_at: $document->date('revised_at'),
                rss: $metadata['rss'] ?? false,
                tags: $metadata['tags'] ?? [],
                cover_image: $metadata['cover_image'] ?? null,
                type: $metadata['type'] ?? null,
            );
        }, requiredMetadata: ['title', 'path', 'created_at']);
    }

    private function moveFiles(string $oldPath, Page $page): void
    {
        $oldFilePath = self::BASE_DIRECTORY."/$oldPath.md";

        if ($this->disk->exists($oldFilePath)) {
            $this->disk->move($oldFilePath, self::BASE_DIRECTORY."/{$page->filename()}");
        }

        $this->moveAssetsDirectory($oldPath, $page->path);
    }

    private function moveAssetsDirectory(string $oldPath, PagePath $newPath): void
    {
        $oldAssetsDir = "assets/$oldPath";
        $newAssetsDir = "assets/$newPath";

        if (! $this->disk->exists($oldAssetsDir)) {
            return;
        }

        $this->disk->makeDirectory($newAssetsDir);

        foreach ($this->disk->files($oldAssetsDir) as $file) {
            $filename = basename($file);
            $this->disk->move($file, "$newAssetsDir/$filename");
        }

        (new PageDirectory($this->disk, $oldAssetsDir))->prune();
    }
}
