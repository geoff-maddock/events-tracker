<!-- DISPLAY THE NEXT FOUR DAYS OF EVENTS -->
<div class="home grid grid-cols-1 lg:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4 gap-4 w-full">
	@include('events.day-columns-tw')
</div>

<!-- Next Events Button -->
@if ($hasNextWindow ?? true)
<div class="flex justify-center mt-6" id="next-events">
	<a href="{{ route('events.add', ['date' => $next_day_window->format('Ymd')]) }}" id="add-event" class="px-6 py-3 bg-accent text-foreground border-2 border-primary font-semibold rounded-lg hover:bg-accent/80 transition-colors shadow-lg next-events whitespace-nowrap">Load Next Events</a>
</div>
@endif
