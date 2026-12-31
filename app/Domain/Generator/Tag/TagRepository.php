<?php

namespace App\Domain\Generator\Tag;

use App\Domain\DocumentReader;
use App\Domain\FrontMatterDocument;
use App\Domain\Generator\Page\Markdown;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TagRepository
{
    private const string BASE_DIRECTORY = 'tags';

    private Filesystem $disk;

    public function __construct(private DocumentReader $reader = new DocumentReader)
    {
        $this->disk = Storage::disk('current');
    }

    /**
     * @return Collection<string, Tag>
     */
    public function all(): Collection
    {
        if (! $this->disk->exists(self::BASE_DIRECTORY)) {
            return collect();
        }

        return collect($this->disk->files(self::BASE_DIRECTORY))
            ->filter(fn (string $file) => Str::of($file)->endsWith('.md'))
            ->map($this->fromFile(...))
            ->filter()
            ->sortBy(fn (Tag $tag) => mb_strtolower($tag->name))
            ->keyBy('id');
    }

    public function find(string $id): ?Tag
    {
        $filePath = self::BASE_DIRECTORY."/$id.md";

        if (str_contains($id, '/') || ! $this->disk->exists($filePath)) {
            return null;
        }

        return $this->fromFile($filePath);
    }

    private function fromFile(string $filePath): ?Tag
    {
        return $this->reader->read($filePath, $this->disk->get($filePath), function (FrontMatterDocument $document) use ($filePath): Tag {
            $metadata = $document->metadata;
            $id = basename($filePath, '.md');

            return new Tag(
                id: $id,
                name: $metadata['name'] ?? $id,
                slug: $metadata['slug'] ?? $id,
                content: new Markdown($document->content),
                cover_image: $metadata['cover_image'] ?? null,
            );
        });
    }
}
