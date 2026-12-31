<?php

use App\Domain\Editor\Page\DeletePage;
use App\Domain\Editor\Page\PublishPage;
use App\Domain\Generator\SiteGenerator;

test('delete page removes it from repository', function () {
    $page = aPage('Test Page', 'test-page');

    $action = app(DeletePage::class);
    $action((string) $page->path);

    expect(repository()->findByPath((string) $page->path))->toBeNull();
});

test('delete page removes generated site files', function () {
    $page = aPage('Test Page', 'test-page');

    app(PublishPage::class)((string) $page->path);

    expect("site/{$page->path}")->toExistOnDisk();

    $action = app(DeletePage::class);
    $action((string) $page->path);

    expect("site/{$page->path}")->toBeMissingFromDisk();
});

test('delete page regenerates index when deleting published page', function () {
    $page1 = aPage('First Page', 'first-page');

    $page2 = aPage('Second Page', 'second-page');

    app(PublishPage::class)((string) $page1->path);
    app(PublishPage::class)((string) $page2->path);

    expect(disk()->get('site/index.html'))->toContain('first-page')
        ->and(disk()->get('site/index.html'))->toContain('second-page');

    $action = app(DeletePage::class);
    $action((string) $page1->path);

    expect(disk()->get('site/index.html'))->not->toContain('first-page')
        ->and(disk()->get('site/index.html'))->toContain('second-page');
});

test('delete page does not touch site files when deleting draft', function () {
    $page = aPage('Draft Page', 'draft-page');

    $action = app(DeletePage::class);
    $action((string) $page->path);

    expect("site/{$page->path}")->toBeMissingFromDisk();
});

test('delete page keeps the assets and the generated site of its nested pages', function () {
    aPage('Blog', 'blog');
    aPage('Post', 'blog/post');
    disk()->put('assets/blog/cover.txt', 'blog');
    disk()->put('assets/blog/post/photo.txt', 'post');

    app(PublishPage::class)('blog');
    app(PublishPage::class)('blog/post');

    app(DeletePage::class)('blog');

    expect('assets/blog/cover.txt')->toBeMissingFromDisk()
        ->and('site/blog/index.html')->toBeMissingFromDisk()
        ->and('site/blog/cover.txt')->toBeMissingFromDisk()
        ->and('pages/blog/post.md')->toExistOnDisk()
        ->and('assets/blog/post/photo.txt')->toExistOnDisk()
        ->and('site/blog/post/index.html')->toExistOnDisk()
        ->and('site/blog/post/photo.txt')->toExistOnDisk();
});

test('delete page removes it from the pages of its tags', function () {
    config()->set('pluma.tags.create_pages', true);

    aTag('Laravel');
    aPublishedPage('Test Page', 'test-page', tags: ['laravel']);

    app(SiteGenerator::class)->generateAll();

    expect(disk()->get('site/tags/laravel/index.html'))->toContain('Test Page');

    app(DeletePage::class)('test-page');

    expect(disk()->get('site/tags/laravel/index.html'))->not->toContain('Test Page');
});
