{{--
    A how-to video from config/help_videos.php, beside the thing it explains.

        <x-help-video key="add-event" />          a "Watch: … (4:00)" link to YouTube
        <x-help-video key="add-event" embed />    the video itself, as a thumbnail that loads the player on click

    Renders nothing until the video's `id` is set in the config, so a link can
    sit in a view before its video is uploaded.

    key    string  a key of config('help_videos')
    embed  bool    show the video on the page instead of linking to it
--}}
@props(['key', 'embed' => false])
@php
    $video = config('help_videos.'.$key);
    $videoId = is_array($video) ? ($video['id'] ?? null) : null;
@endphp
@if ($videoId)
    @php
        $title = $video['title'] ?? 'Video';
        $length = $video['length'] ?? null;
        $portrait = (bool) ($video['portrait'] ?? false);
    @endphp
    @if ($embed)
    <div x-data="{ playing: false }" {{ $attributes->class(['w-full', 'max-w-xs mx-auto' => $portrait]) }}>
        <div @class(['relative w-full overflow-hidden rounded-lg bg-black', 'aspect-[9/16]' => $portrait, 'aspect-video' => ! $portrait])>
            <button type="button" x-show="!playing" @click="playing = true"
                class="group absolute inset-0 w-full h-full"
                aria-label="Play video: {{ $title }}">
                <img src="https://i.ytimg.com/vi/{{ $videoId }}/hqdefault.jpg" alt="" loading="lazy"
                    class="w-full h-full object-cover opacity-80 group-hover:opacity-100 transition-opacity">
                <span class="absolute inset-0 flex items-center justify-center" aria-hidden="true">
                    <i class="bi bi-play-circle-fill text-6xl text-white drop-shadow-lg"></i>
                </span>
            </button>
            <template x-if="playing">
                <iframe class="absolute inset-0 w-full h-full"
                    src="https://www.youtube-nocookie.com/embed/{{ $videoId }}?autoplay=1&rel=0"
                    title="{{ $title }}"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                    allowfullscreen></iframe>
            </template>
        </div>
        <p class="mt-2 text-sm text-muted-foreground">{{ $title }}@if ($length) <span class="whitespace-nowrap">({{ $length }})</span>@endif</p>
    </div>
    @else
    <a href="https://www.youtube.com/watch?v={{ $videoId }}" target="_blank" rel="noopener noreferrer"
        {{ $attributes->class(['inline-flex items-center gap-1.5 text-sm text-primary hover:underline']) }}>
        <i class="bi bi-play-circle" aria-hidden="true"></i>
        <span>Watch: {{ $title }}@if ($length) ({{ $length }})@endif</span>
    </a>
    @endif
@endif
