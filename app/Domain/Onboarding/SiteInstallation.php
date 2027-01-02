<?php

namespace App\Domain\Onboarding;

use App\Domain\Settings\SettingsRepository;
use Illuminate\Support\Facades\Storage;

class SiteInstallation
{
    /**
     * Whether the current directory holds a Pluma site.
     */
    public function exists(): bool
    {
        return Storage::disk('current')->exists(SettingsRepository::FILE);
    }

    public function path(): string
    {
        return Storage::disk('current')->path('/');
    }
}
