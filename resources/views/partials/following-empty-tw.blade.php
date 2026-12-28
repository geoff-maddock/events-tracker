{{-- A list of what you follow with nothing in it: open the picker (#2602). $what: "artists or venues" --}}
<x-empty-state icon="bi-star" compact>
	You aren't following any {{ $what }} yet.
	<x-slot:actions>
		<x-ui.button :href="route('onboarding.open')">Pick what to follow</x-ui.button>
	</x-slot:actions>
</x-empty-state>
