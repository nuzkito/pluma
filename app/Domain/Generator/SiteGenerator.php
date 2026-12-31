<?php

namespace App\Domain\Generator;

use App\Domain\Generator\Page\Page;
use App\Domain\Generator\Page\PageRepository;
use App\Domain\Generator\Tag\Tag;
use App\Domain\Generator\Tag\TagRepository;
use App\Domain\PageDirectory;
use App\Domain\Settings\SettingsSchema;
use App\Domain\Settings\SettingType;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;

class SiteGenerator
{
    private const string SITE_DIRECTORY = 'site';

    private const string RESOURCES_DIRECTORY = 'resources';

    private const string FEED_FILE = 'feed.xml';

    public const string ASSETS_DIRECTORY = 'assets';

    private Filesystem $disk;

    public function __construct(
        private PageRepository $pageRepository,
        private TagRepository $tagRepository,
        private AssetProcessor $assetProcessor,
        private HeadTags $headTags,
    ) {
        $this->disk = Storage::disk('current');
    }

    public function generateAll(): void
    {
        $this->prepare();

        $pages = $this->pageRepository->published();

        $this->generateIndex($pages);
        $this->generate404($pages);

        foreach ($pages as $page) {
            $this->writePage($page, $pages);
        }

        if (config('pluma.tags.create_pages')) {
            foreach ($this->tagRepository->all() as $tag) {
                $this->writeTagPage($tag, $pages);
            }
        }

        $rssPages = $this->rssPages($pages);

        if ($rssPages->isNotEmpty()) {
            $this->generateRss($rssPages);
        }

        $this->copyResources();
        $this->copySiteImages();
    }

    public function generatePage(string $path): void
    {
        $page = $this->pageRepository->findByPath($path);

        if ($page === null) {
            return;
        }

        $this->writePage($page, $this->pageRepository->published());
    }

    public function generateTagPage(string $id): void
    {
        if (! config('pluma.tags.create_pages')) {
            return;
        }

        $tag = $this->tagRepository->find($id);

        if ($tag === null) {
            return;
        }

        $this->writeTagPage($tag, $this->pageRepository->published());
    }

    public function generatePagesTaggedWith(string $id): void
    {
        $publishedPages = $this->pageRepository->published();

        foreach ($publishedPages->filter(fn (Page $page) => $page->hasTag($id)) as $page) {
            $this->writePage($page, $publishedPages);
        }
    }

    public function removeTagPages(): void
    {
        foreach ($this->tagRepository->all() as $tag) {
            $this->removePage((string) $tag->path);
        }
    }

    /**
     * @param  Collection<int, Page>  $publishedPages
     */
    private function writePage(Page $page, Collection $publishedPages): void
    {
        $this->prepare();

        $web = $this->web();
        $this->headTags->forPage($web, $page, $publishedPages);

        $this->writeView('page', "{$page->path}/index.html", [
            'web' => $web,
            'page' => $page,
            'pages' => $publishedPages,
        ]);

        $this->copyAssets((string) $page->path, (string) $page->path);
    }

    private function copyAssets(string $path, string $destination): void
    {
        $assetsPath = self::ASSETS_DIRECTORY."/$path";

        if (! $this->disk->exists($assetsPath)) {
            return;
        }

        foreach ($this->disk->files($assetsPath) as $file) {
            $this->assetProcessor->copy($file, $this->sitePath($destination.'/'.basename($file)));
        }
    }

    /**
     * @param  Collection<int, Page>  $publishedPages
     */
    private function writeTagPage(Tag $tag, Collection $publishedPages): void
    {
        $this->prepare();

        $posts = $publishedPages
            ->filter(fn (Page $page) => $page->hasTag($tag->id))
            ->values();

        $web = $this->web();
        $this->headTags->forTag($web, $tag, $publishedPages);

        $this->writeView('tag', "{$tag->path}/index.html", [
            'web' => $web,
            'tag' => $tag,
            'pages' => $posts,
        ]);

        $this->copyAssets($tag->assetsPath(), (string) $tag->path);
    }

