<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WarnsAboutSkippedPages;
use App\Domain\Generator\SiteGenerator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class GenerateCommand extends Command
{
    use WarnsAboutSkippedPages;

    protected $signature = 'pluma:generate';

    protected $description = 'Generate the static site';

    public function handle(): int
    {
        $generator = $this->laravel->make(SiteGenerator::class);

        $this->info('Generating static site...');

        $generator->generateAll();

        $this->warnAboutSkippedPages();

        $this->info('Site generated in: '.Storage::disk('current')->path('/'));

        return self::SUCCESS;
    }
}
