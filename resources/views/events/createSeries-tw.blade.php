@extends('layouts.app-tw')

@section('title','Event - Create Series')

@section('select2.include')
<!-- Select2 -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.0.13/dist/css/select2.min.css" />
@endsection

@section('content')

<div class="max-w-7xl mx-auto">
	<!-- Header -->
	<x-page-header title="Create Series from Event">{{ $event->name }}</x-page-header>

	<!-- Form Card -->
	<div class="bg-card rounded-lg border border-border shadow-sm p-6">
		<form method="POST" action="{{ route('series.store') }}" class="space-y-6">
			@csrf

			@include('series.form', ['action' => 'createSeries', 'eventLinkId' => $event->id])
		</form>
	</div>

	<!-- Back Button -->
	<div class="mt-6">
		<x-ui.button variant="ghost" href="{{ route('events.index') }}">
			<i class="bi bi-arrow-left mr-2"></i>
			Return to Events
		</x-ui.button>
	</div>
</div>

@stop
