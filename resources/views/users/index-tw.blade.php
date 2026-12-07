@extends('layouts.app-tw')

@section('title','Users')

@section('select2.include')
<!-- Select2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" />
@endsection

@section('content')

<div class="flex flex-col gap-6">
	<!-- Page Header -->
	<div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
		<div>
			<h1 class="text-2xl font-bold text-foreground">Users</h1>
			<p class="text-muted-foreground">Public user directory</p>
		</div>
	</div>

<!-- Filters -->
<x-filter-panel :action="route('users.filter')" :reset-url="route('users.reset')" :has-filter="$hasFilter">
	<x-slot:badges>
		@if(!empty($filters['email']))
		<x-filter-badge>Email: {{ $filters['email'] }}</x-filter-badge>
		@endif
		@if(!empty($filters['name']))
		<x-filter-badge>Name: {{ $filters['name'] }}</x-filter-badge>
		@endif
		@if(!empty($filters['status']))
		<x-filter-badge>Status: {{ $userStatusOptions[$filters['status']] ?? 'Unknown' }}</x-filter-badge>
		@endif
	</x-slot:badges>

	<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
		<!-- Email Filter -->
		<div class="min-w-0">
			<label for="filter_email" class="block text-sm font-medium text-muted-foreground mb-1">Email</label>
			<input type="text" 
				name="filters[email]" 
				id="filter_email"
				value="{{ $filters['email'] ?? '' }}"
				class="form-input-tw"
				placeholder="User email...">
		</div>

		<!-- Name Filter -->
		<div class="min-w-0">
			<label for="filter_name" class="block text-sm font-medium text-muted-foreground mb-1">Name</label>
			<input type="text" 
				name="filters[name]" 
				id="filter_name"
				value="{{ $filters['name'] ?? '' }}"
				class="form-input-tw"
				placeholder="User name...">
		</div>

		<!-- Status Filter -->
		<div class="min-w-0">
			<label for="filter_status" class="block text-sm font-medium text-muted-foreground mb-1">Status</label>
			<x-ui.select-field name="filters[status]" :options="$userStatusOptions" :selected="$filters['status'] ?? null"
				data-theme="tailwind" class="form-select-tw select2" data-placeholder="Select a status" id="filter_status" />
		</div>
	</div>
</x-filter-panel>

<x-list-toolbar heading="Users" :paginator="$users ?? null" :limit="$limit ?? 25" :sort="$sort ?? 'users.name'" :direction="$direction ?? 'asc'"
	:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Users Grid -->
	@if (isset($users) && count($users) > 0)
	<h2 class="sr-only">Users</h2>
	<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
		@foreach ($users as $user)
		@include('users.card-tw', ['user' => $user])
		@endforeach
	</div>
	@else
	<x-empty-state icon="bi-people" boxed>No users found.</x-empty-state>
	@endif
</div>

<x-list-toolbar :paginator="$users ?? null" :limit="$limit ?? 25" :sort="$sort ?? 'users.name'" :direction="$direction ?? 'asc'"
	:limit-options="$limitOptions" :sort-options="$sortOptions" />

@stop

