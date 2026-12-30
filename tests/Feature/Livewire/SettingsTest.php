<?php

use App\Domain\Generator\SiteGenerator;
use App\Domain\Settings\SiteConfigLoader;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

test('renders the grouped settings form', function () {
    Livewire::test('pages::settings')
        ->assertOk()
        ->assertSee('General')
        ->assertSee('Tags')
        ->assertSee('RSS')
        ->assertSee('Embedding')
        ->assertSee('Create tag pages')
        ->assertSee('Allowed domains');
});

test('shows the description of each setting', function () {
    Livewire::test('pages::settings')
        ->assertSee('The public URL to preview the generated site.')
        ->assertSee('Generate a page for each tag listing the pages tagged with it.')
        ->assertSee('Domains that embedded content may be loaded from, one per line.');
});

test('loads current config values into the form', function () {
    config([
        'pluma.title' => 'My Site',
        'pluma.tags.create_pages' => true,
        'pluma.tags.pages_path' => 'topics',
        'pluma.embedding.allowed_domains' => ['youtube.com', 'github.com'],
    ]);

    Livewire::test('pages::settings')
        ->assertSet('values.title', 'My Site')
        ->assertSet('values.tags.create_pages', true)
        ->assertSet('values.tags.pages_path', 'topics')
        ->assertSet('values.embedding.allowed_domains', "youtube.com\ngithub.com");
});

test('saves each value to pluma-settings.json as it changes, with grouped structure', function () {
    Livewire::test('pages::settings')
        ->set('values.title', 'New Title')
        ->set('values.description', 'A description')
        ->set('values.tags.create_pages', true)
        ->set('values.tags.pages_path', 'topics')
        ->set('values.rss.enabled', true)
        ->set('values.embedding.enabled', true)
        ->set('values.embedding.allowed_domains', "youtube.com\nx.com")
        ->assertHasNoErrors();

    $saved = json_decode(disk()->get('pluma-settings.json'), true);

    expect($saved)->toMatchArray([
        'title' => 'New Title',
        'description' => 'A description',
        'tags' => ['create_pages' => true, 'pages_path' => 'topics'],
        'rss' => ['enabled' => true],
        'embedding' => ['enabled' => true, 'allowed_domains' => ['youtube.com', 'x.com']],
    ]);
});

test('an invalid value is not saved and does not block the rest of the settings', function () {
    $url = config('pluma.url');

    Livewire::test('pages::settings')
        ->set('values.url', 'not-a-url')
        ->assertHasErrors(['values.url'])
        ->set('values.title', 'New Title')
        ->assertHasErrors(['values.url'])
        ->assertHasNoErrors(['values.title']);

    $saved = json_decode(disk()->get('pluma-settings.json'), true);

    expect($saved['title'])->toBe('New Title')
        ->and($saved['url'])->toBe($url);
});

test('ignores values for a setting that does not exist', function () {
    $settings = disk()->get('pluma-settings.json');

    Livewire::test('pages::settings')
        ->set('values.unknown', 'value')
        ->assertHasNoErrors();

    expect(disk()->get('pluma-settings.json'))->toBe($settings);
});

test('saving updates the live config', function () {
    Livewire::test('pages::settings')
        ->set('values.tags.create_pages', true)
        ->set('values.tags.pages_path', 'topics')
        ->assertHasNoErrors();

    expect(config('pluma.tags.create_pages'))->toBeTrue()
        ->and(config('pluma.tags.pages_path'))->toBe('topics');
});

test('validates that urls are required and valid', function () {
    Livewire::test('pages::settings')
        ->set('values.url', 'not-a-url')
        ->assertHasErrors(['values.url']);
});

test('rejects an invalid language tag', function () {
    Livewire::test('pages::settings')
        ->set('values.language', 'not a language')
        ->assertHasErrors(['values.language']);
});

test('rejects an invalid x username', function (string $key) {
    Livewire::test('pages::settings')
        ->set("values.$key", 'not a username!')
        ->assertHasErrors(["values.$key"]);
})->with(['twitter.site', 'twitter.creator']);

test('saves the metadata of the site', function () {
    Livewire::test('pages::settings')
        ->set('values.language', 'es-ES')
        ->set('values.author', 'Jane Doe')
        ->set('values.twitter.site', '@pluma')
        ->assertHasNoErrors();

    $saved = json_decode(disk()->get('pluma-settings.json'), true);

    expect($saved['language'])->toBe('es-ES')
        ->and($saved['author'])->toBe('Jane Doe')
        ->and($saved['twitter']['site'])->toBe('@pluma');
});

