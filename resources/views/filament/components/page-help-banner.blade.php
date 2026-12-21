@php
    $guide = \App\Support\PageGuides::forCurrentRoute();
@endphp

@if ($guide)
    <div
        x-data="{ showHelp: localStorage.getItem('pos_show_help') === '1' }"
        @azur-help-toggled.window="showHelp = localStorage.getItem('pos_show_help') === '1'"
        x-show="showHelp"
        x-transition
        x-cloak
        class="azur-glass-banner"
    >
        <div style="font-size: 0.88rem; font-weight: 700; margin-bottom: 0.25rem;">
            {{ $guide['title'] }}
        </div>
        <div style="font-size: 0.8rem; opacity: 0.88; margin-bottom: 0.45rem;">
            {{ $guide['summary'] }}
        </div>
        <ul style="margin: 0; padding-left: 1.15rem; font-size: 0.76rem; opacity: 0.82; display: flex; flex-direction: column; gap: 0.2rem;">
            @foreach ($guide['tips'] as $tip)
                <li>{{ $tip }}</li>
            @endforeach
        </ul>
    </div>
@endif
