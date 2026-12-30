@extends('layouts.app-tw')

@section('title', $window->title() . ($activeTag ? ' — ' . $activeTag->name : ''))

@php
    $desc = $window->metaDescription($stats);
    $tagLinks = $stats['tagLinks'] ?? [];
    $visibleTagCount = \App\Services\EventTimeWindowStats::TAG_LINKS_VISIBLE;
@endphp

@section('description', $desc)
@section('og-description', $desc)

@if ($events->isNotEmpty() && ! $activeTag)
@section('page.json')
@include('events.index-json-ld', [
    'pageUrl' => url($window->path()),
    'pageName' => $window->h1(),
    'pageDesc' => $desc,
])
@endsection
@endif

@section('content')

<!-- Page Header -->
<x-page-header>
	<x-slot:title>{{ $window->h1() }}{{ $activeTag ? ' — ' . $activeTag->name : '' }}</x-slot:title>
	{{ $desc }}
	@if ($playerQuery || auth()->user()?->can('admin'))
	<x-slot:actions>
		@if ($playerQuery)
		@include('player.launch-tw', ['query' => $playerQuery, 'label' => 'Play '.strtolower($window->label()), 'shortLabel' => 'Play'])
		@endif
		@can('admin')
		<a href="{{ route('posters.window', ['window' => $window->value] + ($activeTag ? ['tag' => $activeTag->slug] : [])) }}" class="inline-flex items-center px-3 sm:px-4 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors" data-poster-link>
			<i class="bi bi-image mr-2" aria-hidden="true"></i>
			Poster
		</a>
		@endcan
	</x-slot:actions>
	@endif
</x-page-header>

<!-- Other windows -->
<div class="mb-4 flex flex-wrap gap-2">
	@foreach (\App\Enums\EventTimeWindow::cases() as $otherWindow)
	<a href="{{ url($otherWindow->path()) }}"
		class="inline-flex items-center px-3 py-1 rounded-full text-sm border transition-colors {{ $otherWindow === $window ? 'bg-primary text-primary-foreground border-primary' : 'border-border text-muted-foreground hover:bg-accent' }}">
		{{ $otherWindow->label() }}
	</a>
	@endforeach
</div>

<!-- Tag drill-down pills -->
@if (! empty($tagLinks))
<div class="mb-6 flex flex-wrap items-center gap-2" x-data="{ expanded: false }">
	@foreach ($tagLinks as $index => $tagLink)
	@php
		$isActive = $activeTag && $activeTag->slug === $tagLink['slug'];
		$isFolded = $index >= $visibleTagCount && ! $isActive;
	@endphp
	<a href="{{ $isActive ? url($window->path()) : url($window->path()) . '?tag=' . urlencode($tagLink['slug']) }}"
		@if ($isFolded) x-show="expanded" style="display: none;" @endif
		title="{{ $isActive ? 'Clear tag filter' : 'Only ' . $tagLink['name'] . ' events' }}"
		class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs border transition-colors {{ $isActive ? 'bg-primary text-primary-foreground border-primary' : 'border-border text-muted-foreground hover:bg-accent' }}">
		{{ $tagLink['name'] }}
		<span class="{{ $isActive ? 'text-primary-foreground/80' : 'text-muted-foreground/70' }}">{{ $tagLink['count'] }}</span>
		@if ($isActive)
		<i class="bi bi-x ml-0.5" aria-hidden="true"></i>
		@endif
	</a>
	@endforeach
	@if (count($tagLinks) > $visibleTagCount)
	<button type="button" x-show="! expanded" @click="expanded = true"
		class="inline-flex items-center px-3 py-1 rounded-full text-xs border border-border text-muted-foreground hover:bg-accent transition-colors"
		aria-label="Show all tags">
		&hellip;
	</button>
	@endif
</div>
@endif

@if ($events->isNotEmpty())
<div class="mb-4 flex flex-wrap items-center justify-between gap-3">
	<div>{!! $events->onEachSide(2)->links('vendor.pagination.tailwind') !!}</div>
	<x-card-view-switch class="ml-auto" />
</div>

<div class="event-grid-tw" data-list-items>
	@foreach ($events as $event)
	@include('events.card-tw', ['event' => $event])
	@endforeach
</div>
<x-list-more :paginator="$events" />

<div class="mt-4">
	{!! $events->onEachSide(2)->links('vendor.pagination.tailwind') !!}
</div>
@else
<x-empty-state icon="bi-calendar-x">
	No {{ $activeTag ? $activeTag->name.' ' : '' }}events found for this window yet.
	<x-slot:actions>
		<a href="{{ $activeTag ? url($window->path()) : url('/events') }}" class="inline-flex items-center text-primary hover:text-primary/90">
			<i class="bi bi-arrow-left mr-2" aria-hidden="true"></i>
			View all {{ $activeTag ? strtolower($window->label()).' ' : '' }}events
		</a>
	</x-slot:actions>
</x-empty-state>
@endif

@endsection
