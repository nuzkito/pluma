<?php

use Livewire\Livewire;

test('creates a directory at the root and redirects to the index', function () {
    Livewire::test('pages::page.create-directory')
        ->set('name', 'projects')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('pages.index', ['directory' => '']);

    expect('pages/projects')->toExistOnDisk();
});

test('creates a directory inside the current directory', function () {
    disk()->makeDirectory('pages/posts');

    Livewire::withQueryParams(['directory' => 'posts'])
        ->test('pages::page.create-directory')
        ->set('name', '2025')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('pages.index', ['directory' => 'posts']);

    expect('pages/posts/2025')->toExistOnDisk();
});

test('rejects an invalid directory name', function () {
    Livewire::test('pages::page.create-directory')
        ->set('name', 'Invalid Name!')
        ->call('create')
        ->assertHasErrors('name');

    expect('pages/Invalid Name!')->toBeMissingFromDisk();
});

test('rejects a duplicate directory', function () {
    disk()->makeDirectory('pages/posts');

    Livewire::test('pages::page.create-directory')
        ->set('name', 'posts')
        ->call('create')
        ->assertHasErrors('name');
});

test('the create directory page resolves', function () {
    $this->get('/directories/create')
        ->assertSuccessful()
        ->assertSee('New directory');
});

test('the create directory page keeps the directory it was opened from', function () {
    disk()->makeDirectory('pages/posts/2025');

    $this->get(route('directories.create', ['directory' => 'posts/2025']))
        ->assertSuccessful()
        ->assertSee('posts/2025')
        ->assertSee(route('pages.index', ['directory' => 'posts/2025']), escape: false);
});

test('the index links to the create directory page for the current directory', function () {
    disk()->makeDirectory('pages/posts');

    Livewire::test('pages::page.index', ['directory' => 'posts'])
        ->assertSee(route('directories.create', ['directory' => 'posts']), escape: false);
});

test('creates a directory inside a numeric directory', function () {
    disk()->makeDirectory('pages/2025');

    Livewire::withQueryParams(['directory' => '2025'])
        ->test('pages::page.create-directory')
        ->set('name', 'january')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirectToRoute('pages.index', ['directory' => '2025']);

    expect('pages/2025/january')->toExistOnDisk();
});

test('rejects the directory of the tag pages', function (string $tagsPath, string $directory, string $name) {
    config()->set('pluma.tags.pages_path', $tagsPath);

    Livewire::withQueryParams(['directory' => $directory])
        ->test('pages::page.create-directory')
        ->set('name', $name)
        ->call('create')
        ->assertHasErrors('name');

    expect("pages/$directory/$name")->toBeMissingFromDisk();
})->with([
    'at the root' => ['tags', '', 'tags'],
    'nested in another directory' => ['blog/tags', 'blog', 'tags'],
    'inside the tag pages' => ['tags', 'tags', 'laravel'],
]);

test('creates a directory with the name of the tag pages in another directory', function () {
    Livewire::withQueryParams(['directory' => 'posts'])
        ->test('pages::page.create-directory')
        ->set('name', 'tags')
        ->call('create')
        ->assertHasNoErrors();

    expect('pages/posts/tags')->toExistOnDisk();
});
