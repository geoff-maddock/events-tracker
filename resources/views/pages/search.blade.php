@extends('layouts.app-tw')

@section('title','Search Results')

@section('meta.robots')
<meta name="robots" content="noindex, follow">
@endsection

@section('content')

<!-- Page Header -->
<x-page-header title="Search Results">
	@if(isset($search))
	Results for: <span class="text-foreground font-semibold">"{{ $search }}"</span>
	@endif
</x-page-header>

@if (! empty($spelling))
<p class="mb-6 text-foreground" role="status">
	Nothing found for &ldquo;{{ $search }}&rdquo;. Showing results for
	<a href="{{ route('pages.search', ['keyword' => $spelling]) }}" class="font-semibold underline">{{ $spelling }}</a>.
</p>
@endif

<!-- Jump Links -->
<div class="mb-6 flex flex-wrap gap-2">
	@if (isset($events) && count($events) > 0)
	<a href="#events-results" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
		<i class="bi bi-calendar-event mr-2"></i>
		Events ({{ $eventsCount }})
	</a>
	@endif

	@if (isset($modulesCount) && $modulesCount > 0)
	<a href="#modules-results" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
		<i class="bi bi-grid-3x3-gap mr-2"></i>
		Pages ({{ $modulesCount }})
	</a>
	@endif

	@if (isset($entities) && $entitiesCount > 0)
	<a href="#entities-results" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
		<i class="bi bi-people mr-2"></i>
		Artists &amp; Venues ({{ $entitiesCount }})
	</a>
	@endif

	@if (isset($series) && count($series) > 0)
	<a href="#series-results" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
		<i class="bi bi-collection mr-2"></i>
		Series ({{ $seriesCount }})
	</a>
	@endif
	
	@if (isset($tags) && $tagsCount > 0)
	<a href="#tags-results" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
		<i class="bi bi-tags mr-2"></i>
		Tags ({{ $tagsCount }})
	</a>
	@endif

	@if (isset($threads) && count($threads) > 0)
	<a href="#threads-results" class="inline-flex items-center px-4 py-2 bg-card border-2 border-primary text-foreground rounded-lg hover:bg-accent transition-colors text-sm font-medium">
		<i class="bi bi-chat mr-2"></i>
		Threads ({{ $threadsCount }})
	</a>
	@endif
</div>