    /**
     * @param  Collection<int, Page>  $pages
     */
    public function generateIndex(Collection $pages): void
    {
        $this->prepare();

        $web = $this->web();
        $this->headTags->forIndex($web, $pages);

        $this->writeView('index', 'index.html', [
            'web' => $web,
            'pages' => $pages,
        ]);
    }

    /**
     * @param  Collection<int, Page>  $pages
     */
    public function generate404(Collection $pages): void
    {
        $this->prepare();

        $web = $this->web();
        $this->headTags->forNotFound($web, $pages);

        $this->writeView('404', '404.html', [
            'web' => $web,
            'pages' => $pages,
        ]);
    }

    /**
     * @param  Collection<int, Page>  $pages
     */
    public function generateRss(Collection $pages): void
    {
        if (! config('pluma.rss.enabled')) {
            return;
        }

        $this->writeView('feed', self::FEED_FILE, [
            'web' => $this->web(),
            'pages' => $pages,
        ]);
    }

    public function regenerateIndex(): void
    {
        $pages = $this->pageRepository->published();

        $this->generateIndex($pages);
        $this->generate404($pages);

        $rssPages = $this->rssPages($pages);

        if ($rssPages->isEmpty()) {
            $this->disk->delete($this->sitePath(self::FEED_FILE));

            return;
        }

        $this->generateRss($rssPages);
    }

    /**
     * Remove the generated files of a page, keeping the pages nested under it.
     */
    public function removePage(string $path): void
    {
        (new PageDirectory($this->disk, $this->sitePath($path)))->delete();
    }

    /**
     * Remove a directory of the generated site only when it is empty.
     *
     * It can still hold files that do not come from its pages, such as tag pages or resources.
     */
    public function removeEmptyDirectory(string $path): void
    {
        (new PageDirectory($this->disk, $this->sitePath($path)))->prune();
    }

    public function copyPageFile(string $path, string $filename): void
    {
        $source = self::ASSETS_DIRECTORY."/$path/$filename";

        if (! $this->disk->exists($source)) {
            return;
        }

        $this->assetProcessor->copy($source, $this->sitePath("$path/$filename"));
    }

    public function removePageFile(string $path, string $filename): void
    {
        $this->disk->delete($this->sitePath("$path/$filename"));
    }

    public function copySiteImages(): void
    {
        foreach (SettingsSchema::ofType(SettingType::Image) as $definition) {
            $this->copySiteFile((string) $definition->currentValue());
        }
    }

    public function copySiteFile(string $filename): void
    {
        if ($filename === '') {
            return;
        }

        $source = self::ASSETS_DIRECTORY."/$filename";

        if (! $this->disk->exists($source)) {
            return;
        }

        $this->ensureSiteDirectory();

        $this->assetProcessor->copy($source, $this->sitePath($filename));
    }

    public function removeSiteFile(string $filename): void
    {
        $this->disk->delete($this->sitePath($filename));
    }

    private function copyResources(): void
    {
        foreach ($this->disk->allFiles(self::RESOURCES_DIRECTORY) as $file) {
            $this->disk->copy($file, $this->sitePath(Str::after($file, self::RESOURCES_DIRECTORY.'/')));
        }
    }

    private function prepare(): void
    {
        $this->ensureSiteDirectory();
        $this->registerViewPaths();
    }

    private function ensureSiteDirectory(): void
    {
        $this->disk->makeDirectory(self::SITE_DIRECTORY);
    }

    private function registerViewPaths(): void
    {
        $viewsPath = $this->disk->path('views');

        /** @var Factory $viewFactory */
        $viewFactory = app('view');
        /** @var FileViewFinder $finder */
        $finder = $viewFactory->getFinder();

        $finder->prependLocation($viewsPath);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function writeView(string $view, string $destination, array $data): void
    {
        $this->disk->put($this->sitePath($destination), view($view, $data)->render());
    }

    private function sitePath(string $path): string
    {
        return self::SITE_DIRECTORY."/$path";
    }

    /**
     * @param  Collection<int, Page>  $pages
     * @return Collection<int, Page>
     */
    private function rssPages(Collection $pages): Collection
    {
        return $pages->filter(fn (Page $page) => $page->rss);
    }

    private function web(): Web
    {
        return Web::fromConfig();
    }
}
