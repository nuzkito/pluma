<?php

use App\Domain\Editor\Asset\AssetRepository;
use App\Domain\Editor\Asset\DeleteAsset;
use App\Domain\Editor\Asset\UploadAsset;
use App\Domain\Editor\Page\AddPageTag;
use App\Domain\Editor\Page\ChangePageCoverImage;
use App\Domain\Editor\Page\DeletePage;
use App\Domain\Editor\Page\Directory;
use App\Domain\Editor\Page\Page;
use App\Domain\Editor\Page\PageRepository;
use App\Domain\Editor\Page\PublishPage;
use App\Domain\Editor\Page\RemovePageTag;
use App\Domain\Editor\Page\UnpublishPage;
use App\Domain\Editor\Page\UpdatePageContent;
use App\Domain\Editor\Page\UpdatePagePath;
use App\Domain\Editor\Page\UpdatePagePublishedAt;
use App\Domain\Editor\Page\UpdatePageRevisedAt;
use App\Domain\Editor\Page\UpdatePageRss;
use App\Domain\Editor\Page\UpdatePageTitle;
use App\Domain\Editor\Page\UpdatePageType;
use App\Domain\Editor\Tag\Tag;
use App\Domain\Editor\Tag\TagRepository;
use App\Domain\Editor\Type\TypeRepository;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    private const string DATETIME_INPUT_FORMAT = 'Y-m-d\TH:i';

    #[Validate('required|string|max:255')]
    public string $title;

    #[Validate('required|string|max:255')]
    public string $path;

    public string $content;

    #[Validate('nullable|string|max:255')]
    public ?string $type = null;

    public bool $rss = false;

    #[Validate('nullable|date')]
    public ?string $published_at;

    #[Validate('nullable|date')]
    public ?string $revised_at = null;

    public array $tags;

    public ?string $cover_image = null;

    public array $assets;

    #[Locked]
    public string $oldPath;

    #[Validate(['newAssets.*' => 'file|max:12288'])]
    public array $newAssets = [];

    public function mount(PageRepository $repository, AssetRepository $assetRepo, string $path)
    {
        $page = $repository->findByPath($path);

        if (! $page) {
            abort(404);
        }

        $this->title = $page->title;
        $this->path = (string) $page->path;
        $this->oldPath = (string) $page->path;
        $this->content = (string) $page->content;
        $this->type = $this->typeName($page);
        $this->rss = $page->rss;
        $this->published_at = $this->toInputDate($page->published_at);
        $this->revised_at = $this->toInputDate($page->revised_at);
        $this->tags = $page->tags;
        $this->cover_image = $page->cover_image;
        $this->assets = $assetRepo->all($page->path);
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function tagNames(): array
    {
        return app(TagRepository::class)->all()->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function availableTags(): array
    {
        return app(TagRepository::class)->all()
            ->reject(fn (Tag $tag) => in_array($tag->id, $this->tags, true))
            ->pluck('name')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    #[Computed]
    public function availableTypes(): array
    {
        return app(TypeRepository::class)->all()->pluck('name')->all();
    }

    public function render(PageRepository $repository)
    {
        return $this->view([
            'page' => $repository->findByPath($this->oldPath),
        ]);
    }

    public function updatedTitle(UpdatePageTitle $action, string $value)
    {
        $this->validate();

        $result = $action->__invoke($this->oldPath, $value);

        $result->match(
            ok: function (Page $page) {
                $this->oldPath = (string) $page->path;
                $this->path = (string) $page->path;
                $this->dispatch('url-changed', (string) $page->path);
            },
            error: fn (string $error) => $this->addError('title', $error),
        );
    }

    public function updatedPath(UpdatePagePath $action, string $newPath)
    {
        $this->validate();

        $result = $action->__invoke($this->oldPath, $newPath);

        $result->match(
            ok: function () use ($newPath) {
                $this->dispatch('url-changed', $newPath);
                $this->oldPath = $newPath;
            },
            error: fn (string $error) => $this->addError('path', $error),
        );
    }

    public function updatedContent(UpdatePageContent $action, string $value)
    {
        $page = $action->__invoke($this->oldPath, $value);

        $this->revised_at = $this->toInputDate($page->revised_at);
    }

    public function updatedType(UpdatePageType $action, ?string $value)
    {
        $this->validateOnly('type');

        $page = $action($this->oldPath, $value);

        $this->type = $this->typeName($page);
    }

    public function updatedRss(UpdatePageRss $action, bool $value)
    {
        $action->__invoke($this->oldPath, $value);
    }

    public function updatedPublishedAt(UpdatePagePublishedAt $action, ?string $value)
    {
        $page = $action->__invoke($this->oldPath, $value);

        $this->published_at = $this->toInputDate($page->published_at);
    }

    public function updatedRevisedAt(UpdatePageRevisedAt $action, ?string $value)
    {
        $page = $action->__invoke($this->oldPath, $value);

        $this->revised_at = $this->toInputDate($page->revised_at);
    }

    public function addTag(AddPageTag $addTagAction, string $tag)
    {
        if (trim($tag) === '') {
            return;
        }

        $page = $addTagAction->__invoke($this->oldPath, $tag);

        $this->tags = $page->tags;
    }

    public function removeTag(RemovePageTag $removeTagAction, int $index)
    {
        $page = $removeTagAction->__invoke($this->oldPath, $index);

        $this->tags = $page->tags;
    }

    public function publish(PublishPage $publishPage)
    {
        $page = $publishPage->__invoke($this->oldPath);

        $this->published_at = $this->toInputDate($page->published_at);
    }

    public function unpublish(UnpublishPage $unpublishPage)
    {
        $unpublishPage->__invoke($this->oldPath);
    }

    public function delete(DeletePage $deletePage)
    {
        $deletePage->__invoke($this->oldPath);

        return redirect()->route('pages.index', [
            'directory' => Directory::containing($this->oldPath)->path,
        ]);
    }

    public function updatedNewAssets(UploadAsset $uploadAsset)
    {
        $newAssets = $uploadAsset->__invoke($this->oldPath, $this->newAssets);

        $this->assets = Arr::sort(
            array_values([...$this->assets, ...$newAssets]),
            fn ($asset) => $asset['filename'],
        );

        $this->newAssets = [];
    }

    public function deleteAsset(DeleteAsset $deleteAsset, string $filename)
    {
        $deleteAsset->__invoke($this->oldPath, $filename);

        $this->assets = array_filter($this->assets, fn ($a) => $a['filename'] !== $filename)
            |> array_values(...);

        if ($this->cover_image === $filename) {
            $this->cover_image = null;
        }
    }

    public function setCoverImage(ChangePageCoverImage $changePageCoverImage, string $filename)
    {
        $page = $changePageCoverImage->__invoke($this->oldPath, $filename);

        $this->cover_image = $page->cover_image;
    }

    private function toInputDate(?Carbon $date): ?string
    {
        return $date?->format(self::DATETIME_INPUT_FORMAT);
    }

    private function typeName(Page $page): ?string
    {
        if ($page->type === null) {
            return null;
        }

        return app(TypeRepository::class)->find($page->type)?->name ?? $page->type;
    }
};
