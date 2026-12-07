@extends('layouts.app-tw')

@section('title', 'Categories')

@section('content')

<div class="container mx-auto">
	<!-- Page Header -->
	<div class="flex justify-between items-center mb-6">
		<h1 class="text-3xl font-bold text-primary">Categories</h1>
		@can('edit_category')
		<a href="{{ route('categories.create') }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
			<i class="bi bi-plus-circle mr-2"></i>
			Add Category
		</a>
		@endcan
	</div>

	<!-- Filters -->
	<x-filter-panel :action="route('categories.filter')" :reset-url="route('categories.reset')" :has-filter="$hasFilter" :open="$hasFilter">
		<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
			<div>
				<label for="filter_name" class="block text-sm font-medium text-foreground mb-1">Name</label>
				<input type="text" name="filters[name]" id="filter_name" value="{{ $filters['name'] ?? '' }}" class="w-full px-3 py-2 bg-input border border-input rounded-lg text-foreground">
			</div>
		</div>
	</x-filter-panel>

	<x-list-toolbar heading="Categories" :paginator="$categories ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Categories List -->
	@include('categories.list-tw', ['categories' => $categories])

	<x-list-toolbar :paginator="$categories ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />
</div>

@stop
