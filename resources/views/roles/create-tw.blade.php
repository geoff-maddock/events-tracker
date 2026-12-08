@extends('layouts.app-tw')

@section('title', 'Add Role')

@section('content')

<div class="container mx-auto max-w-2xl">
	<!-- Page Header -->
	<x-page-header title="Add Role">Create a new role</x-page-header>

	<!-- Form Card -->
	<div class="card-tw">
		<div class="p-6">
			<form method="POST" action="{{ route('roles.store') }}">
				@csrf

				@include('roles.form-tw', ['action' => 'store', 'role' => new App\Models\Role])
			</form>
		</div>
	</div>
</div>

@stop
