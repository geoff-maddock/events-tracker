@extends('layouts.app-tw')

@section('title', 'Add Contact')

@section('content')

<div class="max-w-4xl mx-auto">
	<!-- Page Header -->
	<x-page-header>
		<x-slot:title>For <a href="{{ route('entities.show', $entity->slug) }}" class="hover:underline">{{ $entity->name }}</a></x-slot:title>
		Add a new contact
	</x-page-header>

	<!-- Form Card -->
	<div class="card-tw">
		<div class="p-6">
			<form action="{{ route('entities.contacts.store', $entity->slug) }}" method="POST">
				@csrf

				@include('contacts.form-tw')
			</form>
		</div>
	</div>
</div>

@stop
