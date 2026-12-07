@extends('layouts.app-tw')

@section('title', 'Groups')

@section('content')

<div class="container mx-auto">
	<!-- Page Header -->
	<div class="flex justify-between items-center mb-6">
		<h1 class="text-3xl font-bold text-primary">Groups</h1>
		<a href="{{ route('groups.create') }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
			<i class="bi bi-plus-circle mr-2"></i>
			Add Group
		</a>
	</div>

	<!-- Filters -->
	<x-filter-panel :action="route('groups.filter')" :reset-url="route('groups.reset')" :has-filter="$hasFilter">
		<x-slot:badges>
			@if(!empty($filters['name']))
			<x-filter-badge>Name: {{ $filters['name'] }}</x-filter-badge>
			@endif
			@if(!empty($filters['label']))
			<x-filter-badge>Label: {{ $filters['label'] }}</x-filter-badge>
			@endif
			@if(!empty($filters['level']))
			<x-filter-badge>Level: {{ $filters['level'] }}</x-filter-badge>
			@endif
		</x-slot:badges>

		<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
			<div>
				<label for="filter_name" class="block text-sm font-medium text-foreground mb-1">Name</label>
				<input type="text" name="filters[name]" id="filter_name" value="{{ $filters['name'] ?? '' }}" class="w-full px-3 py-2 bg-input border border-input rounded-lg text-foreground">
			</div>

			<div>
				<label for="filter_label" class="block text-sm font-medium text-foreground mb-1">Label</label>
				<input type="text" name="filters[label]" id="filter_label" value="{{ $filters['label'] ?? '' }}" class="w-full px-3 py-2 bg-input border border-input rounded-lg text-foreground">
			</div>

			<div>
				<label for="filter_level" class="block text-sm font-medium text-foreground mb-1">Level</label>
				<input type="text" name="filters[level]" id="filter_level" value="{{ $filters['level'] ?? '' }}" class="w-full px-3 py-2 bg-input border border-input rounded-lg text-foreground">
			</div>
		</div>
	</x-filter-panel>

	<x-list-toolbar heading="Groups" :paginator="$groups ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Groups List -->
	@include('groups.list-tw', ['groups' => $groups])

	<x-list-toolbar :paginator="$groups ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />
</div>

@stop
