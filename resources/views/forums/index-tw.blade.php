@extends('layouts.app-tw')

@section('title', 'Forums')

@section('content')

<div class="container mx-auto">
	<!-- Page Header -->
	<x-page-header title="Forums">
		<x-slot:actions>
		@if ($signedIn && $user->isAdmin())
		<a href="{{ route('forums.create') }}" class="inline-flex items-center px-4 py-2 bg-primary text-primary-foreground rounded-lg hover:bg-primary/90 transition-colors">
			<i class="bi bi-plus-circle mr-2"></i>
			Add Forum
		</a>
		@endif
		</x-slot:actions>
	</x-page-header>

	<!-- Forums List -->
	@include('forums.list-tw', ['forums' => $forums])
</div>

@stop
