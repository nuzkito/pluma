<?php

use App\Domain\Editor\Type\TypeRepository;
use App\Domain\Generator\Page\HighlightTheme;
use App\Domain\Settings\RemoveSettingImage;
use App\Domain\Settings\SettingDefinition;
use App\Domain\Settings\SettingsSchema;
use App\Domain\Settings\SettingType;
use App\Domain\Settings\UpdateSetting;
use App\Domain\Settings\UploadSettingImage;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new class extends Component
{
    use WithFileUploads;

    private const array DEFAULT_IMAGE_RULES = ['nullable', 'image', 'max:12288'];

    private const string HIGHLIGHT_PREVIEW_CODE = <<<'PHP'
        // Publish the page and regenerate the site
        final class PublishPage
        {
            public function __invoke(Page $page): bool
            {
                $page->published_at = now();

                return $this->repository->save($page, retries: 3);
            }
        }
        PHP;

    /**
     * @var array<string, mixed>
     */
    public array $values = [];

    /**
     * The filename stored for each image setting, keyed by setting key.
     *
     * @var array<string, mixed>
     */
    #[Locked]
    public array $images = [];

    /**
     * The pending upload of each image setting, keyed by setting key.
     *
     * @var array<string, mixed>
     */
    public array $newImages = [];

    public function mount(): void
    {
        foreach (SettingsSchema::definitions() as $definition) {
            if ($definition->isImage()) {
                data_set($this->images, $definition->key, (string) $definition->currentValue());
                data_set($this->newImages, $definition->key, null);

                continue;
            }

            data_set($this->values, $definition->key, $definition->type->forForm($definition->currentValue()));
        }

        $this->clearMissingPageTypes();
    }

    public function updatedValues(mixed $value, ?string $key, UpdateSetting $updateSetting): void
    {
        $definition = SettingsSchema::find((string) $key);

        if ($definition === null || $definition->isImage()) {
            return;
        }

        $this->validateOnly("values.$key");

        $updateSetting->__invoke($definition, $value)->match(
            ok: fn () => Flux::toast('Settings saved.', variant: 'success'),
            error: fn (string $error) => $this->addError("values.$key", $error),
        );
    }

    public function updatedNewImages(mixed $value, string $key, UploadSettingImage $uploadSettingImage): void
    {
        $upload = data_get($this->newImages, $key);

        if (! $upload instanceof TemporaryUploadedFile) {
            return;
        }

        $this->validateOnly("newImages.$key");

        $image = $uploadSettingImage->__invoke($key, $upload);

        if ($image === null) {
            return;
        }

        data_set($this->images, $key, $image);
        data_set($this->newImages, $key, null);
    }

    public function removeImage(string $key, RemoveSettingImage $removeSettingImage): void
    {
        if (! $removeSettingImage->__invoke($key)) {
            return;
        }

        data_set($this->images, $key, '');
    }

    /**
     * @return array<string, list<string|In>>
     */
    protected function rules(): array
    {
        $rules = [];

        foreach (SettingsSchema::definitions() as $definition) {
            $rules[$this->modelFor($definition)] = match ($definition->type) {
                SettingType::Image => $definition->rules ?: self::DEFAULT_IMAGE_RULES,
                SettingType::PageType => ['nullable', Rule::in(array_keys($this->typeOptions))],
                default => $definition->rules,
            };
        }

        return array_filter($rules);
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        $attributes = [];

        foreach (SettingsSchema::definitions() as $definition) {
            $attributes[$this->modelFor($definition)] = strtolower($definition->label);
        }

        return $attributes;
    }

    #[Computed]
    public function highlightPreview(): string
    {
        $highlighter = HighlightTheme::highlighter((string) data_get($this->values, 'highlight.theme'));
        $code = $highlighter->parse(self::HIGHLIGHT_PREVIEW_CODE, 'php');
        $theme = $highlighter->getTheme();

        return $theme->preBefore($highlighter).$code.$theme->preAfter($highlighter);
    }

    /**
     * The name of every type of the site, keyed by id.
     *
     * @return array<string, string>
     */
    #[Computed]
    public function typeOptions(): array
    {
        return app(TypeRepository::class)->all()->pluck('name', 'id')->all();
    }

    /**
     * @return array<string, list<SettingDefinition>>
     */
    #[Computed]
    public function groups(): array
    {
        return SettingsSchema::grouped();
    }

    /**
     * The property that the form input of a setting is bound to.
     */
    protected function modelFor(SettingDefinition $definition): string
    {
        return ($definition->isImage() ? 'newImages' : 'values').".{$definition->key}";
    }

    /**
     * Leave the settings that name a type that no longer exists without one.
     */
    private function clearMissingPageTypes(): void
    {
        foreach (SettingsSchema::ofType(SettingType::PageType) as $definition) {
            if (! array_key_exists((string) data_get($this->values, $definition->key), $this->typeOptions)) {
                data_set($this->values, $definition->key, '');
            }
        }
    }
};
