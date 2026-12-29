@php use Filament\Support\Facades\FilamentAsset; @endphp
@props(['columns', 'config'])

<div
    class="w-full h-full flex flex-col relative"
    x-load
    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('flowforge', package: 'relaticle/flowforge') }}"
    x-data="flowforge({
        state: {
            columns: @js($columns),
            titleField: '{{ $config['recordTitleAttribute'] }}',
            columnField: '{{ $config['columnIdentifierAttribute'] }}',
            cardLabel: @js($config['cardLabel']),
            pluralCardLabel: @js($config['pluralCardLabel']),
        },
        rememberPosition: @js(($config['rememberPosition'] ?? false) ? $this->getName() : null),
    })"
>

    @unless($config['headerToolbar'] ?? false)
        @include('flowforge::components.filters')
    @endunless

    <!-- Board Content -->
    <div class="flex-1 overflow-hidden h-full">
        <div class="flowforge-columns flex flex-row h-full overflow-x-auto overflow-y-hidden gap-x-5">
            @foreach($columns as $columnId => $column)
                <x-flowforge::column
                    :columnId="$columnId"
                    :column="$column"
                    :config="$config"
                    wire:key="column-{{ $columnId }}"
                />
            @endforeach
        </div>
    </div>

    <x-filament-actions::modals/>
</div>
