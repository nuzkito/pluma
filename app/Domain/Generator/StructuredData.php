<?php

namespace App\Domain\Generator;

use App\Domain\Generator\Page\Page;
use App\Domain\Generator\Tag\Tag;
use Laravel\Head\Schema\Breadcrumbs;
use Laravel\Head\Schema\Person;
use Laravel\Head\Schema\SchemaFactory;
use Laravel\Head\Schema\SchemaObject;

class StructuredData
{
    public function __construct(private SchemaFactory $schemas) {}

    public function webSite(Web $web, ?HeadImage $image): SchemaObject
    {
        return $this->filled($this->schemas->webSite(), [
            'name' => $web->title,
            'url' => "{$web->url}/",
            'description' => $web->description,
            'inLanguage' => $web->language,
            'image' => $image?->url,
            'author' => $this->author($web),
        ]);
    }

    public function article(Web $web, Page $page, Url $url, string $description, ?HeadImage $image): SchemaObject
    {
        return $this->filled($this->schemas->article(), [
            'headline' => $page->title,
            'description' => $description,
            'url' => "{$url}/",
            'mainEntityOfPage' => "{$url}/",
            'image' => $image?->url,
            'datePublished' => $page->published_at,
            'dateModified' => $page->revised_at,
            'inLanguage' => $web->language,
            'author' => $this->author($web),
        ]);
    }

    public function collectionPage(Web $web, Tag $tag, Url $url, string $description, ?HeadImage $image): SchemaObject
    {
        return $this->filled($this->schemas->collectionPage(), [
            'name' => $tag->name,
            'description' => $description,
            'url' => "{$url}/",
            'image' => $image?->url,
            'inLanguage' => $web->language,
        ]);
    }

    /**
     * @param  list<Page>  $ancestors
     */
    public function breadcrumbs(Web $web, array $ancestors, string $name, Url $url): Breadcrumbs
    {
        $breadcrumbs = $this->schemas->breadcrumbs()->item($web->title ?: 'Home', "{$web->url}/");

        foreach ($ancestors as $ancestor) {
            $breadcrumbs->item($ancestor->title, "{$web->url->append($ancestor->path)}/");
        }

        return $breadcrumbs->item($name !== '' ? $name : (string) $url, "{$url}/");
    }

    private function author(Web $web): ?Person
    {
        return $web->author === '' ? null : $this->schemas->person()->name($web->author);
    }

    /**
     * @template TSchema of SchemaObject
     *
     * @param  TSchema  $schema
     * @param  array<string, mixed>  $properties
     * @return TSchema
     */
    private function filled(SchemaObject $schema, array $properties): SchemaObject
    {
        foreach ($properties as $property => $value) {
            if ($value !== null && $value !== '') {
                $schema->set($property, $value instanceof Url ? (string) $value : $value);
            }
        }

        return $schema;
    }
}
