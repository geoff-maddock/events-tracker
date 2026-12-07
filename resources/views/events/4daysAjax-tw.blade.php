<div class="flex flex-col gap-6">
    @include('events.day-strip-tw')

    <!-- Events Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4 w-full">
        @include('events.day-columns-tw')
    </div>

    <!-- Next Events Button -->
    @if ($hasNextWindow ?? true)
    <div class="flex justify-center" id="next-events">
        <a href="{{ route('events.add', ['date' => $next_day_window->format('Ymd')]) }}" id="add-event" class="px-6 py-3 bg-accent text-foreground border-2 border-primary font-semibold rounded-lg hover:bg-accent/80 transition-colors shadow-lg next-events whitespace-nowrap">Load Next Events</a>
    </div>
    @endif

    <script type="text/javascript">
        // init app module on document load
        $(function()
        {
            Home.loadDays();
        });
    </script>
</div>