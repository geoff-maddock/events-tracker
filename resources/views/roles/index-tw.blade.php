@extends('layouts.app-tw')

@section('title', 'Roles')

@section('content')

<div class="container mx-auto">
	<!-- Page Header -->
	<x-page-header title="Roles">
		<x-slot:actions>
		<a href="{{ route('roles.create') }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
			<i class="bi bi-plus-circle mr-2"></i>
			Add Role
		</a>
		</x-slot:actions>
	</x-page-header>

	<x-list-toolbar heading="Roles" :paginator="$roles ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Roles List -->
	@include('roles.list-tw', ['roles' => $roles])

	<x-list-toolbar :paginator="$roles ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />
</div>

@stop
