<?php

namespace App\Domain\Generator;

use App\Domain\Generator\CoverImage\CoverImage;
use App\Domain\Generator\Page\Page;
use App\Domain\Generator\Tag\Tag;
use Illuminate\Support\Collection;
use Laravel\Head\Enums\OgType;
use Laravel\Head\Enums\RobotsRule;
use Laravel\Head\Enums\TwitterCard;
use Laravel\Head\HeadManager;

class HeadTags
{
    public function __construct(
        private HeadManager $head,
        private StructuredData $structuredData,
        private AssetProcessor $assetProcessor,
    ) {}

    /**
     * @param  Collection<int, Page>  $publishedPages
     */
    public function forIndex(Web $web, Collection $publishedPages): void
    {
        $image = $this->siteCoverImage($web);

        $this->forSite($web, $publishedPages)
            ->title($web->title)
            ->description($web->description)
            ->url($web->url)
            ->image($image, $web->title);

        $this->head->schema($this->structuredData->webSite($web, $image));
    }

    /**
     * @param  Collection<int, Page>  $publishedPages
     */
    public function forPage(Web $web, Page $page, Collection $publishedPages): void
    {
        $url = $web->url->append($page->path);
        $description = $page->content->excerpt() ?: $web->description;
        $image = $this->coverImage($page->cover_image, $url, (string) $page->path) ?? $this->siteCoverImage($web);

        $this->forSite($web, $publishedPages)
            ->title($page->title)
            ->description($description)
            ->url($url)
            ->image($image, $page->title);

        $this->head->og(type: OgType::Article);

        if ($page->published_at) {
            $this->head->meta('article:published_time', $page->published_at->toAtomString());
        }

        if ($page->revised_at) {
            $this->head->meta('article:modified_time', $page->revised_at->toAtomString());
        }

        $this->head->schema($this->structuredData->article($web, $page, $url, $description, $image));
        $this->head->schema($this->structuredData->breadcrumbs($web, $this->ancestors($page, $publishedPages), $page->title, $url));
    }

    /**
     * @param  Collection<int, Page>  $publishedPages
     */
    public function forTag(Web $web, Tag $tag, Collection $publishedPages): void
    {
        $url = $web->url->append($tag->path);
        $description = $tag->content->excerpt() ?: $web->description;
        $image = $this->coverImage($tag->cover_image, $url, $tag->assetsPath()) ?? $this->siteCoverImage($web);

        $this->forSite($web, $publishedPages)
            ->title($tag->name)
            ->description($description)
            ->url($url)
            ->image($image, $tag->name);

        $this->head->schema($this->structuredData->collectionPage($web, $tag, $url, $description, $image));
        $this->head->schema($this->structuredData->breadcrumbs($web, [], $tag->name, $url));
    }

    /**
     * @param  Collection<int, Page>  $publishedPages
     */
    public function forNotFound(Web $web, Collection $publishedPages): void
    {
        $this->forSite($web, $publishedPages)
            ->title('Page not found')
            ->description($web->description)
            ->image($this->siteCoverImage($web), $web->title);

        $this->head->robots(RobotsRule::NoIndex);
    }

    /**
     * @param  Collection<int, Page>  $publishedPages
     */
    private function forSite(Web $web, Collection $publishedPages): self
    {
        $this->head->flush();

        $this->head
            ->og(
                type: OgType::Website,
                siteName: $web->title ?: null,
                locale: str_replace('-', '_', $web->language),
            )
            ->twitter(
                site: $web->twitter_site ?: null,
                creator: $web->twitter_creator ?: null,
            );

        if ($web->author !== '') {
            $this->head->meta('author', $web->author);
        }

        if ($this->hasFeed($publishedPages)) {
            $this->head->feed((string) $web->url->append('feed.xml'), title: $web->title ?: 'RSS Feed');
        }

        $this->icons($web);

        return $this;
    }

    private function icons(Web $web): void
    {
        if ($favicon = $this->siteImage($web->favicon)) {
            $details = $this->assetProcessor->imageDetails($favicon->source);

            $this->head->icon(
                (string) $favicon->url,
                type: $details?->type,
                sizes: $details?->type === 'image/png' ? $details->size() : null,
            );
        }

        if ($appleTouchIcon = $this->siteImage($web->apple_touch_icon)) {
            $this->head->appleTouchIcon(
                (string) $appleTouchIcon->url,
                sizes: $this->assetProcessor->imageDetails($appleTouchIcon->source)?->size(),
            );
        }
    }

    private function title(string $title): self
    {
        if ($title !== '') {
            $this->head->title($title);
        }

        return $this;
    }

    private function description(string $description): self
    {
        if ($description !== '') {
            $this->head->description($description);
        }

        return $this;
    }

    private function url(Url $url): self
    {
        $documentUrl = "{$url}/";

        $this->head
            ->canonical($documentUrl, forceHttps: false, trailingSlash: true)
            ->og(url: $documentUrl);

        return $this;
    }

    private function image(?HeadImage $image, string $alt): self
    {
        if ($image === null) {
            $this->head->twitter(card: TwitterCard::Summary);

            return $this;
        }

        $details = $this->assetProcessor->imageDetails($image->source);

        $this->head
            ->ogImage(
                (string) $image->url,
                alt: $alt !== '' ? $alt : null,
                width: $details?->width,
                height: $details?->height,
                type: $details?->type,
            )
            ->twitter(card: TwitterCard::SummaryWithLargeImage);

        return $this;
    }

    private function coverImage(?string $filename, Url $url, string $assetsPath): ?HeadImage
    {
        if (! $filename) {
            return null;
        }

        return new HeadImage(
            $url->append(rawurlencode($filename)),
            SiteGenerator::ASSETS_DIRECTORY."/{$assetsPath}/{$filename}",
        );
    }

    private function siteCoverImage(Web $web): ?HeadImage
    {
        return $this->siteImage($web->cover_image);
    }

    private function siteImage(CoverImage $image): ?HeadImage
    {
        if (! $image->isDefined()) {
            return null;
        }

        return new HeadImage($image->url(), SiteGenerator::ASSETS_DIRECTORY."/{$image}");
    }

    /**
     * @param  Collection<int, Page>  $publishedPages
     * @return list<Page>
     */
    private function ancestors(Page $page, Collection $publishedPages): array
    {
        $segments = explode('/', trim((string) $page->path, '/'));
        $ancestors = [];

        for ($length = 1; $length < count($segments); $length++) {
            $path = implode('/', array_slice($segments, 0, $length));
            $ancestor = $publishedPages->first(fn (Page $publishedPage) => trim((string) $publishedPage->path, '/') === $path);

            if ($ancestor !== null && $ancestor->title !== '') {
                $ancestors[] = $ancestor;
            }
        }

        return $ancestors;
    }

    /**
     * @param  Collection<int, Page>  $publishedPages
     */
    private function hasFeed(Collection $publishedPages): bool
    {
        return config('pluma.rss.enabled') && $publishedPages->contains(fn (Page $page) => $page->rss);
    }
}
