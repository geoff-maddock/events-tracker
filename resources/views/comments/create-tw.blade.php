@extends('layouts.app-tw')

@section('title', 'Add Comment')

@section('content')

<div class="max-w-4xl mx-auto">
	<!-- Page Header -->
	<x-page-header>
		<x-slot:title>{{ ucfirst($type) }} - <a href="{{ route(Str::plural($type).'.show', $object->slug) }}" class="hover:underline">{{ $object->name }}</a></x-slot:title>
		Add a new comment
	</x-page-header>

	<!-- Form Card -->
	<div class="card-tw">
		<div class="p-6">
			<form action="{{ route(Str::plural($type).'.comments.store', $object->getRouteKey()) }}" method="POST">
				@csrf

				@include('comments.form-tw')
			</form>
		</div>
	</div>
</div>

@stop
