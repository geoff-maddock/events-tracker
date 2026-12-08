@extends('layouts.app-tw')

@section('title', 'Permissions')

@section('content')

<div class="container mx-auto">
	<!-- Page Header -->
	<x-page-header title="Permissions">
		<x-slot:actions>
		<a href="{{ route('permissions.create') }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
			<i class="bi bi-plus-circle mr-2"></i>
			Add Permission
		</a>
		</x-slot:actions>
	</x-page-header>

	<x-list-toolbar heading="Permissions" :paginator="$permissions ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Permissions List -->
	@include('permissions.list-tw', ['permissions' => $permissions])

	<x-list-toolbar :paginator="$permissions ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />
</div>

@stop
