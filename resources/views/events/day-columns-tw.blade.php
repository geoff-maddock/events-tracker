{{--
    The days of the home page from $date on, a column each. A day with nothing
    listed is one line across the grid, not an empty column (#2511).

    $date, $eventsByDay, $seriesByDay: from the controller's day window
--}}
@for ($offset = 0; $offset < 4; $offset++)
	@php
		$day = \Carbon\Carbon::parse($date)->addDay($offset);
		$dayEvents = $eventsByDay->get($day->format('Y-m-d'), collect());
		$daySeries = $seriesByDay->get($day->format('Y-m-d'), []);
		$dayEmpty = count($dayEvents) === 0 && count($daySeries) === 0;
	@endphp
	<section @class(['day min-w-0', 'col-span-full' => $dayEmpty]) data-num="{{ $offset }}" id="day-position-{{ $offset }}" href="/events/day/{{ $day->format('Y-m-d') }}">
		@include('events.day-tw', ['day' => $day, 'position' => $offset, 'events' => $dayEvents, 'series' => $daySeries])
	</section>
@endfor
