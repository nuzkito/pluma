<?php

namespace App\Domain\Onboarding;

use App\Domain\Error;
use App\Domain\Generator\SiteGenerator;
use App\Domain\Ok;
use App\Domain\Result;
use App\Domain\Settings\SettingsRepository;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToCreateDirectory;

class CreateSite
{
    public function __construct(
        private SiteInstallation $installation,
        private SettingsRepository $settings,
        private SiteGenerator $siteGenerator,
    ) {}

    /**
     * Scaffold a site in the current directory, keeping the files that are already there, and generate it.
     *
     * @return Result<null>
     */
    public function __invoke(string $title, string $description, string $language): Result
    {
        if ($this->installation->exists()) {
            return new Error('There is already a site in this directory.');
        }

        // The settings file marks the site as created, so it is written last.
        if (! $this->copyTemplate() || ! $this->saveSettings($title, $description, $language)) {
            return new Error("The site could not be created. Check that Pluma can write in {$this->installation->path()}");
        }

        $this->siteGenerator->generateAll();

        return new Ok(null);
    }

    private function copyTemplate(): bool
    {
        $template = Storage::disk('template');
        $site = Storage::disk('current');

        foreach ($template->allFiles() as $file) {
            if ($file === SettingsRepository::FILE || $site->exists($file)) {
                continue;
            }

            try {
                $isWritten = $site->put($file, $template->get($file));
            } catch (UnableToCreateDirectory) {
                // The disk only turns into false the errors of the file itself, not the ones of its directory.
                return false;
            }

            if (! $isWritten) {
                return false;
            }
        }

        return true;
    }

    private function saveSettings(string $title, string $description, string $language): bool
    {
        $defaults = json_decode(Storage::disk('template')->get(SettingsRepository::FILE), true);

        $this->settings->save([
            ...$defaults,
            'title' => $title,
            'description' => $description,
            'language' => $language,
        ]);

        return $this->installation->exists();
    }
}
