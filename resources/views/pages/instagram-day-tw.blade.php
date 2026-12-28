{{--
    One day's events on the Instagram landing page: the first $perDay as the
    shared event card, then a link to the whole day.

    $key      the day, Y-m-d
    $events   its events
    $perDay   how many are listed
--}}
@php $day = \Carbon\Carbon::parse($key); @endphp
@if ($events->isNotEmpty())
<div class="event-grid-tw day-grid-tw">
	@foreach ($events->take($perDay) as $event)
	@include('events.card-tw', ['event' => $event])
	@endforeach
</div>
@if ($events->count() > $perDay)
<a href="/events/by-date/{{ $day->format('Y/m/d') }}" class="mt-2 inline-flex items-center gap-2 py-2 text-sm font-medium text-primary hover:underline">
	All {{ $events->count() }} events on {{ $day->format('l') }}
	<i class="bi bi-arrow-right" aria-hidden="true"></i>
</a>
@endif
@else
<p class="text-sm text-muted-foreground">Nothing listed yet.</p>
@endif
