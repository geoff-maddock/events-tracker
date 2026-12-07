{{--
    A card in the sidebar of an event, series or entity page (#2510): one border,
    one padding and one heading style, so the cards line up under each other.

        <x-show-card title="Locations" icon="bi-geo-alt">…</x-show-card>
        <x-show-card class="space-y-4">…</x-show-card>

    title   string|null  the card's heading; left out, the card has none
    icon    string|null  a Bootstrap Icons class, shown before the title

    Other attributes (id, data-*, more classes) go on the card itself.
--}}
@props(['title' => null, 'icon' => null])
<div {{ $attributes->class(['rounded-lg border border-border bg-card shadow p-6']) }}>
	@if ($title)
	<h2 class="text-xl font-semibold mb-4 flex items-center gap-2">
		@if ($icon)
		<i class="bi {{ $icon }}" aria-hidden="true"></i>
		@endif
		{{ $title }}
	</h2>
	@endif
	{{ $slot }}
</div>
