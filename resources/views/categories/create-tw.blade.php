@extends('layouts.app-tw')

@section('title', 'Add Category')

@section('content')

<div class="max-w-4xl mx-auto">
	<!-- Page Header -->
	<x-page-header title="Add a New Category">Create a new category for organizing content</x-page-header>

	<!-- Form Card -->
	<div class="card-tw">
		<div class="p-6">
			<form action="{{ route('categories.store') }}" method="POST">
				@csrf

				@include('categories.form-tw')
			</form>
		</div>
	</div>

	<!-- Back Link -->
	<div class="mt-4">
		<a href="{{ route('categories.index') }}" class="text-primary hover:text-primary/90 flex items-center gap-2">
			<i class="bi bi-arrow-left"></i>
			<span>Return to list</span>
		</a>
	</div>
</div>

@stop
