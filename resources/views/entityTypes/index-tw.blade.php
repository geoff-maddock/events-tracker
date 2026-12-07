@extends('layouts.app-tw')

@section('title', 'Entity Types')

@section('content')

<div class="container mx-auto">
	<!-- Page Header -->
	<div class="flex justify-between items-center mb-6">
		<h1 class="text-3xl font-bold text-primary">Entity Types</h1>
		@can('edit_entityType')
		<a href="{{ route('entity-types.create') }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
			<i class="bi bi-plus-circle mr-2"></i>
			Add Entity Type
		</a>
		@endcan
	</div>

	<x-list-toolbar heading="Entity types" :paginator="$entityTypes ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Entity Types List -->
	@include('entityTypes.list-tw', ['entityTypes' => $entityTypes])

	<x-list-toolbar :paginator="$entityTypes ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />
</div>

@stop
