<?php

namespace App\Domain;

/**
 * The files of pages and tags that could not be read since the last time they were asked for.
 */
class SkippedFiles
{
    /** @var array<string, string> */
    private array $reasons = [];

    public function add(string $filePath, string $reason): void
    {
        $this->reasons[$filePath] = $reason;
    }

    /**
     * Return the skipped files and forget them, so that each one is only reported once.
     *
     * @return array<string, string> The reason why each file was skipped, keyed by its path.
     */
    public function pull(): array
    {
        $reasons = $this->reasons;
        $this->reasons = [];

        return $reasons;
    }
}