test('accepts an svg favicon', function () {
    Livewire::test('pages::settings')
        ->set('newImages.favicon', UploadedFile::fake()->createWithContent('favicon.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'))
        ->assertHasNoErrors()
        ->assertSet('images.favicon', 'favicon.svg');
});

test('rejects a favicon that is not a png, svg or ico file', function () {
    Livewire::test('pages::settings')
        ->set('newImages.favicon', UploadedFile::fake()->image('favicon.jpg'))
        ->assertHasErrors(['newImages.favicon'])
        ->assertSet('images.favicon', '');
});

describe('tag pages path', function () {
    test('keeps the assets of the tags in place', function () {
        aTag('Laravel');

        disk()->put('assets/tags/laravel/cover.png', 'image');

        Livewire::test('pages::settings')
            ->set('values.tags.pages_path', 'topics')
            ->assertHasNoErrors();

        expect('assets/tags/laravel/cover.png')->toExistOnDisk()
            ->and('assets/topics')->toBeMissingFromDisk()
            ->and('tags/laravel.md')->toExistOnDisk();
    });

    test('regenerates the tag pages in the new directory of the site', function () {
        config()->set('pluma.tags.create_pages', true);

        aTag('Laravel');
        app(SiteGenerator::class)->generateTagPage('laravel');

        Livewire::test('pages::settings')
            ->set('values.tags.create_pages', true)
            ->set('values.tags.pages_path', 'topics')
            ->assertHasNoErrors();

        expect('site/topics/laravel/index.html')->toExistOnDisk()
            ->and('site/tags')->toBeMissingFromDisk();
    });

    test('regenerates the pages so their tag links point to the new directory', function () {
        config()->set('pluma.tags.create_pages', true);

        aTag('Laravel');
        aPublishedPage(
            'Tagged Post',
            'tagged-post',
            content: '# Tagged',
            created_at: Carbon::parse('2025-01-01'),
            published_at: Carbon::parse('2025-01-15'),
            tags: ['laravel'],
        );

        Livewire::test('pages::settings')
            ->set('values.tags.create_pages', true)
            ->set('values.tags.pages_path', 'topics')
            ->assertHasNoErrors();

        expect(disk()->get('site/tagged-post/index.html'))
            ->toContain('/topics/laravel/')
            ->not->toContain('/tags/laravel/');
    });

    test('rejects a path that collides with an existing directory', function () {
        aTag('Laravel');

        disk()->makeDirectory('pages/topics');

        Livewire::test('pages::settings')
            ->set('values.tags.pages_path', 'topics')
            ->assertHasErrors('values.tags.pages_path');

        $saved = json_decode(disk()->get('pluma-settings.json'), true);

        expect($saved['tags']['pages_path'])->toBe('tags');
    });
});

describe('create tag pages', function () {
    test('enabling it generates the page of every tag', function () {
        aTag('Laravel');

        Livewire::test('pages::settings')
            ->set('values.tags.create_pages', true)
            ->assertHasNoErrors();

        expect('site/tags/laravel/index.html')->toExistOnDisk();
    });

    test('disabling it removes the page of every tag and the links to them', function () {
        config()->set('pluma.tags.create_pages', true);

        aTag('Laravel');
        aPublishedPage('Tagged Post', 'tagged-post', tags: ['laravel']);
        app(SiteGenerator::class)->generateAll();

        Livewire::test('pages::settings')
            ->set('values.tags.create_pages', false)
            ->assertHasNoErrors();

        expect('site/tags/laravel')->toBeMissingFromDisk()
            ->and(disk()->get('site/tagged-post/index.html'))->not->toContain('/tags/laravel/');
    });
});

