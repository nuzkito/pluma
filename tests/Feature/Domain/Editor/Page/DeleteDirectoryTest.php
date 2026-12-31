<?php

use App\Domain\Editor\Page\DeleteDirectory;
use App\Domain\Editor\Page\DeletePage;
use App\Domain\Editor\Page\PublishPage;
use App\Domain\Generator\SiteGenerator;

test('deletes an empty directory', function () {
    disk()->makeDirectory('pages/posts');

    expect(app(DeleteDirectory::class)('posts'))->toBeTrue()
        ->and('pages/posts')->toBeMissingFromDisk();
});

test('deletes the directory in the generated site', function () {
    $page = aPage('Post Page', 'posts/post-page');
    app(PublishPage::class)((string) $page->path);

    expect('site/posts')->toExistOnDisk();

    app(DeletePage::class)((string) $page->path);

    expect(app(DeleteDirectory::class)('posts'))->toBeTrue()
        ->and('site/posts')->toBeMissingFromDisk();
});

test('does not delete a directory holding pages', function () {
    aPage('Post Page', 'posts/post-page');

    expect(app(DeleteDirectory::class)('posts'))->toBeFalse()
        ->and('pages/posts')->toExistOnDisk();
});

test('does not delete a directory holding subdirectories', function () {
    disk()->makeDirectory('pages/posts/2025');

    expect(app(DeleteDirectory::class)('posts'))->toBeFalse()
        ->and('pages/posts')->toExistOnDisk();
});

test('does not delete the root directory', function (string $directory) {
    expect(app(DeleteDirectory::class)($directory))->toBeFalse()
        ->and('pages')->toExistOnDisk();
})->with(['', '/', '//', '.', './', '..', 'posts/..']);

test('ignores the surrounding slashes of a directory', function () {
    disk()->makeDirectory('pages/posts');

    expect(app(DeleteDirectory::class)('/posts/'))->toBeTrue()
        ->and('pages/posts')->toBeMissingFromDisk();
});

test('keeps the generated site of the page with the same path as the directory', function () {
    aPage('Blog', 'blog');
    disk()->put('assets/blog/cover.txt', 'blog');
    disk()->makeDirectory('pages/blog');
    app(PublishPage::class)('blog');

    expect(app(DeleteDirectory::class)('blog'))->toBeTrue()
        ->and('pages/blog')->toBeMissingFromDisk()
        ->and('site/blog/index.html')->toExistOnDisk()
        ->and('site/blog/cover.txt')->toExistOnDisk();
});

test('keeps the generated tag pages', function (string $tagsPath, string $directory) {
    config()->set('pluma.tags.create_pages', true);
    config()->set('pluma.tags.pages_path', $tagsPath);

    aTag('Laravel');
    app(SiteGenerator::class)->generateTagPage('laravel');
    disk()->makeDirectory("pages/$directory");

    expect(app(DeleteDirectory::class)($directory))->toBeTrue()
        ->and("pages/$directory")->toBeMissingFromDisk()
        ->and("site/$tagsPath/laravel/index.html")->toExistOnDisk();
})->with([
    'in the directory of the tag pages' => ['tags', 'tags'],
    'in a parent of that directory' => ['blog/tags', 'blog'],
    'in the directory of a tag' => ['tags', 'tags/laravel'],
]);

test('keeps the resources copied to the directory in the generated site', function () {
    disk()->put('resources/downloads/guide.txt', 'guide');
    app(SiteGenerator::class)->generateAll();
    disk()->makeDirectory('pages/downloads');

    expect(app(DeleteDirectory::class)('downloads'))->toBeTrue()
        ->and('site/downloads/guide.txt')->toExistOnDisk();
});
