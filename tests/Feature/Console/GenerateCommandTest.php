<?php

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;

beforeEach(fn () => initializeSite());

test('generates the static site', function () {
    aPublishedPage(
        'Hello World',
        'hello-world',
        content: '# Hello World',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
        rss: true,
    );

    aPage('Draft Page', 'draft-page', content: 'This is a draft', created_at: Carbon::parse('2025-02-01'));

    artisan('pluma:generate')
        ->expectsOutputToContain('Generating static site')
        ->assertSuccessful();

    expect('site/index.html')->toExistOnDisk()
        ->and('site/404.html')->toExistOnDisk()
        ->and('site/hello-world/index.html')->toExistOnDisk()
        ->and('site/draft-page')->toBeMissingFromDisk();
});

test('generates RSS feed when pages have rss enabled', function () {
    config(['pluma.rss.enabled' => true]);

    aPublishedPage(
        'Hello World',
        'hello-world',
        content: '# Hello World',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
        rss: true,
    );

    aPage('Draft Page', 'draft-page', content: 'This is a draft', created_at: Carbon::parse('2025-02-01'));

    artisan('pluma:generate')
        ->assertSuccessful();

    expect('site/feed.xml')->toExistOnDisk();

    $rss = disk()->get('site/feed.xml');

    expect($rss)->toContain('<title>Hello World</title>')
        ->and($rss)->not->toContain('Draft Page');
});

test('copies resource files to site directory', function () {
    artisan('pluma:generate')
        ->assertSuccessful();

    expect('site/styles.css')->toExistOnDisk()
        ->and('site/scripts.js')->toExistOnDisk();
});

test('generates tag pages with their posts', function () {
    config()->set('pluma.tags.create_pages', true);

    aPublishedPage(
        'Hello World',
        'hello-world',
        content: '# Hello World',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
        tags: ['laravel'],
    );

    aTag('Laravel');

    artisan('pluma:generate')
        ->assertSuccessful();

    expect('site/tags/laravel/index.html')->toExistOnDisk()
        ->and(disk()->get('site/tags/laravel/index.html'))
        ->toContain('Laravel')
        ->toContain('Hello World');
});

test('links page tags to their tag page when create_tag_pages is enabled', function () {
    config()->set('pluma.tags.create_pages', true);

    aTag('Laravel', slug: 'framework');

    aPublishedPage(
        'Hello World',
        'hello-world',
        content: '# Hello World',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
        tags: ['laravel'],
    );

    artisan('pluma:generate')
        ->assertSuccessful();

    $html = disk()->get('site/hello-world/index.html');

    expect($html)->toContain('href="http://127.0.0.1:8001/tags/framework/">Laravel</a>');
});

test('does not link page tags when create_tag_pages is disabled', function () {
    config()->set('pluma.tags.create_pages', false);

    aTag('Laravel');

    aPublishedPage(
        'Hello World',
        'hello-world',
        content: '# Hello World',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
        tags: ['laravel'],
    );

    artisan('pluma:generate')
        ->assertSuccessful();

    $html = disk()->get('site/hello-world/index.html');

    expect($html)->toContain('Laravel')
        ->not->toContain('/tags/laravel/');
});

test('optimizes image assets and copies the rest of the assets when generating', function () {
    aPublishedPage(
        'Hello World',
        'hello-world',
        content: '# Hello World',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
    );

    $photo = UploadedFile::fake()->image('photo.jpg', 3000, 2000)->getContent();
    disk()->put('assets/hello-world/photo.jpg', $photo);
    disk()->put('assets/hello-world/notes.txt', 'text content');

    artisan('pluma:generate')
        ->assertSuccessful();

    expect('site/hello-world/photo.jpg')->toExistOnDisk()
        ->and(disk()->size('site/hello-world/photo.jpg'))->toBeLessThan(disk()->size('assets/hello-world/photo.jpg'))
        ->and(disk()->get('site/hello-world/notes.txt'))->toBe('text content');
});

test('renders the cover image above the title when the page has one', function () {
    aPublishedPage(
        'Hello World',
        'hello-world',
        content: '# Hello World',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
        cover_image: 'header image.png',
    );

    artisan('pluma:generate')
        ->assertSuccessful();

    $html = disk()->get('site/hello-world/index.html');

    expect($html)->toContain('<img src="header%20image.png" alt="header image.png">')
        ->and(strpos($html, '<img src="header%20image.png"'))->toBeLessThan(strpos($html, '<h1>Hello World</h1>'));
});

