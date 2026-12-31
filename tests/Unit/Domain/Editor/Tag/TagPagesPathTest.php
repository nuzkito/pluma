<?php

use App\Domain\Editor\Tag\TagPagesPath;

test('reserves the path of the tag pages and the ones nested under it', function (string $tagsPath, string $path, bool $reserved) {
    config()->set('pluma.tags.pages_path', $tagsPath);

    expect(TagPagesPath::reserves($path))->toBe($reserved);
})->with([
    'the same path' => ['tags', 'tags', true],
    'a nested path' => ['tags', 'tags/laravel', true],
    'surrounding slashes in the setting' => ['/tags/', 'tags', true],
    'a path that starts the same' => ['tags', 'tags-and-types', false],
    'the same name in another directory' => ['tags', 'posts/tags', false],
    'a parent of the path' => ['blog/tags', 'blog', false],
    'an empty setting' => ['', 'tags', false],
]);