<div class="space-y-6">
	<!-- Events Results -->
	@if (isset($events) && count($events) > 0)
	<div id="events-results" class="card-tw scroll-mt-6">
		<div class="p-4 border-b border-border flex items-center justify-between">
			<div class="flex items-center gap-3">
				<h2 class="text-xl font-semibold text-foreground">Events</h2>
				<span class="badge-tw bg-muted text-foreground">{{ $eventsCount }}</span>
			</div>
			<x-card-view-switch class="ml-auto mr-3" />
			<button type="button" class="text-muted-foreground hover:text-foreground" onclick="toggleSection('search-events')" aria-expanded="true" aria-controls="search-events" aria-label="Show or hide events" title="Show or hide">
				<i class="bi bi-eye-fill" aria-hidden="true"></i>
			</button>
		</div>
		<div id="search-events" class="p-4">
			@php
				$now = \Carbon\Carbon::now();
				$upcomingEvents = $events->getCollection()->filter(fn ($e) => $e->start_at && $e->start_at >= $now);
				$pastEvents     = $events->getCollection()->reject(fn ($e) => $e->start_at && $e->start_at >= $now);
			@endphp

			@if ($upcomingEvents->isNotEmpty())
			<div class="mb-5">
				<h3 class="text-sm font-semibold uppercase tracking-wide text-muted-foreground mb-3 flex items-center gap-2">
					<i class="bi bi-calendar-event"></i>
					Upcoming
					<span class="badge-tw bg-muted text-foreground text-xs">{{ $upcomingEvents->count() }}</span>
				</h3>
				<div class="event-grid-tw [--event-grid-gap:1rem]">
					@foreach($upcomingEvents as $event)
					@include('events.card-tw', ['event' => $event])
					@php unset($event); @endphp
					@endforeach
				</div>
			</div>
			@endif

			@if ($pastEvents->isNotEmpty())
			<div>
				@if ($upcomingEvents->isNotEmpty())
				<h3 class="text-sm font-semibold uppercase tracking-wide text-muted-foreground mb-3 flex items-center gap-2">
					<i class="bi bi-clock-history"></i>
					Past
					<span class="badge-tw bg-muted text-foreground text-xs">{{ $pastEvents->count() }}</span>
				</h3>
				@endif
				<div class="event-grid-tw [--event-grid-gap:1rem]">
					@foreach($pastEvents as $event)
					@include('events.card-tw', ['event' => $event])
					@php unset($event); @endphp
					@endforeach
				</div>
			</div>
			@endif

			<div class="mt-4">
				{!! $events->appends(['keyword' => $search])->links('vendor.pagination.tailwind') !!}
			</div>
		</div>
	</div>
	@else
	<x-empty-state icon="bi-calendar-x" boxed compact>No matching events found.</x-empty-state>
	@endif

	<!-- Pages / Modules Results -->
	@if (isset($modules) && $modulesCount > 0)
	<div id="modules-results" class="card-tw scroll-mt-6">
		<div class="p-4 border-b border-border flex items-center justify-between">
			<div class="flex items-center gap-3">
				<h2 class="text-xl font-semibold text-foreground">Pages</h2>
				<span class="badge-tw bg-muted text-foreground">{{ $modulesCount }}</span>
			</div>
			<button type="button" class="text-muted-foreground hover:text-foreground" onclick="toggleSection('search-modules')" aria-expanded="true" aria-controls="search-modules" aria-label="Show or hide pages" title="Show or hide">
				<i class="bi bi-eye-fill" aria-hidden="true"></i>
			</button>
		</div>
		<div id="search-modules" class="p-4">
			<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
				@foreach($modules as $module)
				<a href="{{ url($module['url']) }}" class="block p-4 bg-muted/50 hover:bg-muted rounded-lg border border-border hover:border-primary transition-all group">
					<div class="flex items-start gap-3">
						<div class="p-2 bg-primary/10 rounded-lg group-hover:bg-primary/20 transition-colors">
							<i class="{{ $module['icon'] }} text-primary text-xl"></i>
						</div>
						<div class="flex-1">
							<h3 class="font-semibold text-foreground group-hover:text-primary transition-colors">{{ $module['name'] }}</h3>
							<p class="text-sm text-muted-foreground mt-1">{{ $module['description'] }}</p>
						</div>
					</div>
				</a>
				@endforeach
			</div>
		</div>
	</div>
	@endif

	<!-- Entities Results -->
	@if (isset($entities) && $entitiesCount > 0)
	<div id="entities-results" class="card-tw scroll-mt-6">
		<div class="p-4 border-b border-border flex items-center justify-between">
			<div class="flex items-center gap-3">
				<h2 class="text-xl font-semibold text-foreground">Artists &amp; Venues</h2>
				<span class="badge-tw bg-muted text-foreground">{{ $entitiesCount }}</span>
			</div>
			<button type="button" class="text-muted-foreground hover:text-foreground" onclick="toggleSection('search-entities')" aria-expanded="true" aria-controls="search-entities" aria-label="Show or hide artists and venues" title="Show or hide">
				<i class="bi bi-eye-fill" aria-hidden="true"></i>
			</button>
		</div>
		<div id="search-entities" class="p-4">
			<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
				@foreach($entities as $entity)
				@include('entities.card-tw', ['entity' => $entity])
				@endforeach
			</div>
			<div class="mt-4">
				{!! $entities->appends(['keyword' => $search])->links('vendor.pagination.tailwind') !!}
			</div>
		</div>
	</div>
	@else
	<x-empty-state icon="bi-people" boxed compact>No matching artists or venues found.</x-empty-state>
	@endif

	<!-- Series Results -->
	@if (isset($series) && count($series) > 0)
	<div id="series-results" class="card-tw scroll-mt-6">
		<div class="p-4 border-b border-border flex items-center justify-between">
			<div class="flex items-center gap-3">
				<h2 class="text-xl font-semibold text-foreground">Series</h2>
				<span class="badge-tw bg-muted text-foreground">{{ $seriesCount }}</span>
			</div>
			<button type="button" class="text-muted-foreground hover:text-foreground" onclick="toggleSection('search-series')" aria-expanded="true" aria-controls="search-series" aria-label="Show or hide series" title="Show or hide">
				<i class="bi bi-eye-fill" aria-hidden="true"></i>
			</button>
		</div>
		<div id="search-series" class="p-4">
			@php
				$now = $now ?? \Carbon\Carbon::now();
				$upcomingSeries = $series->getCollection()->filter(fn ($s) => $s->start_at && $s->start_at >= $now);
				$pastSeries     = $series->getCollection()->reject(fn ($s) => $s->start_at && $s->start_at >= $now);
			@endphp

			@if ($upcomingSeries->isNotEmpty())
			<div class="mb-5">
				<h3 class="text-sm font-semibold uppercase tracking-wide text-muted-foreground mb-3 flex items-center gap-2">
					<i class="bi bi-calendar-event"></i>
					Upcoming
					<span class="badge-tw bg-muted text-foreground text-xs">{{ $upcomingSeries->count() }}</span>
				</h3>
				<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
					@foreach($upcomingSeries as $s)
					@include('series.card-tw', ['series' => $s, 'autoRelateKeyword' => $search])
					@php unset($s); @endphp
					@endforeach
				</div>
			</div>
			@endif

			@if ($pastSeries->isNotEmpty())
			<div>
				@if ($upcomingSeries->isNotEmpty())
				<h3 class="text-sm font-semibold uppercase tracking-wide text-muted-foreground mb-3 flex items-center gap-2">
					<i class="bi bi-clock-history"></i>
					Past
					<span class="badge-tw bg-muted text-foreground text-xs">{{ $pastSeries->count() }}</span>
				</h3>
				@endif
				<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
					@foreach($pastSeries as $s)
					@include('series.card-tw', ['series' => $s, 'autoRelateKeyword' => $search])
					@php unset($s); @endphp
					@endforeach
				</div>
			</div>
			@endif

			<div class="mt-4">
				{!! $series->appends(['keyword' => $search])->links('vendor.pagination.tailwind') !!}
			</div>
		</div>
	</div>
	@endif

		<!-- Tags Results -->
	@if (isset($tags) && $tagsCount > 0)
	<div id="tags-results" class="card-tw scroll-mt-6">
		<div class="p-4 border-b border-border flex items-center justify-between">
			<div class="flex items-center gap-3">
				<h2 class="text-xl font-semibold text-foreground">Tags</h2>
				<span class="badge-tw bg-muted text-foreground">{{ $tagsCount }}</span>
			</div>
			<button type="button" class="text-muted-foreground hover:text-foreground" onclick="toggleSection('search-tags')" aria-expanded="true" aria-controls="search-tags" aria-label="Show or hide tags" title="Show or hide">
				<i class="bi bi-eye-fill" aria-hidden="true"></i>
			</button>
		</div>
		<div id="search-tags" class="p-4">
			<div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
				@foreach($tags as $tag)
					@include('tags.grid-card-tw')
				@endforeach
			</div>
			<div class="mt-4">
				{!! $tags->appends(['keyword' => $search])->links('vendor.pagination.tailwind') !!}
			</div>
		</div>
	</div>
	@endif

	<!-- Threads Results -->
	@if (isset($threads) && count($threads) > 0)
	<div id="threads-results" class="card-tw scroll-mt-6">
		<div class="p-4 border-b border-border flex items-center justify-between">
			<div class="flex items-center gap-3">
				<h2 class="text-xl font-semibold text-foreground">Threads</h2>
				<span class="badge-tw bg-muted text-foreground">{{ $threadsCount }}</span>
			</div>
			<button type="button" class="text-muted-foreground hover:text-foreground" onclick="toggleSection('search-threads')" aria-expanded="true" aria-controls="search-threads" aria-label="Show or hide threads" title="Show or hide">
				<i class="bi bi-eye-fill" aria-hidden="true"></i>
			</button>
		</div>
		<div id="search-threads" class="p-4 space-y-4">
			@foreach($threads as $thread)
			@include('threads.card-tw', ['thread' => $thread])
			@php unset($thread); @endphp
			@endforeach
			<div class="mt-4">
				{!! $threads->appends(['keyword' => $search])->links('vendor.pagination.tailwind') !!}
			</div>
		</div>
	</div>
	@endif
</div>

@stop

@section('footer')
<script>
function toggleSection(sectionId) {
	const section = document.getElementById(sectionId);
	if (section) {
		const hidden = section.classList.toggle('hidden');
		const button = document.querySelector('[aria-controls="' + sectionId + '"]');
		if (button) {
			button.setAttribute('aria-expanded', String(!hidden));
		}
	}
}
</script>
@stop
