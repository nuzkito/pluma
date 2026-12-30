<?php

namespace App\Domain\Editor\Page;

use Illuminate\Support\Str;

class Directory
{
    public function __construct(public readonly string $path) {}

    /**
     * The directory that holds the given path, which is the root one when the path has no parent.
     */
    public static function containing(string $path): self
    {
        return new self(Str::contains($path, '/') ? Str::beforeLast($path, '/') : '');
    }

    public function name(): string
    {
        return Str::afterLast($this->path, '/');
    }

    public function __toString(): string
    {
        return $this->path;
    }
}
