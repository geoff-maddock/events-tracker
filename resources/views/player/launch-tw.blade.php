{{--
    A link that opens the pop-out audio player (#2366); public/js/player-launcher.js
    turns the click into a reused popup window, or a message to the player when it
    is already open. Without JS the named target still opens one player tab.

    $query   array  queue parameters, e.g. ['source' => 'event', 'id' => 12]
    $mode    string 'load' (replace the playlist) or 'play-now' (play it from the top of the playlist, keeping the rest)
    $label   string visible text / accessible name
    $variant string 'nav' | 'button' | 'icon' | 'card' (an event card's footer) | 'chip' (matches a page's section buttons)
    $hint    string says what it plays where the label doesn't ("Listen"): the tooltip, and read
                    out after the label, which stays the element that flashes "Playing in the player"
--}}
@php
    $query = http_build_query($query ?? []);
    $mode = $mode ?? 'load';
    $variant = $variant ?? 'button';
    $label = $label ?? 'Listen';
@endphp
{{-- This partial sits in the global sidebar (partials/sidebar-tw), so it renders on
     every page. If the player route is ever unavailable (e.g. a stale route cache
     during a deploy, EVENTREPO-Z6), a bare route('player.show') would 500 every page.
     Guard it so a missing route degrades to simply hiding the link instead. --}}
@if (Route::has('player.show'))
<a href="{{ route('player.show') }}{{ $query !== '' ? '?'.$query : '' }}"
    target="arcane-player"
    data-player-launch
    data-player-mode="{{ $mode }}"
    data-player-query="{{ $query }}"
    @if ($variant === 'icon') aria-label="{{ $label }}" title="{{ $label }}" @endif
    @if (!empty($hint) && $variant !== 'icon') title="{{ $label }}: {{ $hint }}" @endif
    @class([
        'nav-item-tw' => $variant === 'nav',
        'inline-flex items-center gap-2 px-4 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors' => $variant === 'button',
        'p-2 rounded-lg hover:bg-accent' => $variant === 'icon',
        'inline-flex items-center gap-2 px-3 py-1.5 border border-border text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium' => $variant === 'card',
        'inline-flex items-center gap-2 px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium' => $variant === 'chip',
    ])>
    <i @class(['bi bi-headphones', 'text-lg' => $variant === 'nav', 'text-xl text-muted-foreground' => $variant === 'icon']) aria-hidden="true"></i>
    <span data-player-label @class(['sr-only' => $variant === 'icon'])>{{ $label }}</span>
    @if (!empty($hint) && $variant !== 'icon')<span class="sr-only">: {{ $hint }}</span>@endif
</a>
@endif
