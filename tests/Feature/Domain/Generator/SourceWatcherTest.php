<?php

use App\Domain\Generator\SourceWatcher;

test('reports nothing while the files do not change', function () {
    $watcher = app(SourceWatcher::class);

    expect($watcher->hasSettledChanges())->toBeFalse()
        ->and($watcher->hasSettledChanges())->toBeFalse();
});

test('reports a new file once, after it settles', function (string $path) {
    $watcher = app(SourceWatcher::class);

    disk()->put($path, 'content');

    expect($watcher->hasSettledChanges())->toBeFalse()
        ->and($watcher->hasSettledChanges())->toBeTrue()
        ->and($watcher->hasSettledChanges())->toBeFalse();
})->with([
    'template' => 'views/partials/header.blade.php',
    'css' => 'resources/css/theme.css',
    'js' => 'resources/app.js',
    'image' => 'assets/hello-world/photo.jpg',
]);

test('waits for a file that is still being written', function () {
    $watcher = app(SourceWatcher::class);

    disk()->put('assets/photo.jpg', 'half');
    expect($watcher->hasSettledChanges())->toBeFalse();

    disk()->put('assets/photo.jpg', 'half and the rest');
    expect($watcher->hasSettledChanges())->toBeFalse()
        ->and($watcher->hasSettledChanges())->toBeTrue();
});

test('reports a file modified without changing its size', function () {
    $watcher = app(SourceWatcher::class);

    touch(disk()->path('resources/styles.css'), time() + 10);
    $watcher->hasSettledChanges();

    expect($watcher->hasSettledChanges())->toBeTrue();
});

test('reports a deleted file', function () {
    $watcher = app(SourceWatcher::class);

    disk()->delete('resources/styles.css');
    $watcher->hasSettledChanges();

    expect($watcher->hasSettledChanges())->toBeTrue();
});

test('ignores the files the editor or the generator write', function (string $path) {
    $watcher = app(SourceWatcher::class);

    disk()->put($path, 'content');
    $watcher->hasSettledChanges();

    expect($watcher->hasSettledChanges())->toBeFalse();
})->with(['pages/hello-world.md', 'tags/laravel.md', 'pluma-settings.json', 'site/index.html']);

test('works on a site without any of the watched directories', function () {
    foreach (['views', 'resources', 'assets'] as $directory) {
        disk()->deleteDirectory($directory);
    }

    expect(app(SourceWatcher::class)->hasSettledChanges())->toBeFalse();
});
