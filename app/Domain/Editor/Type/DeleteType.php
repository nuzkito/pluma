<?php

namespace App\Domain\Editor\Type;

use App\Domain\Editor\Page\PageRepository;
use App\Domain\Editor\Page\SiteSynchronizer;

class DeleteType
{
    public function __construct(
        private TypeRepository $repository,
        private PageRepository $pages,
        private SiteSynchronizer $site,
    ) {}

    public function __invoke(string $id): void
    {
        $type = $this->repository->find($id);

        if ($type === null) {
            return;
        }

        $typedPages = $this->pages->ofType($id);

        foreach ($typedPages as $page) {
            $page->changeType(null);
            $this->pages->save($page);
        }

        $this->repository->delete($type);

        if ($typedPages->isNotEmpty()) {
            $this->site->refreshAll($typedPages);
        }
    }
}
