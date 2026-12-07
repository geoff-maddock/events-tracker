{{--
    The picture of an event, series or entity card (#2512): a 4:5 frame that
    shows the whole photo over a blurred copy of itself, so a flyer is never
    cropped. Without a photo, or when the photo fails to load (card-media.js),
    the frame shows an icon instead.

        <x-card-media :photo="$event->getPrimaryPhoto()" :alt="$event->name"
            :href="route('events.show', [$event->slug])" icon="bi-calendar-event" />

    photo    Photo|null  the primary photo
    alt      string      the name of the thing the card is for
    href     string      its page: where the frame links when there is no photo
    icon     string      a Bootstrap Icons class for the frame without a photo
    caption  string|null the lightbox caption; defaults to alt

    Default slot: badges laid over the frame.
--}}
@props(['photo' => null, 'alt' => '', 'href', 'icon' => 'bi-image', 'caption' => null])
@php
    $disk = Storage::disk('external');
    $src = $photo ? $disk->url($photo->getStorageCard()) : null;
@endphp
<div {{ $attributes->class(['card-media-tw', 'is-missing' => !$photo]) }}>
    <div class="card-media-placeholder-tw" aria-hidden="true"><i class="bi {{ $icon }}"></i></div>
    @if ($photo)
    {{-- the same file twice: one request, drawn blurred behind and whole in front --}}
    <img src="{{ $src }}" alt="" aria-hidden="true" class="card-media-blur-tw" loading="lazy">
    {{-- data-title is escaped twice on purpose: lightbox2 writes it with .html() (#2200) --}}
    <a href="{{ $disk->url($photo->getStoragePath()) }}" class="card-media-link-tw"
        data-lightbox="{{ $photo->path }}" data-title="{{ e($caption ?? $alt) }}"
        data-fallback-href="{{ $href }}"
        aria-label="View photo for {{ $alt }}">
        <img src="{{ $src }}" alt="{{ $alt }}" class="card-media-img-tw" loading="lazy" data-card-image>
    </a>
    @else
    <a href="{{ $href }}" class="card-media-link-tw" aria-label="{{ $alt }}"></a>
    @endif
    {{ $slot }}
</div>