describe('cover image', function () {
    test('uploading a cover image stores it in the assets directory', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png'))
            ->assertHasNoErrors()
            ->assertSet('images.cover_image', 'cover.png')
            ->assertSet('newImages.cover_image', null);

        expect('assets/cover.png')->toExistOnDisk();
    });

    test('uploading a cover image through the livewire upload flow stores it', function () {
        Livewire::test('pages::settings')
            ->upload('newImages.cover_image', [UploadedFile::fake()->image('cover.png')])
            ->assertHasNoErrors()
            ->assertSet('images.cover_image', 'cover.png');

        expect('assets/cover.png')->toExistOnDisk();
    });

    test('uploading a cover image saves it to the settings file right away', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png'));

        $saved = json_decode(disk()->get('pluma-settings.json'), true);

        expect($saved['cover_image'])->toBe('cover.png')
            ->and(config('pluma.cover_image'))->toBe('cover.png');
    });

    test('removing the cover image saves the empty value right away', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png'))
            ->call('removeImage', 'cover_image');

        $saved = json_decode(disk()->get('pluma-settings.json'), true);

        expect($saved['cover_image'])->toBe('')
            ->and(config('pluma.cover_image'))->toBe('');
    });

    test('uploading a cover image copies it to the generated site', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png'));

        expect('site/cover.png')->toExistOnDisk();
    });

    test('uploading a new cover image deletes the previous one', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('old.png'))
            ->set('newImages.cover_image', UploadedFile::fake()->image('new.png'))
            ->assertSet('images.cover_image', 'new.png');

        expect('assets/old.png')->toBeMissingFromDisk()
            ->and('site/old.png')->toBeMissingFromDisk()
            ->and('assets/new.png')->toExistOnDisk();
    });

    test('replacing the cover image with a file of the same name keeps the new file', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png', 10, 10))
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png', 200, 200))
            ->assertSet('images.cover_image', 'cover.png');

        expect('assets/cover.png')->toExistOnDisk()
            ->and('site/cover.png')->toExistOnDisk()
            ->and(getimagesize(disk()->path('assets/cover.png'))[0])->toBe(200);
    });

    test('removing the cover image clears the value and deletes the file', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png'))
            ->call('removeImage', 'cover_image')
            ->assertSet('images.cover_image', '');

        expect('assets/cover.png')->toBeMissingFromDisk()
            ->and('site/cover.png')->toBeMissingFromDisk();
    });

    test('setting the upload back to null keeps the current cover image', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png'))
            ->set('newImages.cover_image', null)
            ->assertHasNoErrors()
            ->assertSet('images.cover_image', 'cover.png');

        $saved = json_decode(disk()->get('pluma-settings.json'), true);

        expect($saved['cover_image'])->toBe('cover.png')
            ->and('assets/cover.png')->toExistOnDisk()
            ->and('site/cover.png')->toExistOnDisk();
    });

    test('rejects files that are not images', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->create('notes.txt', 10))
            ->assertHasErrors(['newImages.cover_image']);

        expect('assets/notes.txt')->toBeMissingFromDisk();
    });

    test('rejects images bigger than the upload limit', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('huge.png')->size(12289))
            ->assertHasErrors(['newImages.cover_image']);

        expect('assets/huge.png')->toBeMissingFromDisk();
    });

    test('saving stores the cover image filename and regenerates the index', function () {
        Livewire::test('pages::settings')
            ->set('values.title', 'My Site')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png'))
            ->assertHasNoErrors();

        $saved = json_decode(disk()->get('pluma-settings.json'), true);

        expect($saved['cover_image'])->toBe('cover.png')
            ->and(config('pluma.cover_image'))->toBe('cover.png')
            ->and(disk()->get('site/index.html'))->toContain('<img src="http://127.0.0.1:8001/cover.png" alt="My Site">');
    });
});

describe('image settings', function () {
    test('keys the upload field and its preview by the setting key', function () {
        Livewire::test('pages::settings')
            ->set('newImages.cover_image', UploadedFile::fake()->image('cover.png'))
            ->assertSeeHtml('id="setting-cover-image-input"')
            ->assertSeeHtml('id="setting-cover-image-preview"')
            ->assertSeeHtml('wire:model="newImages.cover_image"')
            ->assertSeeHtml("removeImage('cover_image')");
    });

    test('ignores uploads for a setting that is not an image', function () {
        config(['pluma.title' => 'My Site']);

        Livewire::test('pages::settings')
            ->set('newImages.title', UploadedFile::fake()->image('cover.png'))
            ->assertHasNoErrors();

        expect('assets/cover.png')->toBeMissingFromDisk()
            ->and(config('pluma.title'))->toBe('My Site');
    });

    test('ignores removals for a setting that is not an image', function () {
        Livewire::test('pages::settings')
            ->call('removeImage', 'title')
            ->assertHasNoErrors();

        $saved = json_decode(disk()->get('pluma-settings.json'), true);

        expect($saved['title'])->not->toBe('');
    });
});

