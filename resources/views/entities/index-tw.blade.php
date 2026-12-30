@extends('layouts.app-tw')

{{-- a role's page is titled by its role ("Venues"); $roleLabel is only set for a real role, not for an alias --}}
@section('title')
{{ $rolePlural ?? 'Artists & Venues' }} @include('entities.title-crumbs', !empty($roleLabel) ? ['role' => null] : [])
@endsection

@section('select2.include')
<!-- Select2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" />
@endsection

@if (isset($entities) && count($entities) > 0)
@section('page.json')
@include('entities.index-json-ld')
@endsection
@endif

@section('content')

<!-- Page Header -->
<x-page-header title="Artists & Venues">
	<x-slot:crumbs>@include('events.crumbs-tw')</x-slot:crumbs>
	Discover venues, artists, promoters, and more.
</x-page-header>

<!-- Action Menu -->
<div class="mb-6 flex flex-wrap gap-2">
	<a href="{!! URL::route('entities.create') !!}" class="inline-flex items-center px-3 sm:px-4 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors">
		<i class="bi bi-plus-lg mr-2"></i>
		<x-short-label short="Add">{{ !empty($roleLabel) ? 'Add '.$roleLabel : 'Add Artist or Venue' }}</x-short-label>
	</a>
	@if (!empty($playerQuery))
	@include('player.launch-tw', ['query' => $playerQuery, 'label' => 'Play this list', 'shortLabel' => 'Play'])
	@endif
	<a href="{!! URL::route('entities.role', ['role' => 'artist']) !!}" class="inline-flex items-center px-3 py-2 bg-card border border-border text-muted-foreground rounded-lg hover:bg-card transition-colors text-sm">
		Artists
	</a>
	<a href="{!! URL::route('entities.role', ['role' => 'band']) !!}" class="inline-flex items-center px-3 py-2 bg-card border border-border text-muted-foreground rounded-lg hover:bg-card transition-colors text-sm">
		Bands
	</a>
	<a href="{!! URL::route('entities.role', ['role' => 'dj']) !!}" class="inline-flex items-center px-3 py-2 bg-card border border-border text-muted-foreground rounded-lg hover:bg-card transition-colors text-sm">
		DJs
	</a>
	<a href="{!! URL::route('entities.role', ['role' => 'producer']) !!}" class="inline-flex items-center px-3 py-2 bg-card border border-border text-muted-foreground rounded-lg hover:bg-card transition-colors text-sm">
		Producers
	</a>
	<a href="{!! URL::route('entities.role', ['role' => 'promoter']) !!}" class="inline-flex items-center px-3 py-2 bg-card border border-border text-muted-foreground rounded-lg hover:bg-card transition-colors text-sm">
		Promoters
	</a>
	<a href="{!! URL::route('entities.role', ['role' => 'shop']) !!}" class="inline-flex items-center px-3 py-2 bg-card border border-border text-muted-foreground rounded-lg hover:bg-card transition-colors text-sm">
		Shops
	</a>
	<a href="{!! URL::route('entities.role', ['role' => 'venue']) !!}" class="inline-flex items-center px-3 py-2 bg-card border border-border text-muted-foreground rounded-lg hover:bg-card transition-colors text-sm">
		Venues
	</a>
</div>

<!-- Filters -->
<x-filter-panel :action="route('entities.filter')" :reset-url="route('entities.reset')" :has-filter="$hasFilter">
	<x-slot:badges>
		@if(!empty($filters['name']))
		<x-filter-badge>Name: {{ $filters['name'] }}</x-filter-badge>
		@endif
		@if(!empty($filters['role']))
		<x-filter-badge>Role: {{ $roleOptions[$filters['role']] ?? 'Unknown' }}</x-filter-badge>
		@endif
		@if(!empty($filters['tag']))
		<x-filter-badge>Tag: {{ collect((array) $filters['tag'])->filter()->map(fn ($tag) => $tagOptions[$tag] ?? $tag)->implode(', ') }}</x-filter-badge>
		@endif
		@if(!empty($filters['entity_type']))
		<x-filter-badge>Type: {{ $entityTypeOptions[$filters['entity_type']] ?? 'Unknown' }}</x-filter-badge>
		@endif
		@if(!empty($filters['active_range']))
		<x-filter-badge>Active: {{ ['1-week' => '1 Week', '1-month' => '1 Month', '1-year' => '1 Year', '2-years' => '2 Years', '5-years' => '5 Years'][$filters['active_range']] ?? 'Unknown' }}</x-filter-badge>
		@endif
		@if(!empty($filters['entity_status']))
		<x-filter-badge>Status: {{ $entityStatusOptions[$filters['entity_status']] ?? 'Unknown' }}</x-filter-badge>
		@endif
		@if(isset($filters['has_photo']) && null !== ($hasPhoto = \App\Filters\HasPhotoFilter::parse($filters['has_photo'])))
		<x-filter-badge>{{ $hasPhoto ? 'Has a photo' : 'No photo' }}</x-filter-badge>
		@endif
		@if(!empty($filters['display_type']) && $filters['display_type'] !== 'all')
		<x-filter-badge>{{ ['following' => 'Followed', 'not_following' => 'Not followed', 'created' => 'Created by me', 'not_created' => 'Not created by me'][$filters['display_type']] ?? $filters['display_type'] }}</x-filter-badge>
		@endif
	</x-slot:badges>

	<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 2xl:grid-cols-6 gap-4">
		<!-- Name Filter -->
		<div class="min-w-0">
			<label for="filter_name" class="block text-sm font-medium text-muted-foreground mb-1">Name</label>
			<x-ui.input type="text"
				name="filters[name]"
				id="filter_name"
				value="{{ $filters['name'] ?? '' }}"

				placeholder="Name..." />
		</div>

		<!-- Role Filter -->
		<div class="min-w-0">
			<label for="filter_role" class="block text-sm font-medium text-muted-foreground mb-1">Role</label>
			<x-ui.select-field name="filters[role]" :options="$roleOptions" :selected="$filters['role'] ?? null"
				data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select a role" id="filter_role" />
		</div>

		<!-- Tag Filter -->
		<div class="min-w-0">
			<label for="filter_tag" class="block text-sm font-medium text-muted-foreground mb-1">Tag</label>
			<x-ui.select-field name="filters[tag]" load="tags/slug" :options="$tagOptions" :selected="$filters['tag'] ?? null"
				data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select a tag" id="filter_tag" />
		</div>

		<!-- Entity Type Filter -->
		<div class="min-w-0">
			<label for="filter_entity_type" class="block text-sm font-medium text-muted-foreground mb-1">Type</label>
			<x-ui.select-field name="filters[entity_type]" :options="$entityTypeOptions" :selected="$filters['entity_type'] ?? null"
				data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select a type" id="filter_entity_type" />
		</div>

		<!-- Entity Status Filter -->
		<div class="min-w-0">
			<label for="filter_entity_status" class="block text-sm font-medium text-muted-foreground mb-1">Status</label>
			<x-ui.select-field name="filters[entity_status]" :options="$entityStatusOptions" :selected="$filters['entity_status'] ?? null"
				data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select a status" id="filter_entity_status" />
		</div>

		<!-- Active Range Filter -->
		<div class="min-w-0">
			<label for="filter_active_range" class="block text-sm font-medium text-muted-foreground mb-1">Active Range</label>
			<x-ui.select-field name="filters[active_range]" :options="['' => 'Any', '1-day' => '1 Day', '1-week' => '1 Week', '1-month' => '1 Month', '3-months' => '3 Months', '1-year' => '1 Year', '2-years' => '2 Years', '5-years' => '5 Years']" :selected="$filters['active_range'] ?? null"
				data-theme="tailwind" class="form-select-tw" data-placeholder="Select active range" id="filter_active_range" />
		</div>

		<!-- Photo Filter (#2461) -->
		<div class="min-w-0">
			<label for="filter_has_photo" class="block text-sm font-medium text-muted-foreground mb-1">Photo</label>
			<x-ui.select-field name="filters[has_photo]" :options="['' => 'Any'] + \App\Filters\HasPhotoFilter::OPTIONS" :selected="\App\Filters\HasPhotoFilter::option($filters['has_photo'] ?? null)"
				class="form-select-tw" id="filter_has_photo" />
		</div>

		@auth
		<!-- Display Type Filter -->
		<div class="min-w-0">
			<label for="filter_display_type" class="block text-sm font-medium text-muted-foreground mb-1">Display Type</label>
			<x-ui.select name="filters[display_type]" id="filter_display_type">
				<option value="all" {{ ($filters['display_type'] ?? 'all') === 'all' ? 'selected' : '' }}>All</option>
				<option value="following" {{ ($filters['display_type'] ?? '') === 'following' ? 'selected' : '' }}>Followed</option>
				<option value="not_following" {{ ($filters['display_type'] ?? '') === 'not_following' ? 'selected' : '' }}>Not followed</option>
				<option value="created" {{ ($filters['display_type'] ?? '') === 'created' ? 'selected' : '' }}>Created by me</option>
				<option value="not_created" {{ ($filters['display_type'] ?? '') === 'not_created' ? 'selected' : '' }}>Not created by me</option>
			</x-ui.select>
		</div>
		@endauth
	</div>

	<x-slot:actions>
		@if($hasFilter)
		<button type="button" id="copy-filter-url-btn" class="px-4 py-2 bg-card border border-border text-foreground rounded-lg hover:bg-accent transition-colors flex items-center gap-2">
			<i class="bi bi-link-45deg"></i>
			<span>Copy Filter URL</span>
		</button>
		@endif
	</x-slot:actions>
</x-filter-panel>

<x-list-toolbar heading="Artists & Venues" view-switch :posters="false" :paginator="$entities ?? null" :limit="$limit ?? 10" :sort="$sort ?? 'entities.name'" :direction="$direction ?? 'asc'"
	:limit-options="$limitOptions" :sort-options="$sortOptions" />


<!-- Main Entity List -->
<div class="mb-6">
	@include('entities.grid-tw', ['entities' => $entities])
</div>
<x-list-more :paginator="$entities" />

<br>
<x-list-toolbar :paginator="$entities ?? null" :limit="$limit ?? 10" :sort="$sort ?? 'entities.name'" :direction="$direction ?? 'asc'"
	:limit-options="$limitOptions" :sort-options="$sortOptions" />

@stop

@section('footer')
<script>
	// Copy filter URL functionality
	document.getElementById('copy-filter-url-btn')?.addEventListener('click', function() {
		const filters = @json($filters ?? []);
		const sort = @json($sort ?? '');
		const direction = @json($direction ?? '');
		const limit = @json($limit ?? null);

		const params = new URLSearchParams();

		if (filters && Object.keys(filters).length > 0) {
			for (const [key, value] of Object.entries(filters)) {
				if (value !== null && value !== '' && value !== undefined) {
					if (Array.isArray(value)) {
						value.forEach(v => {
							if (v !== null && v !== '') {
								params.append(`filters[${key}][]`, v);
							}
						});
					} else if (typeof value === 'object' && value !== null) {
						for (const [subKey, subValue] of Object.entries(value)) {
							if (subValue !== null && subValue !== '') {
								params.append(`filters[${key}][${subKey}]`, subValue);
							}
						}
					} else {
						params.append(`filters[${key}]`, value);
					}
				}
			}
		}

		if (sort) params.append('sort', sort);
		if (direction) params.append('direction', direction);
		if (limit) params.append('limit', limit);

		const baseUrl = '{{ Route::has('entities.applyFilterFromUrl') ? route('entities.applyFilterFromUrl') : route('entities.filter') }}';
		const fullUrl = `${baseUrl}?${params.toString()}`;

		const btn = document.getElementById('copy-filter-url-btn');

		function showCopiedFeedback() {
			const originalContent = btn.innerHTML;
			btn.innerHTML = '<i class="bi bi-check2"></i><span>Copied!</span>';
			btn.classList.add('bg-success/10', 'border-success/50', 'text-success');
			setTimeout(function() {
				btn.innerHTML = originalContent;
				btn.classList.remove('bg-success/10', 'border-success/50', 'text-success');
			}, 2000);
		}

		function copyToClipboard(url) {
			navigator.clipboard.writeText(url).then(showCopiedFeedback).catch(function() {
				alert('Failed to copy URL. Please copy manually: ' + url);
			});
		}

		// Shorten the URL before copying
		const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
		fetch('{{ route('short-url.shorten') }}', {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-CSRF-TOKEN': csrfToken,
				'Accept': 'application/json',
			},
			body: JSON.stringify({ url: fullUrl }),
		})
		.then(function(response) { return response.json(); })
		.then(function(data) { copyToClipboard(data.short_url || fullUrl); })
		.catch(function() { copyToClipboard(fullUrl); });
	});
</script>
@endsection
