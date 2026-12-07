{{--
    One day of the home page: its events, then the series scheduled that day.
    A day with neither is a single line (#2511). Also what /events/day/{day}
    returns when the page reloads a day.

    $day Carbon, $events, $series: from the controller
--}}
@php
    $isToday = \Carbon\Carbon::now('America/New_York')->format('Y-m-d') == $day->format('Y-m-d');
    $dayName = $isToday ? 'Today' : $day->format('l');
@endphp
@if (count($events) === 0 && count($series) === 0)
<p class="px-4 py-3 rounded-lg border border-dashed border-border text-sm text-muted-foreground">
    <span class="font-semibold text-foreground">{{ $dayName }}, {{ $day->format('M j') }}:</span>
    nothing listed yet.
    <a href="{{ route('events.create') }}" class="text-primary hover:underline">Add an event</a>
</p>
@else
<div class="h-full">
    <div class="bg-card rounded-lg border border-border h-full flex flex-col shadow-sm text-foreground">
        <!-- Header -->
        <div class="px-4 py-3 bg-primary/5 border-b border-border rounded-t-lg flex items-baseline justify-between gap-2">
            <h3 class="text-lg font-semibold text-primary m-0">
                {{ $dayName }} <span class="font-normal text-muted-foreground">{{ $day->format('M j') }}</span>
            </h3>
            @if (count($events) > 0)
            <span class="text-sm text-muted-foreground whitespace-nowrap">{{ count($events) }} {{ \Illuminate\Support\Str::plural('event', count($events)) }}</span>
            @endif
        </div>

        <!-- Body -->
        <div class="p-4 flex-grow overflow-y-auto custom-scrollbar">
            {{-- $events and $series: this day's cards and scheduled series, from the controller --}}
            @if (count($events) > 0)
            <ul class="grid gap-3">
                @foreach ($events as $event)
                    @include('events.single-tw', ['event' => $event, 'card' => true, 'heading' => 'h4'])
                @endforeach
            </ul>
            @endif

            <!-- Series Section -->
            @if (count($series) > 0)
            <div @class(['mt-6 pt-6 border-t border-border' => count($events) > 0])>
                <h4 class="text-sm font-bold text-muted-foreground uppercase tracking-wider mb-4">Series</h4>
                <ul class="grid gap-3">
                    @php $type = NULL @endphp
                    @foreach ($series as $s)
                        @if ($type !== $s->occurrence_type_id)
                            <li class="text-primary font-semibold text-sm mb-2 mt-4 first:mt-0">
                                {{ $s->occurrenceType->name }}
                            </li>
                            <?php $type = $s->occurrence_type_id; ?>
                        @endif
                        @include('series.single-tw', ['series' => $s, 'card' => true, 'heading' => 'h5'])
                    @endforeach
                </ul>
            </div>
            @endif
        </div>
    </div>
</div>
@endif
