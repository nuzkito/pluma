<?php

namespace App\Domain\Editor\Tag;

use App\Domain\DocumentReader;
use App\Domain\Editor\Page\Markdown;
use App\Domain\FrontMatterDocument;
use App\Domain\PageDirectory;
use Carbon\Carbon;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TagRepository
{
    private const string DIRECTORY_WHERE_TAGS_ARE_STORED = 'tags';

    private Filesystem $disk;

    public function __construct(
        private readonly TagMapper $mapper = new TagMapper,
        private readonly DocumentReader $reader = new DocumentReader,
    ) {
        $this->disk = Storage::disk('current');
    }

    /**
     * @return Collection<int, Tag>
     */
    public function all(): Collection
    {
        if (! $this->disk->exists(self::DIRECTORY_WHERE_TAGS_ARE_STORED)) {
            return collect();
        }

        return collect($this->disk->files(self::DIRECTORY_WHERE_TAGS_ARE_STORED))
            ->filter(fn (string $file) => Str::of($file)->endsWith('.md'))
            ->map($this->fromFile(...))
            ->filter()
            ->sortBy(fn (Tag $tag) => mb_strtolower($tag->name))
            ->values();
    }

    public function find(string $id): ?Tag
    {
        if (! Tag::isValidIdentifier($id)) {
            return null;
        }

        $filePath = self::DIRECTORY_WHERE_TAGS_ARE_STORED."/$id.md";

        if (! $this->disk->exists($filePath)) {
            return null;
        }

        return $this->fromFile($filePath);
    }

    public function findByName(string $name, ?string $excludeId = null): ?Tag
    {
        return $this->all()->first(
            fn (Tag $tag) => $tag->id !== $excludeId && $tag->hasName($name),
        );
    }

    public function findBySlug(string $slug, ?string $excludeId = null): ?Tag
    {
        return $this->all()->first(
            fn (Tag $tag) => $tag->id !== $excludeId && $tag->slug === $slug,
        );
    }

    public function nextId(string $name): string
    {
        $tags = $this->all();
        $base = Str::slug($name) ?: 'tag';
        $id = $base;
        $suffix = 2;

        // The file may belong to a tag that is skipped because its metadata is invalid.
        while ($this->disk->exists(self::DIRECTORY_WHERE_TAGS_ARE_STORED."/$id.md") || $tags->contains(fn (Tag $tag) => $tag->slug === $id)) {
            $id = "$base-$suffix";
            $suffix++;
        }

        return $id;
    }

    public function save(Tag $tag): void
    {
        $this->disk->makeDirectory(self::DIRECTORY_WHERE_TAGS_ARE_STORED);

        $document = new FrontMatterDocument($this->mapper->toFrontMatter($tag), (string) $tag->content);

        $this->disk->put(self::DIRECTORY_WHERE_TAGS_ARE_STORED."/{$tag->filename()}", (string) $document);
    }

    public function delete(Tag $tag): void
    {
        $this->disk->delete(self::DIRECTORY_WHERE_TAGS_ARE_STORED."/{$tag->filename()}");
        (new PageDirectory($this->disk, "assets/{$tag->assetsPath()}"))->delete();
    }

    private function fromFile(string $filePath): ?Tag
    {
        return $this->reader->read($filePath, $this->disk->get($filePath), function (FrontMatterDocument $document) use ($filePath): Tag {
            $metadata = $document->metadata;

            // Tags written by hand may lack it, and the site is generated with them anyway.
            $metadata['created_at'] ??= Carbon::createFromTimestamp($this->disk->lastModified($filePath))->toIso8601String();

            return $this->mapper->fromFrontMatter(basename($filePath, '.md'), $metadata, new Markdown($document->content));
        });
    }
}
