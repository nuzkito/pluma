<?php

namespace App\Console\Commands\Concerns;

use App\Domain\SkippedFiles;

trait WarnsAboutSkippedFiles
{
    /**
     * Warn on the error output, which `pluma:watch` shows even when the site is generated.
     */
    private function warnAboutSkippedFiles(): void
    {
        foreach ($this->laravel->make(SkippedFiles::class)->pull() as $filePath => $reason) {
            $this->output->getErrorStyle()->writeln("<comment>Warning: skipped $filePath. $reason</comment>");
        }
    }
}
