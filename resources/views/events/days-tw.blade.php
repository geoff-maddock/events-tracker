{{--
    The days of the home page (#2549): one list, a headed section per day, each
    a grid of the shared event card, so the list / grid / posters switch works
    here as on every other list. A day's scheduled series are one line under
    its events.

    $date, $window, $eventsByDay, $seriesByDay, $stripDays, $next_day_window,
    $hasNextWindow and the strip's arrows: from the controller's day window
--}}
@php
    $firstDay = \Carbon\Carbon::parse($date ?: \Carbon\Carbon::now('America/New_York')->format('Y-m-d'))->startOfDay();
    $todayKey = \Carbon\Carbon::now('America/New_York')->format('Y-m-d');
    $seriesShown = 6;
@endphp
<div class="flex flex-col gap-4 sm:gap-6 min-w-0">
	{{-- the sidebar has these; shown where it is folded away into the menu button.
	     On a phone the view switch sits here too, all on one row, so the strip keeps the full
	     width: evenly spaced, the dots go, the switch is narrower, and under 375px so does the word "This". --}}
	<div class="lg:hidden flex items-center justify-between sm:justify-start gap-x-2 text-sm text-muted-foreground whitespace-nowrap">
		@foreach (\App\Enums\EventTimeWindow::cases() as $timeWindow)
		<a href="{{ url($timeWindow->path()) }}" class="py-1.5 hover:text-primary transition-colors">@if (str_starts_with($timeWindow->label(), 'This '))<span class="max-[374px]:sr-only">This </span>{{ substr($timeWindow->label(), 5) }}@else{{ $timeWindow->label() }}@endif</a>
		@if (!$loop->last)
		<span class="hidden sm:inline" aria-hidden="true">&middot;</span>
		@endif
		@endforeach
		<div class="sm:hidden"><x-card-view-switch narrow /></div>
	</div>

	<div class="flex items-center gap-2 min-w-0">
		<div class="flex-1 min-w-0">@include('events.day-strip-tw')</div>
		<div class="hidden sm:block flex-shrink-0"><x-card-view-switch /></div>
	</div>

	{{-- the next days load here as the end scrolls near, out of the page the link below leads to (#2592) --}}
	<div class="flex flex-col gap-4 sm:gap-6 min-w-0" data-list-items>
	@for ($offset = 0; $offset < $window; $offset++)
	@php
		$day = $firstDay->copy()->addDays($offset);
		$key = $day->format('Y-m-d');
		$dayEvents = $eventsByDay->get($key, collect());
		$daySeries = collect($seriesByDay->get($key, []));
		$isToday = $key === $todayKey;
	@endphp
	<section id="day-{{ $key }}" class="scroll-mt-20 min-w-0" aria-labelledby="day-{{ $key }}-title">
		<div class="flex items-baseline justify-between gap-3 mb-3 pb-2 border-b border-border">
			<h2 id="day-{{ $key }}-title" class="text-xl font-semibold text-foreground">
				{{ $isToday ? 'Today' : $day->format('l') }}
				<a href="/events/by-date/{{ $day->format('Y/m/d') }}" class="font-normal text-muted-foreground hover:text-primary">{{ $day->format($isToday ? 'D M j' : 'M j') }}</a>
			</h2>
			@if (count($dayEvents) > 0)
			<span class="text-sm text-muted-foreground whitespace-nowrap">{{ count($dayEvents) }} {{ \Illuminate\Support\Str::plural('event', count($dayEvents)) }}</span>
			@endif
		</div>

		@if (count($dayEvents) > 0)
		<div class="event-grid-tw day-grid-tw">
			@foreach ($dayEvents as $event)
			@include('events.card-tw', ['event' => $event])
			@endforeach
		</div>
		@else
		<p class="text-sm text-muted-foreground">
			Nothing listed yet.
			<a href="{{ route('events.create') }}" class="text-primary hover:underline">Add an event</a>
		</p>
		@endif

		{{-- series due this day that have no event listed for it yet --}}
		@if ($daySeries->isNotEmpty())
		<p class="mt-3 text-sm text-muted-foreground">
			<span class="font-medium text-foreground">{{ count($dayEvents) > 0 ? 'Also' : 'Series' }} {{ $isToday ? 'today' : 'on '.$day->format('l') }}:</span>
			@foreach ($daySeries->take($seriesShown) as $s)
			<a href="{{ route('series.show', $s) }}" class="hover:text-primary hover:underline">{{ $s->name }}</a>@if ($s->venueLabel()) <span class="text-muted-foreground/80">at {{ $s->venueLabel() }}</span>@endif{{ $loop->last ? '' : ' ·' }}
			@endforeach
			@if ($daySeries->count() > $seriesShown)
			· <a href="{{ route('series.index') }}" class="text-primary hover:underline">{{ $daySeries->count() - $seriesShown }} more series</a>
			@endif
		</p>
		@endif
	</section>
	@endfor
	</div>
	<x-list-more class="!mt-0" :next="($hasNextWindow ?? true) ? route('events.upcoming', ['date' => $next_day_window->format('Ymd')]) : null" />

	@if ($hasNextWindow ?? true)
	<div class="flex justify-center" data-list-pages>
		<a href="{{ route('events.upcoming', ['date' => $next_day_window->format('Ymd')]) }}" rel="nofollow"
			class="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg border border-border bg-card text-foreground font-medium hover:bg-accent transition-colors">
			{{ $next_day_window->format('l, M j') }} and later
			<i class="bi bi-arrow-right" aria-hidden="true"></i>
		</a>
	</div>
	@endif
</div>
