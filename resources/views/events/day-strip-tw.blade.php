{{--
    The date strip above the home page's days (#2511): back, a week of days as
    tabs, forward. A day that is on the page is a link to its section; any
    other starts the days at that date (#2549).

    $date       string         the first day shown ('' is today)
    $stripDays  list<Carbon>   the tabs, from EventDateRange::strip()
    $prev_day_window, $next_day_window, $hasPrevWindow, $hasNextWindow: the arrows
--}}
@php
    $today = \Carbon\Carbon::now('America/New_York')->format('Y-m-d');
    $first = \Carbon\Carbon::parse($date ?: $today)->format('Y-m-d');
    $arrow = 'flex-shrink-0 inline-flex items-center justify-center w-10 h-10 rounded-lg border border-border bg-card text-muted-foreground hover:bg-accent hover:text-foreground transition-colors';
@endphp
<nav aria-label="Days" class="flex items-center gap-2 min-w-0">
	@if ($hasPrevWindow ?? true)
	<a href="{{ route('events.upcoming', ['date' => $prev_day_window->format('Ymd')]) }}" rel="nofollow" aria-label="Earlier days" title="Earlier days" class="{{ $arrow }}"><i class="bi bi-chevron-left" aria-hidden="true"></i></a>
	@endif
	<div class="flex-1 min-w-0 flex gap-1 overflow-x-auto custom-scrollbar">
		@foreach ($stripDays ?? [] as $tab)
		@php
			$isFirst = $tab->format('Y-m-d') === $first;
			$ahead = \Carbon\Carbon::parse($first)->diffInDays($tab->format('Y-m-d'), false);
			$onPage = $ahead >= 0 && $ahead < ($window ?? 4);
		@endphp
		<a href="{{ $onPage ? '#day-'.$tab->format('Y-m-d') : ($tab->format('Y-m-d') === $today ? route('events.upcoming') : route('events.upcoming', ['date' => $tab->format('Ymd')])) }}" rel="nofollow"
			@if ($isFirst) aria-current="date" @endif
			@class([
				'flex-1 min-w-[3.75rem] px-2 py-1.5 rounded-lg border text-center leading-tight whitespace-nowrap transition-colors',
				'bg-accent border-primary text-foreground' => $isFirst,
				'bg-card border-border text-muted-foreground hover:bg-accent hover:text-foreground' => !$isFirst,
			])>
			<span class="block text-xs">{{ $tab->format('Y-m-d') === $today ? 'Today' : $tab->format('D') }}</span>
			<span class="block text-sm font-semibold">{{ $tab->format('M j') }}</span>
		</a>
		@endforeach
	</div>
	@if ($hasNextWindow ?? true)
	<a href="{{ route('events.upcoming', ['date' => $next_day_window->format('Ymd')]) }}" rel="nofollow" aria-label="Later days" title="Later days" class="{{ $arrow }}"><i class="bi bi-chevron-right" aria-hidden="true"></i></a>
	@endif
</nav>
{{-- on a phone the strip scrolls sideways: start it at the chosen day --}}
<script>
	(function (tab) { if (tab) { tab.parentElement.scrollLeft = tab.offsetLeft - tab.parentElement.offsetLeft - 8; } })(document.currentScript.previousElementSibling.querySelector('[aria-current]'));
</script>
