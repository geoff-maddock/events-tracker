{{--
    A card of an event, series or entity page, in the sidebar or the main column
    (#2510): one border, one padding and one heading style, so the cards line up
    under each other.

        <x-show-card title="Locations" icon="bi-geo-alt">…</x-show-card>
        <x-show-card class="space-y-4">…</x-show-card>

    title     string|null  the card's heading; left out, the card has none
    icon      string|null  a Bootstrap Icons class, shown before the title
    subtitle  string|null  a muted line under the title

    `aside` slot: something small after the title, on the same line (a count).

    Other attributes (id, data-*, more classes) go on the card itself.
--}}
@props(['title' => null, 'icon' => null, 'subtitle' => null])
<div {{ $attributes->class(['rounded-lg border border-border bg-card shadow p-6']) }}>
	@if ($title)
	<h2 @class(['text-xl font-semibold flex items-center gap-2', $subtitle ? 'mb-1' : 'mb-4'])>
		@if ($icon)
		<i class="bi {{ $icon }}" aria-hidden="true"></i>
		@endif
		{{ $title }}
		@isset($aside)
		{{ $aside }}
		@endisset
	</h2>
	@if ($subtitle)
	<p class="text-sm text-muted-foreground mb-4">{{ $subtitle }}</p>
	@endif
	@endif
	{{ $slot }}
</div>
