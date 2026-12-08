@extends('layouts.app-tw')

@section('title', 'Blogs')

@section('select2.include')
<!-- Select2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" />
@endsection

@if (isset($blogs) && count($blogs) > 0)
@section('page.json')
@include('blogs.index-json-ld')
@endsection
@endif

@section('content')

<div class="container mx-auto">
	<!-- Page Header -->
	<div class="flex justify-between items-center mb-6">
		<h1 class="text-3xl font-bold text-primary">Blogs</h1>
		<a href="{{ route('blogs.create') }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
			<i class="bi bi-plus-circle mr-2"></i>
			Add Blog
		</a>
	</div>

	<!-- Filters -->
	<x-filter-panel :action="route('blogs.filter')" :reset-url="route('blogs.reset')" :has-filter="$hasFilter">
		<x-slot:badges>
			@if(!empty($filters['name']))
			<x-filter-badge>Name: {{ $filters['name'] }}</x-filter-badge>
			@endif
			@if(!empty($filters['body']))
			<x-filter-badge>Body: {{ $filters['body'] }}</x-filter-badge>
			@endif
			@if(!empty($filters['user']))
			<x-filter-badge>User: {{ $userOptions[$filters['user']] ?? 'Unknown' }}</x-filter-badge>
			@endif
		</x-slot:badges>

		<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
			<div>
				<label for="filter_name" class="block text-sm font-medium text-foreground mb-1">Name</label>
				<input type="text" name="filters[name]" id="filter_name" value="{{ $filters['name'] ?? '' }}" class="w-full px-3 py-2 bg-input border border-input rounded-lg text-foreground">
			</div>

			<div>
				<label for="filter_body" class="block text-sm font-medium text-foreground mb-1">Body</label>
				<input type="text" name="filters[body]" id="filter_body" value="{{ $filters['body'] ?? '' }}" class="w-full px-3 py-2 bg-input border border-input rounded-lg text-foreground">
			</div>

			<div>
				<label for="filter_user" class="block text-sm font-medium text-foreground mb-1">User</label>
				<select name="filters[user]" id="filter_user" class="form-select-tw select2 w-full">
					<option value="">Select a user</option>
					@foreach($userOptions as $id => $name)
						<option value="{{ $id }}" {{ ($filters['user'] ?? '') == $id ? 'selected' : '' }}>{{ $name }}</option>
					@endforeach
				</select>
			</div>
		</div>
	</x-filter-panel>

	<x-list-toolbar heading="Blogs" :paginator="$blogs ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />

	<!-- Blogs List -->
	@include('blogs.list-tw', ['blogs' => $blogs])

	<x-list-toolbar :paginator="$blogs ?? null" :limit="$limit ?? 10" :sort="$sort ?? ''" :direction="$direction ?? 'asc'"
		:limit-options="$limitOptions" :sort-options="$sortOptions" />
</div>

@stop

@section('scripts.footer')
<script>
document.addEventListener('DOMContentLoaded', function() {
	// Initialize Select2
	$('#filter_user').select2({
		theme: 'tailwind',
		placeholder: 'Select a user'
	});
});
</script>
@stop
