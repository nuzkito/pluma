<?php

use App\Domain\Editor\Page\PublishPage;
use App\Domain\Editor\Page\UnpublishPage;

test('unpublish page turns it into a draft, keeps published_at and syncs site generation', function () {
    $page = aPage('Test Page', 'test-page');

    app(PublishPage::class)((string) $page->path);

    expect("site/{$page->path}")->toExistOnDisk();

    $action = app(UnpublishPage::class);
    $action((string) $page->path);

    $updated = repository()->findByPath((string) $page->path);

    expect($updated->isDraft())->toBeTrue()
        ->and($updated->published_at)->not->toBeNull();

    expect("site/{$page->path}")->toBeMissingFromDisk();
});

test('unpublish regenerates index', function () {
    $page = aPage('Test Page', 'test-page');

    app(PublishPage::class)((string) $page->path);

    expect(disk()->get('site/index.html'))->toContain($page->title);

    $action = app(UnpublishPage::class);
    $action((string) $page->path);

    expect(disk()->get('site/index.html'))->not->toContain($page->title);
});

test('unpublish keeps the nested pages in the generated site', function () {
    aPage('Blog', 'blog');
    aPage('Post', 'blog/post');
    disk()->put('assets/blog/post/photo.txt', 'post');

    app(PublishPage::class)('blog');
    app(PublishPage::class)('blog/post');

    app(UnpublishPage::class)('blog');

    expect('site/blog/index.html')->toBeMissingFromDisk()
        ->and('site/blog/post/index.html')->toExistOnDisk()
        ->and('site/blog/post/photo.txt')->toExistOnDisk();
});

test('unpublish removes the page from the pages of its tags', function () {
    config()->set('pluma.tags.create_pages', true);

    aTag('Laravel');
    aTag('PHP');
    aPage('Test Page', 'test-page', tags: ['laravel', 'php']);
    aPage('Other Page', 'other-page', tags: ['laravel']);

    app(PublishPage::class)('test-page');
    app(PublishPage::class)('other-page');

    expect(disk()->get('site/tags/laravel/index.html'))->toContain('Test Page')
        ->and(disk()->get('site/tags/php/index.html'))->toContain('Test Page');

    app(UnpublishPage::class)('test-page');

    expect(disk()->get('site/tags/laravel/index.html'))
        ->toContain('Other Page')
        ->not->toContain('Test Page')
        ->and(disk()->get('site/tags/php/index.html'))->not->toContain('Test Page');
});
