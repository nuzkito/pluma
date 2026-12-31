<?php

namespace App\Console\Commands;

use App\Domain\Generator\SourceWatcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;

class WatchCommand extends Command
{
    private const int POLLING_INTERVAL_IN_MILLISECONDS = 500;

    protected $signature = 'pluma:watch';

    protected $description = 'Regenerate the site when its templates, resources or assets change';

    public function handle(): int
    {
        $watcher = $this->laravel->make(SourceWatcher::class);

        $this->info('Watching templates, resources and assets for changes...');

        while (true) {
            Sleep::for(self::POLLING_INTERVAL_IN_MILLISECONDS)->milliseconds();

            if ($watcher->hasSettledChanges()) {
                $this->regenerate();
            }
        }
    }

    private function regenerate(): void
    {
        $this->info('Changes detected, regenerating the site...');

        $result = Process::path(base_path())
            ->forever()
            ->run([PHP_BINARY, 'artisan', 'pluma:generate', '--no-interaction']);

        if ($result->failed()) {
            $this->error('The site could not be regenerated:');
            $this->line(trim($result->output().$result->errorOutput()));

            return;
        }

        if (trim($result->errorOutput()) !== '') {
            $this->line(trim($result->errorOutput(), "\n"));
        }

        $this->info('Site regenerated.');
    }
}
