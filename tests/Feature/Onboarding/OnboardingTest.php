<?php

use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('current'));

test('every screen of the editor redirects to the onboarding when there is no site', function (string $url) {
    $this->get($url)->assertRedirectToRoute('onboarding');
})->with(['/', '/pages', '/pages/blog', '/pages/blog/edit', '/tags', '/types', '/settings', '/directories/create']);

test('the onboarding asks for the data of the site and shows where it will be created', function () {
    $this->get(route('onboarding'))
        ->assertSuccessful()
        ->assertSee('<title>Create your site - Editor</title>', escape: false)
        ->assertSee(disk()->path('/'))
        ->assertSeeInOrder(['Title', 'Description', 'Language', 'Create site'])
        ->assertDontSee(route('settings.index'));
});

test('creates the site and redirects to the editor', function () {
    Livewire::test('pages::onboarding')
        ->assertSet('language', 'en')
        ->set('title', 'Mi sitio')
        ->set('description', 'Un blog')
        ->set('language', 'es')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('pages.index');

    expect(json_decode(disk()->get('pluma-settings.json'), true))
        ->toMatchArray(['title' => 'Mi sitio', 'description' => 'Un blog', 'language' => 'es']);

    $this->get(route('pages.index'))->assertSuccessful();
});

test('does not create the site with invalid data', function (string $field, string $value) {
    Livewire::test('pages::onboarding')
        ->set('title', 'My site')
        ->set($field, $value)
        ->call('create')
        ->assertHasErrors($field)
        ->assertNoRedirect();

    expect(disk()->allFiles())->toBe([]);
})->with([
    'without title' => ['title', ''],
    'without language' => ['language', ''],
    'with an invalid language' => ['language', 'Spanish language'],
]);

test('shows an error when the site cannot be created', function () {
    disk()->put('views', '');

    Livewire::test('pages::onboarding')
        ->set('title', 'My site')
        ->call('create')
        ->assertHasErrors('site')
        ->assertSee('The site could not be created.')
        ->assertNoRedirect();
});

test('redirects to the editor when there is already a site', function () {
    disk()->put('pluma-settings.json', '{}');

    $this->get(route('onboarding'))->assertRedirectToRoute('pages.index');
});

test('keeps the site created from another tab', function () {
    $onboarding = Livewire::test('pages::onboarding')->set('title', 'My site');

    disk()->put('pluma-settings.json', '{"title": "Existing"}');

    $onboarding->call('create')->assertRedirectToRoute('pages.index');

    expect(disk()->get('pluma-settings.json'))->toBe('{"title": "Existing"}');
});
