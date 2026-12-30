<?php

namespace App\Domain\Editor\Tag;

use App\Domain\Editor\Page\PageRepository;
use App\Domain\Editor\Page\SiteSynchronizer;
use App\Domain\Generator\SiteGenerator;

class DeleteTag
{
    public function __construct(
        private TagRepository $repository,
        private PageRepository $pages,
        private SiteGenerator $siteGenerator,
        private SiteSynchronizer $site,
    ) {}

    public function __invoke(string $id): void
    {
        $tag = $this->repository->find($id);

        if ($tag === null) {
            return;
        }

        $taggedPages = $this->pages->taggedWith($id);

        foreach ($taggedPages as $page) {
            $page->removeTag($id);
            $this->pages->save($page);
        }

        $this->repository->delete($tag);

        $this->siteGenerator->removePage($tag->path);

        $this->site->refreshAll($taggedPages);
    }
}
