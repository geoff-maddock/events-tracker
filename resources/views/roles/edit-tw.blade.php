@extends('layouts.app-tw')

@section('title', 'Edit Role')

@section('content')

<div class="container mx-auto max-w-2xl">
	<!-- Page Header -->
	<x-page-header title="Edit Role">Update role: {{ $role->name }}</x-page-header>

	<!-- Form Card -->
	<div class="card-tw">
		<div class="p-6">
			<form method="POST" action="{{ route('roles.update', $role) }}">
				@csrf
				@method('PUT')

				@include('roles.form-tw', ['action' => 'update', 'role' => $role])
			</form>
		</div>
	</div>
</div>

@stop