test('does not render a cover image when the page has none', function () {
    aPublishedPage(
        'Hello World',
        'hello-world',
        content: 'Some content',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
    );

    artisan('pluma:generate')
        ->assertSuccessful();

    $html = disk()->get('site/hello-world/index.html');

    expect($html)->not->toContain('<img');
});

test('optimizes the site cover image and renders it above the title in the index', function () {
    config(['pluma.url' => 'https://example.com', 'pluma.title' => 'My Site', 'pluma.cover_image' => 'site cover.jpg']);

    disk()->put('assets/site cover.jpg', UploadedFile::fake()->image('site cover.jpg', 3000, 2000)->getContent());

    artisan('pluma:generate')
        ->assertSuccessful();

    $html = disk()->get('site/index.html');

    expect('site/site cover.jpg')->toExistOnDisk()
        ->and(disk()->size('site/site cover.jpg'))->toBeLessThan(disk()->size('assets/site cover.jpg'))
        ->and($html)->toContain('<img src="https://example.com/site%20cover.jpg" alt="My Site">')
        ->and(strpos($html, '<img src="https://example.com/site%20cover.jpg"'))->toBeLessThan(strpos($html, '<h1>My Site</h1>'));
});

test('does not render a site cover image when none is configured', function () {
    config(['pluma.title' => 'My Site', 'pluma.cover_image' => '']);

    artisan('pluma:generate')
        ->assertSuccessful();

    expect(disk()->get('site/index.html'))->not->toContain('<img');
});

test('ignores a site cover image whose file is missing', function () {
    config(['pluma.cover_image' => 'missing.png']);

    artisan('pluma:generate')
        ->assertSuccessful();

    expect('site/missing.png')->toBeMissingFromDisk();
});

test('renders markdown content as html', function () {
    aPublishedPage(
        'Hello World',
        'hello-world',
        content: '# Hello World',
        created_at: Carbon::parse('2025-01-01'),
        published_at: Carbon::parse('2025-01-15'),
    );

    artisan('pluma:generate')
        ->assertSuccessful();

    $html = disk()->get('site/hello-world/index.html');

    expect($html)->toContain('<h1>Hello World</h1>');
});

test('skips the pages with missing or invalid metadata and warns about their files', function (string $contents, string $reason) {
    aPublishedPage('Hello World', 'hello-world');
    disk()->put('pages/notes/broken.md', $contents);

    artisan('pluma:generate')
        ->expectsOutputToContain('Warning: skipped pages/notes/broken.md.')
        ->expectsOutputToContain($reason)
        ->assertSuccessful();

    expect('site/hello-world/index.html')->toExistOnDisk()
        ->and(disk()->get('site/index.html'))->toContain('Hello World')
        ->and('site/notes')->toBeMissingFromDisk();
})->with([
    'no metadata' => ['# Just content', 'Missing metadata: title, path, created_at.'],
    'an empty file' => ['', 'Missing metadata: title, path, created_at.'],
    'some metadata missing' => ["---\npath: notes/broken\ncreated_at: '2025-01-01'\n---\n", 'Missing metadata: title.'],
    'invalid YAML' => ["---\ntitle: [Broken\n---\n", 'Invalid metadata:'],
    'metadata that is not a list of values' => ["---\nBroken\n---\n", 'a value has the wrong type'],
    'an invalid date' => ["---\ntitle: Broken\npath: notes/broken\ncreated_at: someday\n---\n", 'Invalid metadata:'],
]);

test('does not warn when every page can be generated', function () {
    aPublishedPage('Hello World', 'hello-world');

    artisan('pluma:generate')
        ->doesntExpectOutputToContain('skipped')
        ->assertSuccessful();
});

test('skips the tags with invalid metadata and warns about their files', function () {
    config()->set('pluma.tags.create_pages', true);

    aTag('Laravel');
    aPublishedPage('Hello World', 'hello-world', tags: ['laravel', 'broken']);
    disk()->put('tags/broken.md', "---\nname: [Broken\n---\n");

    artisan('pluma:generate')
        ->expectsOutputToContain('Warning: skipped tags/broken.md. Invalid metadata:')
        ->assertSuccessful();

    expect('site/hello-world/index.html')->toExistOnDisk()
        ->and('site/tags/laravel/index.html')->toExistOnDisk()
        ->and('site/tags/broken')->toBeMissingFromDisk();
});

test('fails without generating anything when there is no site', function () {
    Storage::fake('current');

    artisan('pluma:generate')
        ->expectsOutputToContain('There is no Pluma site in')
        ->assertFailed();

    expect(disk()->allFiles())->toBe([]);
});
