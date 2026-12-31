<?php

use Livewire\Livewire;

function toastHeading(string $heading): Closure
{
    return fn (string $event, array $params) => $params['slots']['heading'] === $heading;
}

test('opening the pages shows the valid ones and a toast with the file that has an error', function () {
    aPage('Valid Page', 'valid-page');
    disk()->put('pages/broken.md', '# Just content');

    Livewire::test('pages::page.index')
        ->assertSee('Valid Page')
        ->assertDispatched('toast-show', fn (string $event, array $params) => $params['slots'] === [
            'text' => 'The page was skipped. Missing metadata: title, path, created_at.',
            'heading' => 'Error in pages/broken.md',
        ] && $params['dataset']['variant'] === 'danger');
});

test('generating the site from the editor shows the toast once', function () {
    aPage('Valid Page', 'valid-page');
    disk()->put('pages/notes/broken.md', '# Just content');

    Livewire::test('pages::page.edit', ['path' => 'valid-page'])
        ->assertNotDispatched('toast-show')
        ->call('publish')
        ->assertDispatched('toast-show', toastHeading('Error in pages/notes/broken.md'))
        ->set('content', 'New content')
        ->assertNotDispatched('toast-show');

    expect('site/valid-page/index.html')->toExistOnDisk();
});

test('the toast is shown again on another screen', function () {
    disk()->put('pages/broken.md', '# Just content');

    Livewire::test('pages::page.index')->assertDispatched('toast-show');
    Livewire::test('pages::page.index')->assertDispatched('toast-show');
});

test('several files with errors share a toast', function () {
    disk()->put('pages/one.md', '# Just content');
    disk()->put('pages/two.md', '# Just content');

    Livewire::test('pages::page.index')
        ->assertDispatched('toast-show', toastHeading('Errors in 2 files'));
});

test('the toast waits for the next screen when the action redirects', function () {
    aPublishedPage('Valid Page', 'valid-page');
    disk()->put('pages/notes/broken.md', '# Just content');

    Livewire::test('pages::page.edit', ['path' => 'valid-page'])
        ->call('delete')
        ->assertRedirect();

    Livewire::test('pages::page.index')
        ->assertDispatched('toast-show', toastHeading('Error in pages/notes/broken.md'));
});

test('a new page does not overwrite a file with errors', function () {
    disk()->put('pages/draft.md', '# Just content');

    Livewire::test('create-draft')
        ->call('create')
        ->assertRedirectToRoute('pages.edit', 'draft-2');

    expect(disk()->get('pages/draft.md'))->toBe('# Just content');
});
