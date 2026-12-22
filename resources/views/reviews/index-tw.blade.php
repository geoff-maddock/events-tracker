@extends('layouts.app-tw')

@section('title','Reviews')

@section('content')

<div class="flex flex-col gap-6">
	<!-- Header -->
	<x-page-header title="Reviews" flush>
		<x-slot:crumbs>@include('reviews.crumbs')</x-slot:crumbs>
	</x-page-header>

	<!-- Filters -->
	<x-filter-panel :action="route($filterRoute ?? 'reviews.filter')" :reset-url="route('reviews.reset')" :has-filter="$hasFilter" :open="$hasFilter">
		<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
			<!-- Review Filter -->
			<div>
				<label for="filter_review" class="block text-sm font-medium text-muted-foreground mb-1">Review</label>
				<x-ui.input type="text"
					name="filters[review]"
					id="filter_review"
					value="{{ $filters['review'] ?? '' }}"

					placeholder="Search reviews..." />
			</div>

			<!-- User Filter -->
			<div>
				<label for="filter_user" class="block text-sm font-medium text-muted-foreground mb-1">User</label>
				<x-ui.select-field name="filters[user]" :options="$userOptions" :selected="$filters['user'] ?? null"
					data-theme="bootstrap-5" class="form-select-tw select2" data-placeholder="Select a user" id="filter_user" />
			</div>

			<!-- Review Type Filter -->
			<div>
				<label for="filter_review_type" class="block text-sm font-medium text-muted-foreground mb-1">Type</label>
				<x-ui.select-field name="filters[review_type]" :options="$reviewTypeOptions" :selected="$filters['review_type'] ?? null"
					data-theme="bootstrap-5" class="form-select-tw select2" data-placeholder="Select a type" id="filter_review_type" />
			</div>
		</div>
	</x-filter-panel>

	<x-list-toolbar :paginator="$reviews ?? null" :limit="$limit ?? 10" :sort="$sort ?? 'name'" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Reviews List -->
	@if (isset($reviews) && count($reviews) > 0)
		<div>
			<!-- Reviews -->
			<h2 class="sr-only">Reviews</h2>
			@include('reviews.list-tw', ['reviews' => $reviews])
			<x-list-more :paginator="$reviews" />

			<x-list-toolbar class="mt-6" :paginator="$reviews ?? null" :limit="$limit ?? 10" :sort="$sort ?? 'name'" :direction="$direction ?? 'asc'"
				:limit-options="$limitOptions" :sort-options="$sortOptions" />
		</div>
	@else
		<x-empty-state icon="bi-star" boxed>No reviews found matching your criteria.</x-empty-state>
	@endif
</div>

@stop

