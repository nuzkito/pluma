<?php

namespace App\Domain\Editor\Page;

use App\Domain\Generator\SiteGenerator;
use Illuminate\Support\Collection;

/**
 * Reflects the changes an action makes to a page in the generated site.
 */
class SiteSynchronizer
{
    public function __construct(private SiteGenerator $generator) {}

    /**
     * Regenerate a published page, the pages of its tags, and the index.
     *
     * Drafts are not part of the generated site, so nothing is written for them.
     *
     * @param  string  ...$removedTags  Ids of the tags the page no longer has, whose pages still list it.
     */
    public function refresh(Page $page, string ...$removedTags): void
    {
        if (! $page->isPublished()) {
            return;
        }

        $this->generator->generatePage((string) $page->path);

        $this->refreshTags(...$page->tags, ...$removedTags);

        $this->refreshIndex();
    }

    /**
     * Regenerate the published ones among the given pages, then refresh the index.
     *
     * @param  Collection<int, Page>  $pages
     */
    public function refreshAll(Collection $pages): void
    {
        foreach ($pages->filter->isPublished() as $page) {
            $this->generator->generatePage((string) $page->path);
        }

        $this->refreshIndex();
    }

    /**
     * Regenerate the page when it is published, remove it when it is not, then refresh its tags and the index.
     */
    public function refreshOrWithdraw(Page $page): void
    {
        $page->isPublished()
            ? $this->refresh($page)
            : $this->withdraw($page);
    }

    /**
     * Move a published page away from its old path in the generated site, then refresh its tags and the index.
     */
    public function move(Page $page, string $oldPath): void
    {
        if (! $page->isPublished()) {
            return;
        }

        $this->generator->removePage($oldPath);

        $this->refresh($page);
    }

    /**
     * Remove a page from the generated site, then refresh the pages of its tags and the index.
     */
    public function withdraw(Page $page): void
    {
        $this->generator->removePage((string) $page->path);

        $this->refreshTags(...$page->tags);

        $this->refreshIndex();
    }

    /**
     * Rebuild the index, the 404 page and the feed.
     */
    public function refreshIndex(): void
    {
        $this->generator->regenerateIndex();
    }

    private function refreshTags(string ...$tags): void
    {
        foreach (array_unique($tags) as $tag) {
            $this->generator->generateTagPage($tag);
        }
    }
}
