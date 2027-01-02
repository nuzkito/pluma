<?php

use App\Domain\Onboarding\CreateSite;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('current'));

test('creates the site from the template', function () {
    $result = app(CreateSite::class)('My site', '', 'en');

    expect($result)->toBeOk();

    foreach (Storage::disk('template')->allFiles() as $file) {
        expect($file)->toExistOnDisk();
    }

    expect(disk()->get('.gitignore'))->toContain('site/');
});

test('saves the given settings, keeping the defaults of the rest', function () {
    app(CreateSite::class)('Mi sitio', 'Un blog', 'es-ES');

    $defaults = json_decode(Storage::disk('template')->get('pluma-settings.json'), true);

    expect(app(SettingsRepository::class)->all())->toBe([
        ...$defaults,
        'title' => 'Mi sitio',
        'description' => 'Un blog',
        'language' => 'es-ES',
    ]);
});

test('generates the site with the given settings', function () {
    app(CreateSite::class)('Mi sitio', 'Un blog', 'es-ES');

    expect(disk()->get('site/index.html'))->toContain('<title>Mi sitio</title>', 'lang="es-ES"')
        ->and('site/styles.css')->toExistOnDisk();
});

test('keeps the files that are already in the directory', function () {
    disk()->put('.gitignore', 'notes.txt');
    disk()->put('views/404.blade.php', 'My own page');

    expect(app(CreateSite::class)('My site', '', 'en'))->toBeOk()
        ->and(disk()->get('.gitignore'))->toBe('notes.txt')
        ->and(disk()->get('views/404.blade.php'))->toBe('My own page')
        ->and('views/index.blade.php')->toExistOnDisk();
});

test('does not touch an existing site', function () {
    disk()->put('pluma-settings.json', '{"title": "Existing"}');

    expect(app(CreateSite::class)('My site', '', 'en'))->toBeError('There is already a site in this directory.')
        ->and(disk()->get('pluma-settings.json'))->toBe('{"title": "Existing"}')
        ->and('views')->toBeMissingFromDisk();
});

test('does not mark the site as created when its files cannot be written', function () {
    // A file named as a directory of the template prevents creating that directory.
    disk()->put('views', '');

    expect(app(CreateSite::class)('My site', '', 'en'))->toBeError()
        ->and('pluma-settings.json')->toBeMissingFromDisk();
});
