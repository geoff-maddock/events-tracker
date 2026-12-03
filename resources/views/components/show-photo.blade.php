{{--
    The main photo of an event, series or entity page (#2510), at the photo's own
    shape: the frame hugs the image, so a portrait flyer or a square logo has no
    bars beside it. Capped at 70% of the screen height on a phone and 420px from
    md up, where the description sits next to it. Opens the full image in the
    lightbox.

        <x-show-photo :photo="$photo" :alt="$event->name" group="event-main" />

    photo   Photo    the primary photo
    alt     string   the image's alt text
    group   string   the lightbox group
--}}
@props(['photo', 'alt' => '', 'group' => 'main'])
@php
    $disk = Storage::disk('external');
    $full = $disk->url($photo->getStoragePath());
    $large = $disk->url($photo->getStorageLarge());
@endphp
<a href="{{ $full }}" data-lightbox="{{ $group }}"
   {{ $attributes->class(['block w-fit max-w-full overflow-hidden rounded-lg border border-border shadow focus:outline-none focus:ring-2 focus:ring-primary focus:ring-offset-2']) }}>
	{{-- the 1200px variant, with the full image for high-density screens (#1932) --}}
	<img src="{{ $large }}"
		@if ($photo->hasLargeVariant())
		srcset="{{ $large }} 1200w, {{ $full }} 2000w"
		sizes="(min-width: 768px) 50vw, 100vw"
		@endif
		alt="{{ $alt }}"
		class="block w-auto h-auto max-w-full max-h-[70svh] md:max-h-[420px] cursor-pointer hover:opacity-90 transition-opacity"
		fetchpriority="high">
</a>
