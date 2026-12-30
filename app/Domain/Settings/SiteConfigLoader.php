<?php

namespace App\Domain\Settings;

use Illuminate\Contracts\Filesystem\Filesystem;

class SiteConfigLoader
{
    public function __construct(
        private Filesystem $disk,
    ) {}

    public function load(): void
    {
        if (! $this->disk->exists(SettingsRepository::FILE)) {
            return;
        }

        $settings = json_decode($this->disk->get(SettingsRepository::FILE), true) ?? [];

        foreach (SettingsSchema::definitions() as $definition) {
            $value = data_get($settings, $definition->key);

            if ($value !== null) {
                config([$definition->configKey() => $definition->type->cast($value)]);
            }
        }
    }
}
