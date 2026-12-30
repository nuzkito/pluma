<?php

namespace App\Domain\Settings;

use App\Domain\Generator\SiteGenerator;

class RemoveSettingImage
{
    public function __construct(
        private SiteAssetRepository $assets,
        private SettingsRepository $settings,
        private SiteGenerator $siteGenerator,
    ) {}

    /**
     * Clear the image of the given setting and delete its file.
     *
     * @return bool Whether the key is an image setting and its image was cleared.
     */
    public function __invoke(string $key): bool
    {
        $definition = SettingsSchema::find($key);

        if (! $definition?->isImage()) {
            return false;
        }

        $image = (string) $definition->currentValue();

        if ($image !== '') {
            $this->assets->delete($image);
            $this->siteGenerator->removeSiteFile($image);
        }

        $this->settings->put($key, '');

        $this->siteGenerator->regenerateIndex();

        return true;
    }
}
