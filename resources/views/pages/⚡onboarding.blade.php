<?php

use App\Domain\Onboarding\CreateSite;
use App\Domain\Onboarding\SiteInstallation;
use App\Domain\Settings\SettingsSchema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::onboarding')] #[Title('Create your site')] class extends Component {
    public string $title = '';

    public string $description = '';

    public string $language = '';

    public function mount(SiteInstallation $installation)
    {
        if ($installation->exists()) {
            return redirect()->route('pages.index');
        }

        $this->language = (string) config('pluma.language');
    }

    public function create(SiteInstallation $installation, CreateSite $createSite)
    {
        // The site may have been created from another tab.
        if ($installation->exists()) {
            return redirect()->route('pages.index');
        }

        $this->validate([
            'title' => ['required', 'string'],
            'description' => SettingsSchema::find('description')->rules,
            'language' => SettingsSchema::find('language')->rules,
        ]);

        return $createSite($this->title, $this->description, $this->language)->match(
            ok: fn () => redirect()->route('pages.index'),
            error: fn (string $error) => $this->addError('site', $error),
        );
    }

    public function render(SiteInstallation $installation)
    {
        return $this->view(['path' => $installation->path()]);
    }
};
?>

<div class="grid gap-6">
    <div class="grid gap-2">
        <flux:heading size="xl" level="1">Create your site</flux:heading>
        <flux:text>There is no Pluma site in this directory yet. It will be created in:</flux:text>
        <flux:text class="font-mono break-all">{{ $path }}</flux:text>
    </div>

    <form wire:submit="create" class="grid gap-6">
        <flux:field>
            <flux:label>Title</flux:label>
            <flux:description>The name of your site, used in page titles and the RSS feed.</flux:description>
            <flux:input wire:model="title" autofocus />
            <flux:error name="title" />
        </flux:field>

        <flux:field>
            <flux:label badge="Optional">Description</flux:label>
            <flux:description>{{ SettingsSchema::find('description')->description }}</flux:description>
            <flux:input wire:model="description" />
            <flux:error name="description" />
        </flux:field>

        <flux:field>
            <flux:label>Language</flux:label>
            <flux:description>{{ SettingsSchema::find('language')->description }}</flux:description>
            <flux:input wire:model="language" />
            <flux:error name="language" />
        </flux:field>

        <flux:error name="site" />

        <div class="flex items-center justify-between gap-3">
            <flux:text size="sm">You can change all of this later in the settings.</flux:text>
            <flux:button type="submit" variant="primary">Create site</flux:button>
        </div>
    </form>
</div>
