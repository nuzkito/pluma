<?php

namespace App\Domain\Editor\Tag;

use Illuminate\Support\Str;

/**
 * The path of the site where the tag pages are generated, which no page or directory can use.
 */
class TagPagesPath
{
    /**
     * Whether the given path is the one of the tag pages or is nested under it.
     */
    public static function reserves(string $path): bool
    {
        $reserved = trim((string) config('pluma.tags.pages_path'), '/');

        return $reserved !== '' && Str::startsWith("$path/", "$reserved/");
    }
}
