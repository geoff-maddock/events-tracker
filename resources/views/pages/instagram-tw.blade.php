{{--
    The page the Instagram bio link opens (#2580), for a phone first: pick what
    to follow, today's events, the weekend's.

    $picks         popular artists and venues the visitor doesn't follow yet
    $days          today's events, by Y-m-d
    $weekendDays   the weekend's, by Y-m-d, today left out; $weekendLabel names it
    $perDay        events listed per day before the link to the whole day
--}}
@extends('layouts.app-tw')

@section('title', 'Shows in Pittsburgh today and this weekend')
@section('description', 'Follow the venues and artists you like and see what is on in Pittsburgh today and this weekend.')
@section('og-description', 'Follow the venues and artists you like and see what is on in Pittsburgh today and this weekend.')

{{-- the same events as the home page and the weekend page, which are the ones for search engines --}}
@section('meta.robots')
<meta name="robots" content="noindex, follow">
@endsection

@php $shownFirst = 6; @endphp

@section('content')
<div class="max-w-5xl mx-auto space-y-8">
	{{-- as on the home page: during the season, so the bio link can point here and still lead to Wrapped --}}
	@if (!empty($siteWrappedYear) && Route::has('wrapped.site'))
	@include('wrapped.subject-link-tw', [
		'wrappedUrl' => route('wrapped.site', ['year' => $siteWrappedYear]),
		'wrappedYear' => $siteWrappedYear,
		'wrappedName' => config('app.app_name'),
		'wrappedNote' => 'The whole scene\'s year in shows, as a story you can save as a video.',
	])
	@endif

	{{-- the top bar has search; the other ways in are at the end, so the picks are on the first screen --}}
	<x-page-header title="Pittsburgh shows, all in one place" flush>
		Concerts, club nights and DIY shows, updated every day.
	</x-page-header>

	@if ($picks->isNotEmpty())
	<section aria-labelledby="ig-follow-title" class="rounded-lg border border-border bg-card p-4 sm:p-6" x-data="{ picked: [], all: false }">
		<h2 id="ig-follow-title" class="text-xl font-semibold text-foreground">Follow your favorite venues and artists</h2>
		<p class="mt-1 text-sm text-muted-foreground">Pick a few and we'll email you their upcoming shows once a week.</p>

		<form method="POST" action="{{ route('instagram.landing.follow') }}" class="mt-4">
			@csrf
			<div class="grid grid-cols-2 lg:grid-cols-3 gap-2">
				@foreach ($picks as $pick)
				<label @if ($loop->index >= $shownFirst) x-show="all" x-cloak @endif
					class="flex items-center gap-2 min-w-0 min-h-12 p-2 rounded-lg border border-border hover:bg-accent cursor-pointer transition-colors has-[:checked]:border-primary has-[:checked]:bg-primary/10">
					<x-ui.checkbox name="entities[]" value="{{ $pick->id }}" x-model="picked" class="shrink-0" />
					@if ($thumbnail = $pick->getPrimaryPhotoThumbnailPath())
					<img src="{{ $thumbnail }}" alt="" loading="lazy" class="hidden sm:block w-8 h-8 rounded-lg object-cover shrink-0">
					@endif
					<span class="min-w-0 text-sm leading-tight text-foreground line-clamp-2 break-words">{{ $pick->name }}</span>
				</label>
				@endforeach
			</div>

			<div class="mt-4 flex flex-wrap items-center gap-x-4 gap-y-2">
				<x-ui.button type="submit" size="lg" ::disabled="picked.length === 0">
					<span x-text="picked.length ? 'Follow ' + picked.length : 'Follow'">Follow</span>
				</x-ui.button>
				@if ($picks->count() > $shownFirst)
				<button type="button" x-show="!all" @click="all = true" class="py-2 text-sm text-primary hover:underline">Show more</button>
				@endif
				@guest
				<p class="text-sm text-muted-foreground">Free account. <a href="{{ route('login') }}" class="text-primary hover:underline">Already have one? Sign in</a></p>
				@endguest
			</div>
		</form>
	</section>
	@endif

	<section aria-labelledby="ig-today-title">
		<h2 id="ig-today-title" class="mb-3 text-xl font-semibold text-foreground">Today</h2>
		@foreach ($days as $key => $events)
		@include('pages.instagram-day-tw', ['key' => $key, 'events' => $events])
		@endforeach
	</section>

	<section aria-labelledby="ig-weekend-title">
		<div class="mb-3 flex items-baseline justify-between gap-3">
			<h2 id="ig-weekend-title" class="text-xl font-semibold text-foreground">{{ $weekendLabel }}</h2>
			@if ($weekendLabel === 'This weekend')
			<a href="{{ route('events.thisWeekend') }}" class="py-2 text-sm text-primary hover:underline">See it all</a>
			@endif
		</div>
		<div class="space-y-6">
			@foreach ($weekendDays as $key => $events)
			<div>
				<p class="mb-2 font-medium text-muted-foreground">{{ \Carbon\Carbon::parse($key)->format('l, F j') }}</p>
				@include('pages.instagram-day-tw', ['key' => $key, 'events' => $events])
			</div>
			@endforeach
		</div>
	</section>

	<nav aria-label="More ways to find shows" class="flex flex-wrap gap-2">
		<x-ui.button :href="route('pages.search')" variant="outline" size="lg"><i class="bi bi-search" aria-hidden="true"></i> Search</x-ui.button>
		<x-ui.button :href="route('calendar')" variant="outline" size="lg"><i class="bi bi-calendar3" aria-hidden="true"></i> Calendar</x-ui.button>
		<x-ui.button :href="route('events.create')" variant="outline" size="lg"><i class="bi bi-plus-lg" aria-hidden="true"></i> Add an event</x-ui.button>
	</nav>
</div>
@endsection