describe('syntax highlighting theme', function () {
    test('offers every available theme', function () {
        Livewire::test('pages::settings')
            ->assertSee('Syntax highlighting')
            ->assertSeeHtml('value="dracula"')
            ->assertSeeHtml('value="github-dark-default"')
            ->assertSet('values.highlight.theme', 'highlight-light-lite');
    });

    test('previews the selected theme', function () {
        Livewire::test('pages::settings')
            ->assertSeeHtml('id="highlight-theme-preview"')
            ->assertSeeHtml('<span style="color: #4285F4;">final</span>')
            ->set('values.highlight.theme', 'dracula')
            ->assertSeeHtml('background-color: #282A36;')
            ->assertSeeHtml('<span style="color: #FF79C6;">final</span>');
    });

    test('previews the default theme when the selected one does not exist', function () {
        Livewire::test('pages::settings')
            ->set('values.highlight.theme', 'unknown')
            ->assertSeeHtml('<span style="color: #4285F4;">final</span>');
    });

    test('saves the selected theme', function () {
        Livewire::test('pages::settings')
            ->set('values.highlight.theme', 'dracula')
            ->assertHasNoErrors();

        $saved = json_decode(disk()->get('pluma-settings.json'), true);

        expect($saved['highlight']['theme'])->toBe('dracula')
            ->and(config('pluma.highlight.theme'))->toBe('dracula');
    });

    test('rejects a theme that does not exist', function () {
        Livewire::test('pages::settings')
            ->set('values.highlight.theme', 'unknown')
            ->assertHasErrors(['values.highlight.theme']);
    });

    test('regenerates the pages with the new theme', function () {
        aPublishedPage('Code', 'code', content: "```php\n\$page = new Page();\n```");

        Livewire::test('pages::settings')
            ->set('values.highlight.theme', 'dracula')
            ->assertHasNoErrors();

        expect(disk()->get('site/code/index.html'))->toContain('<span style="color: #FF79C6;">new</span>');
    });
});

test('regenerates the pages when style tags are allowed', function () {
    aPublishedPage('Styled', 'styled', content: "<style>\np { color: red; }\n</style>");

    Livewire::test('pages::settings')
        ->set('values.html.allow_style_tags', true)
        ->assertHasNoErrors();

    expect(disk()->get('site/styled/index.html'))->toContain("<style>\np { color: red; }\n</style>");
});

test('regenerates the pages when iframes are allowed', function () {
    aPublishedPage('Framed', 'framed', content: '<iframe src="https://example.com"></iframe>');

    Livewire::test('pages::settings')
        ->set('values.html.allow_iframes', true)
        ->assertHasNoErrors();

    expect(disk()->get('site/framed/index.html'))->toContain('<iframe src="https://example.com"></iframe>');
});

test('regenerates the pages when script tags are allowed', function () {
    aPublishedPage('Scripted', 'scripted', content: "<script>\nconsole.log('hello');\n</script>");

    Livewire::test('pages::settings')
        ->set('values.html.allow_script_tags', true)
        ->assertHasNoErrors();

    expect(disk()->get('site/scripted/index.html'))->toContain("<script>\nconsole.log('hello');\n</script>");
});

test('a new site has post as the default type and every type of the site is offered', function () {
    app(SiteConfigLoader::class)->load();

    Livewire::test('pages::settings')
        ->assertSet('values.types.default', 'post')
        ->assertSeeHtmlInOrder(['No type', 'Page', 'Post']);
});

test('saves the default type', function (string $defaultType) {
    Livewire::test('pages::settings')
        ->set('values.types.default', $defaultType)
        ->assertHasNoErrors();

    expect(json_decode(disk()->get('pluma-settings.json'), true)['types']['default'])->toBe($defaultType)
        ->and(config('pluma.types.default'))->toBe($defaultType);
})->with(['a type' => 'page', 'no type' => '']);

test('rejects a default type that does not exist', function () {
    Livewire::test('pages::settings')
        ->set('values.types.default', 'recipe')
        ->assertHasErrors('values.types.default');
});

test('a default type that no longer exists shows as no type', function () {
    config()->set('pluma.types.default', 'recipe');

    Livewire::test('pages::settings')
        ->assertSet('values.types.default', '');
});

test('a site without a default type in its settings has no type', function () {
    disk()->put('pluma-settings.json', json_encode(['title' => 'Old Site']));

    app(SiteConfigLoader::class)->load();

    Livewire::test('pages::settings')
        ->assertSet('values.types.default', '');
});
