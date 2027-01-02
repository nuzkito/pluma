<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WarnsAboutSkippedFiles;
use App\Domain\Generator\SiteGenerator;
use App\Domain\Onboarding\SiteInstallation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class GenerateCommand extends Command
{
    use WarnsAboutSkippedFiles;

    protected $signature = 'pluma:generate';

    protected $description = 'Generate the static site';

    public function handle(): int
    {
        $installation = $this->laravel->make(SiteInstallation::class);

        if (! $installation->exists()) {
            $this->error("There is no Pluma site in {$installation->path()}");
            $this->line('Run `pluma serve` and open the editor to create it.');

            return self::FAILURE;
        }

        $generator = $this->laravel->make(SiteGenerator::class);

        $this->info('Generating static site...');

        $generator->generateAll();

        $this->warnAboutSkippedFiles();

        $this->info('Site generated in: '.Storage::disk('current')->path('/'));

        return self::SUCCESS;
    }
}
