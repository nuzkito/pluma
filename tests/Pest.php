<?php

use App\Domain\DocumentReader;
use App\Domain\Editor\Page\Markdown;
use App\Domain\Editor\Page\Page;
use App\Domain\Editor\Page\PagePath;
use App\Domain\Editor\Page\PageRepository as EditorPageRepository;
use App\Domain\Editor\Tag\Tag;
use App\Domain\Editor\Tag\TagRepository as EditorTagRepository;
use App\Domain\Editor\Type\Type;
use App\Domain\Editor\Type\TypeRepository;
use App\Domain\Error;
use App\Domain\Generator\Page\PageRepository as GeneratorPageRepository;
use App\Domain\Generator\Tag\TagRepository as GeneratorTagRepository;
use App\Domain\Ok;
use App\Domain\Settings\SiteConfigLoader;
use Carbon\Carbon;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\Filesystem as LocalFilesystem;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/*
|--------------------------------------------------------------------------
| Site Scaffold
|--------------------------------------------------------------------------
|
| Every test under these directories works against a freshly scaffolded site on a faked disk.
| Tests that need a bare disk instead scaffold it themselves and live outside of them.
|
*/

pest()->beforeEach(fn () => initializeSite())->in(
    'Feature/Domain/Editor',
    'Feature/Domain/Generator',
    'Feature/Domain/Settings',
    'Feature/Http',
    'Feature/Livewire',
);

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| Expectations that describe the two things nearly every test asserts on: the outcome of an
| action, and the files it left on the site disk.
|
*/

expect()->extend('toBeOk', function () {
    expect($this->value)->toBeInstanceOf(Ok::class);

    return $this;
});

expect()->extend('toBeError', function (?string $message = null) {
    expect($this->value)->toBeInstanceOf(Error::class);

    if ($message !== null) {
        expect($this->value->unwrapError())->toBe($message);
    }

    return $this;
});

expect()->extend('toExistOnDisk', function () {
    disk()->assertExists($this->value);

    return $this;
});

expect()->extend('toBeMissingFromDisk', function () {
    disk()->assertMissing($this->value);

    return $this;
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Scaffold a new site on a faked disk, and rebind the repositories that hold on to the old one.
 *
 * Copies the template directly, instead of creating the site as the onboarding does, to not generate it on every test.
 *
 * @param  string  $fakeDiskName  The directory under storage/framework/testing/disks that holds the site.
 */
function initializeSite(string $fakeDiskName = 'current'): void
{
    Storage::set('current', Storage::fake($fakeDiskName));
    (new LocalFilesystem)->copyDirectory(Storage::disk('template')->path('/'), Storage::disk('current')->path('/'));
    Storage::disk('current')->makeDirectory('pages');

    app()->instance(SiteConfigLoader::class, new SiteConfigLoader(Storage::disk('current')));
    app()->instance(EditorPageRepository::class, new EditorPageRepository(app(DocumentReader::class)));
    app()->instance(EditorTagRepository::class, new EditorTagRepository(reader: app(DocumentReader::class)));
    app()->instance(TypeRepository::class, new TypeRepository);
    app()->instance(GeneratorTagRepository::class, new GeneratorTagRepository(app(DocumentReader::class)));
    app()->instance(GeneratorPageRepository::class, new GeneratorPageRepository(app(GeneratorTagRepository::class), app(DocumentReader::class)));
}

function disk(): Filesystem
{
    return Storage::disk('current');
}

function repository(): EditorPageRepository
{
    return app(EditorPageRepository::class);
}

function tags(): EditorTagRepository
{
    return app(EditorTagRepository::class);
}

function types(): TypeRepository
{
    return app(TypeRepository::class);
}

/**
 * Build a draft page and save it to the repository.
 *
 * @param  array<int, string>  $tags
 */
function aPage(
    string $title = 'Test Page',
    ?string $path = null,
    string $content = '',
    ?Carbon $created_at = null,
    ?Carbon $published_at = null,
    bool $draft = true,
    ?Carbon $revised_at = null,
    bool $rss = false,
    array $tags = [],
    ?string $cover_image = null,
    ?string $type = null,
): Page {
    $page = new Page(
        title: $title,
        path: new PagePath($path ?? Str::slug($title)),
        content: new Markdown($content),
        created_at: $created_at ?? Carbon::now(),
        published_at: $published_at,
        draft: $draft,
        revised_at: $revised_at,
        rss: $rss,
        tags: $tags,
        cover_image: $cover_image,
        type: $type,
    );

    repository()->save($page);

    return $page;
}

/**
 * Build a published page and save it to the repository.
 *
 * @param  array<int, string>  $tags
 */
function aPublishedPage(
    string $title = 'Test Page',
    ?string $path = null,
    string $content = '',
    ?Carbon $created_at = null,
    ?Carbon $published_at = null,
    ?Carbon $revised_at = null,
    bool $rss = false,
    array $tags = [],
    ?string $cover_image = null,
    ?string $type = null,
): Page {
    return aPage(
        title: $title,
        path: $path,
        content: $content,
        created_at: $created_at,
        published_at: $published_at ?? Carbon::now(),
        draft: false,
        revised_at: $revised_at,
        rss: $rss,
        tags: $tags,
        cover_image: $cover_image,
        type: $type,
    );
}

/**
 * Build a tag and save it to the repository.
 */
function aTag(
    string $name,
    ?string $id = null,
    ?string $slug = null,
    string $content = '',
    ?Carbon $created_at = null,
    ?string $cover_image = null,
): Tag {
    $id ??= Str::slug($name);

    $tag = new Tag(
        id: $id,
        name: $name,
        slug: $slug ?? $id,
        content: new Markdown($content),
        created_at: $created_at ?? Carbon::now(),
        cover_image: $cover_image,
    );

    tags()->save($tag);

    return $tag;
}

/**
 * Build a type and save it to the repository.
 */
function aType(string $name, ?string $id = null): Type
{
    $type = new Type(id: $id ?? Str::slug($name), name: $name);

    types()->save($type);

    return $type;
}
