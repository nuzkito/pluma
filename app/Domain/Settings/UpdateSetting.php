<?php

namespace App\Domain\Settings;

use App\Domain\Editor\Tag\MoveTagPages;
use App\Domain\Generator\SiteGenerator;
use App\Domain\Ok;
use App\Domain\Result;

class UpdateSetting
{
    private const array REGENERATES_ALL = [
        'tags.create_pages',
        'tags.pages_path',
        'highlight.theme',
        'html.allow_style_tags',
        'html.allow_iframes',
        'html.allow_script_tags',
    ];

    public function __construct(
        private SettingsRepository $settings,
        private SiteGenerator $siteGenerator,
        private MoveTagPages $moveTagPages,
    ) {}

    /**
     * Save the submitted form value of a single setting and regenerate what depends on it.
     *
     * @return Result<null>
     */
    public function __invoke(SettingDefinition $definition, mixed $formValue): Result
    {
        $value = $definition->type->fromForm($formValue);

        if ($definition->key === 'tags.pages_path') {
            $result = $this->moveTagPages->__invoke((string) config('pluma.tags.pages_path'), $value);

            if ($result->isError()) {
                return $result;
            }
        }

        $this->settings->put($definition->key, $value);

        if ($definition->key === 'tags.create_pages' && ! $value) {
            $this->siteGenerator->removeTagPages();
        }

        if (in_array($definition->key, self::REGENERATES_ALL, true)) {
            $this->siteGenerator->generateAll();
        } else {
            $this->siteGenerator->regenerateIndex();
        }

        return new Ok(null);
    }
}
