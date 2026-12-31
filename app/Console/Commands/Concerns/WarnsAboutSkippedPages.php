<?php

namespace App\Console\Commands\Concerns;

use App\Domain\SkippedPages;

trait WarnsAboutSkippedPages
{
    /**
     * Warn on the error output, which `pluma:watch` shows even when the site is generated.
     */
    private function warnAboutSkippedPages(): void
    {
        foreach ($this->laravel->make(SkippedPages::class)->pull() as $filePath => $reason) {
            $this->output->getErrorStyle()->writeln("<comment>Warning: skipped $filePath. $reason</comment>");
        }
    }
}
