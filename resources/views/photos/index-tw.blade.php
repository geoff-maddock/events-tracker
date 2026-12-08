@extends('layouts.app-tw')

@section('title', 'Photos - Grid')

@section('content')

<div class="flex flex-col gap-6">
	<!-- Header & Actions -->
	<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
		<div class="text-2xl font-bold text-foreground flex items-center gap-2">
			<h1>Photos</h1> @include('photos.crumbs')
		</div>
	</div>

	<!-- Filters -->
	<x-filter-panel :action="route($filterRoute ?? 'photos.filter')" :reset-url="route('photos.reset', ['redirect' => $redirect ?? 'photos.index', 'key' => $key ?? 'internal_photo_index'])" :has-filter="$hasFilter" :open="$hasFilter">
		<div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
			<!-- Name Filter -->
			<div>
				<label for="filter_name" class="block text-sm font-medium text-muted-foreground mb-1">Name</label>
				<input type="text"
					name="filters[name]"
					id="filter_name"
					value="{{ $filters['name'] ?? '' }}"
					class="form-input-tw"
					placeholder="Photo name...">
			</div>

			<!-- Is Primary Filter -->
			<div>
				<label for="filter_is_primary" class="block text-sm font-medium text-muted-foreground mb-1">Is Primary</label>
				<input type="text"
					name="filters[is_primary]"
					id="filter_is_primary"
					value="{{ $filters['is_primary'] ?? '' }}"
					class="form-input-tw"
					placeholder="0 or 1">
			</div>

			<!-- Tag Filter -->
			<div>
				<label for="filter_tag" class="block text-sm font-medium text-muted-foreground mb-1">Tag</label>
				<x-ui.select-field name="filters[tag]" :options="$tagOptions" :selected="$filters['tag'] ?? null"
					data-theme="bootstrap-5" class="form-select-tw select2" data-placeholder="Select a tag" id="filter_tag" />
			</div>

			<!-- Related Entity Filter -->
			<div>
				<label for="filter_related" class="block text-sm font-medium text-muted-foreground mb-1">Related artist or venue</label>
				<x-ui.select-field name="filters[related]" :options="$relatedOptions" :selected="$filters['related'] ?? null"
					data-theme="bootstrap-5" class="form-select-tw select2" data-placeholder="Select an artist or venue" id="filter_related" />
			</div>

			<!-- Is Event Filter -->
			<div>
				<label for="filter_is_event" class="block text-sm font-medium text-muted-foreground mb-1">Is Event</label>
				<input type="text"
					name="filters[is_event]"
					id="filter_is_event"
					value="{{ $filters['is_event'] ?? '' }}"
					class="form-input-tw"
					placeholder="0 or 1">
			</div>
		</div>
	</x-filter-panel>

	<x-list-toolbar heading="Photos" :paginator="$photos ?? null" :limit="$limit ?? 24" :sort="$sort ?? 'photos.created_at'" :direction="$direction ?? 'desc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Grid Content -->
	@if (isset($photos) && count($photos) > 0)
		<div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-4">
			@foreach ($photos as $photo)
				@include('photos.cell-tw', ['photo' => $photo])
			@endforeach
		</div>

		<x-list-toolbar :paginator="$photos ?? null" :limit="$limit ?? 24" :sort="$sort ?? 'photos.created_at'" :direction="$direction ?? 'desc'"
			:limit-options="$limitOptions" :sort-options="$sortOptions" />
	@else
		<x-empty-state icon="bi-image" boxed>No photos found matching your criteria.</x-empty-state>
	@endif
</div>

@stop

