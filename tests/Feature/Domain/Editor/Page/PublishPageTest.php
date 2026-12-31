<?php

use App\Domain\Editor\Page\PublishPage;
use Carbon\Carbon;

test('publish page sets published_at and syncs site generation', function () {
    $page = aPage('Test Page', 'test-page');

    $action = app(PublishPage::class);

    $result = $action((string) $page->path);

    expect($result->isPublished())->toBeTrue()
        ->and($result->published_at)->not->toBeNull();
});

test('publish page keeps the published_at it already had', function () {
    aPage('Test Page', 'test-page', published_at: Carbon::parse('2025-01-01 10:00:00'));

    $result = app(PublishPage::class)('test-page');

    expect($result->isPublished())->toBeTrue()
        ->and($result->published_at->format('Y-m-d H:i'))->toBe('2025-01-01 10:00');
});

test('publish page always syncs site generation', function () {
    $page = aPage('Test Page', 'test-page');

    $action = app(PublishPage::class);

    $result = $action((string) $page->path);

    expect($result->isPublished())->toBeTrue()
        ->and("site/{$page->path}")->toExistOnDisk();
});

test('publish page adds it to the pages of its tags', function () {
    config()->set('pluma.tags.create_pages', true);

    aTag('Laravel');
    aPage('Test Page', 'test-page', tags: ['laravel']);

    app(PublishPage::class)('test-page');

    expect(disk()->get('site/tags/laravel/index.html'))->toContain('Test Page');
});
