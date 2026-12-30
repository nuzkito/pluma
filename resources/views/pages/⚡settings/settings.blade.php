@use(App\Domain\Settings\SettingType)

<div class="grid gap-6">
    <flux:heading size="xl">Settings</flux:heading>

    <div class="grid gap-8">
        @foreach($this->groups as $group => $definitions)
            <flux:separator />

            <flux:fieldset>
                <flux:legend>{{ $group }}</flux:legend>

                <div class="grid gap-4">
                    @foreach($definitions as $definition)
                        @php($model = $this->modelFor($definition))

                        @if($definition->type === SettingType::Boolean)
                            <flux:checkbox wire:model.live="{{ $model }}" label="{{ $definition->label }}" description="{{ $definition->description }}" />
                        @else
                            <flux:field>
                                <flux:label>{{ $definition->label }}</flux:label>
                                <flux:description>{{ $definition->description }}</flux:description>

                                @switch($definition->type)
                                    @case(SettingType::Integer)
                                        <flux:input type="number" wire:model.live.blur="{{ $model }}" />
                                        @break

                                    @case(SettingType::DateTime)
                                        <flux:input type="datetime-local" wire:model.live="{{ $model }}" />
                                        @break

                                    @case(SettingType::Image)
                                        @php($image = (string) data_get($images, $definition->key))
                                        @php($fieldId = 'setting-'.str_replace(['.', '_'], '-', $definition->key))

                                        <flux:input type="file" id="{{ $fieldId }}-input" accept="image/*" wire:model="{{ $model }}" />
                                        <div class="mt-2 text-sm text-zinc-500 not-data-loading:hidden" wire:loading wire:target="{{ $model }}">Uploading...</div>
                                        @if($image !== '')
                                            <div id="{{ $fieldId }}-preview" class="mt-2 flex items-center gap-3 rounded-lg border border-zinc-200 dark:border-zinc-700 p-2">
                                                <img src="{{ route('site-assets.show', $image) }}" alt="{{ $image }}" class="w-8 h-8 shrink-0 rounded object-cover" loading="lazy" />
                                                <span class="min-w-0 flex-1 truncate text-sm">{{ $image }}</span>
                                                <flux:button wire:click="removeImage('{{ $definition->key }}')" size="xs" variant="danger">Remove</flux:button>
                                            </div>
                                        @endif
                                        @break

                                    @case(SettingType::List)
                                        <flux:textarea wire:model.live.blur="{{ $model }}" placeholder="One per line" />
                                        @break

                                    @case(SettingType::Select)
                                        <flux:select wire:model.live="{{ $model }}">
                                            @foreach($definition->options as $value => $label)
                                                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        @if($definition->key === 'highlight.theme')
                                            <div id="highlight-theme-preview" class="mt-2 overflow-x-auto rounded-lg text-sm [&_pre]:p-4">
                                                {!! $this->highlightPreview !!}
                                            </div>
                                        @endif
                                        @break

                                    @case(SettingType::PageType)
                                        <flux:select wire:model.live="{{ $model }}">
                                            <flux:select.option value="">No type</flux:select.option>
                                            @foreach($this->typeOptions as $value => $label)
                                                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        @break

                                    @default
                                        <flux:input wire:model.live.blur="{{ $model }}" />
                                @endswitch

                                <flux:error name="{{ $model }}" />
                            </flux:field>
                        @endif
                    @endforeach
                </div>
            </flux:fieldset>
        @endforeach
    </div>
</div>
