@extends('layouts.app-tw')

@section('title', 'Menus')

@section('content')

<div class="container mx-auto">
	<!-- Page Header -->
	<div class="flex justify-between items-center mb-6">
		<h1 class="text-3xl font-bold text-primary">Menus</h1>
		@can('edit_menu')
		<a href="{{ route('menus.create') }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
			<i class="bi bi-plus-circle mr-2"></i>
			Add Menu
		</a>
		@endcan
	</div>

	<x-list-toolbar heading="Menus" :paginator="$menus ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Menus List -->
	@include('menus.list-tw', ['menus' => $menus])

	<x-list-toolbar :paginator="$menus ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />
</div>

@stop
