{{--
    The main photo of an event, series or entity page (#2510), at the photo's own
    shape: the frame hugs the image, so a portrait flyer or a square logo has no
    bars beside it. Capped at 70% of the screen height on a phone; from md up,
    where the description sits next to it, at 420px, then 500px from 1280px and
    up to 760px (never more than 72% of the screen height) from 1536px, so the
    flyer grows with the screen. Opens the full image in the lightbox.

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
		class="block w-auto h-auto max-w-full max-h-[70svh] md:max-h-[420px] xl:max-h-[500px] 2xl:max-h-[min(72svh,760px)] cursor-pointer hover:opacity-90 transition-opacity"
		fetchpriority="high">
</a>
