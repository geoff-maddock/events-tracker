{{--
    Shown to someone who has just added this event: follow its venue, artists and
    tags in one go (#2602). $followOffer comes from App\Services\FollowOffer.
--}}
<x-show-card title="Follow what's in your event" icon="bi-star" class="mb-6" data-follow-offer
	subtitle="New events from these will show up on Your Radar and in your weekly email. Untick any you don't want.">
	<form action="{{ route('onboarding.event.follow', ['event' => $event->id]) }}" method="POST">
		@csrf
		<div class="flex flex-wrap gap-2">
			@foreach (['entities', 'tags'] as $kind)
			@foreach ($followOffer[$kind] as $item)
			<label class="inline-flex items-center gap-2 px-3 py-2 text-sm rounded-lg border border-border hover:bg-accent cursor-pointer">
				<x-ui.checkbox name="{{ $kind }}[]" value="{{ $item->id }}" checked />
				<span>{{ $item->name }}</span>
				@if ($kind === 'tags')
				<span class="text-xs text-muted-foreground">tag</span>
				@elseif ($item->id === $event->venue_id)
				<span class="text-xs text-muted-foreground">venue</span>
				@endif
			</label>
			@endforeach
			@endforeach
		</div>
		<div class="mt-4 flex flex-wrap items-center gap-2">
			<x-ui.button type="submit">Follow these</x-ui.button>
			<x-ui.button type="submit" variant="ghost" formaction="{{ route('onboarding.event.close', ['event' => $event->id]) }}">No thanks</x-ui.button>
		</div>
	</form>
</x-show-card>
